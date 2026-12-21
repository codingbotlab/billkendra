<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
if(!bk_user() && isset($_GET['plan'],$_GET['period'])) {
    $requestedPlan=(string)$_GET['plan'];$requestedPeriod=(string)$_GET['period'];
    if(preg_match('/^[a-z0-9_-]{2,30}$/',$requestedPlan) && in_array($requestedPeriod,['monthly','half_yearly','yearly'],true))
        $_SESSION['bk_pending_checkout']=['plan'=>$requestedPlan,'period'=>$requestedPeriod];
}
$user=bk_require_login();
if(bk_is_staff_session()){http_response_code(403);exit('Only the account owner can purchase or change a plan.');}
require_once __DIR__.'/includes/subscriptions.php';
require_once __DIR__.'/includes/support.php';
$db=bk_db();bk_subscription_schema($db);bk_support_schema($db);
$uid=(int)$user['id'];$error='';$checkoutData=null;
$planLimitText=static fn($v)=>((int)$v===0?'Unlimited':number_format((int)$v));
$planFeatures=[];
$planCode=(string)($_POST['plan']??$_GET['plan']??'pro');
$period=(string)($_POST['period']??$_GET['period']??'monthly');
$discounts=bk_subscription_discounts($db);
$periods=['monthly'=>['months'=>1,'discount'=>0,'label'=>'Monthly'],'half_yearly'=>['months'=>6,'discount'=>$discounts['half_yearly'],'label'=>'6 Months'],'yearly'=>['months'=>12,'discount'=>$discounts['yearly'],'label'=>'Yearly']];
$st=$db->prepare("SELECT * FROM bk_plan_catalog WHERE code=? AND is_active=1 LIMIT 1");
$st->bind_param('s',$planCode);$st->execute();$plan=$st->get_result()->fetch_assoc();$st->close();
if($plan){$planFeatures=json_decode((string)($plan['features_json']??'[]'),true);if(!is_array($planFeatures))$planFeatures=[];}
if($plan && $plan['code']==='free') bk_redirect('/subscription.php');
$couponInput=strtoupper(trim((string)($_POST['coupon']??'')));
// The welcome offer is available only while the account has never redeemed it
// and has no other successful paid subscription purchase. Pending welcome orders
// also reserve the one-time offer to prevent multiple simultaneous checkouts.
$welcomeEligible=false;
$welcomeCheck=$db->prepare("SELECT id FROM bk_subscription_orders WHERE user_id=? AND ((coupon_code='WELCOME50' AND status IN ('creating','created','paid') AND created_at>=DATE_SUB(NOW(),INTERVAL 30 MINUTE)) OR (status='paid' AND ((gateway='razorpay' AND gateway_mode='live') OR gateway='coupon'))) LIMIT 1");
if($welcomeCheck){$welcomeCheck->bind_param('i',$uid);$welcomeCheck->execute();$welcomeEligible=!$welcomeCheck->get_result()->fetch_assoc();$welcomeCheck->close();}
$welcomeAutoApplied=false;
if($welcomeEligible){$couponInput='WELCOME50';$welcomeAutoApplied=true;}
if($couponInput==='WELCOME50' && !$welcomeEligible)$error='The ₹50 welcome offer is only available on your first successful purchase.';
if($_SERVER['REQUEST_METHOD']==='POST' && $error==='') {
    if(!bk_verify_csrf()) $error='Session expired. Refresh the page and try again.';
    elseif(!$plan || !isset($periods[$period])) $error='Please select a valid plan and billing period.';
    elseif($plan['code']==='free') bk_redirect('/subscription.php');
    else {
        $months=$periods[$period]['months'];$base=(int)$plan['monthly_price_paise']*$months;
        $discount=(int)round($base*$periods[$period]['discount']/100);$couponCode=null;
        // Automatically select the active annual campaign. Seasonal discounts are capped at 10%.
        if(!$welcomeAutoApplied){$today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('m-d');$seasonRows=$db->query("SELECT setting_key,setting_value FROM bk_subscription_settings WHERE setting_key REGEXP '^(newyear|republic|valentine|holi|summer|monsoon|independence|rakhi|ganesh|navratri|diwali|winter|christmas|newyear2)_(start|end|discount)$'");$season=[];if($seasonRows)while($sr=$seasonRows->fetch_assoc())$season[$sr['setting_key']]=$sr['setting_value'];$defaults=json_decode('{"newyear":["01-01","01-05",8],"republic":["01-23","01-26",7],"valentine":["02-10","02-14",5],"holi":["03-01","03-10",8],"summer":["04-01","05-15",5],"monsoon":["06-15","07-15",5],"independence":["08-10","08-15",7],"rakhi":["08-20","08-30",6],"ganesh":["09-01","09-15",6],"navratri":["10-01","10-25",8],"diwali":["10-26","11-10",10],"winter":["12-01","12-15",5],"christmas":["12-20","12-26",8],"newyear2":["12-27","01-05",8]}',true);$campaigns=json_decode('["newyear","republic","valentine","holi","summer","monsoon","independence","rakhi","ganesh","navratri","diwali","winter","christmas","newyear2"]',true);foreach($campaigns as $key){$ss=$season[$key.'_start']??$defaults[$key][0];$ee=$season[$key.'_end']??$defaults[$key][1];$active=$ss<=$ee?($today>=$ss&&$today<=$ee):($today>=$ss||$today<=$ee);if($active){$seasonPct=max(0,min(10,(float)($season[$key.'_discount']??$defaults[$key][2])));$discount=min($base,$discount+(int)round($base*$seasonPct/100));$couponCode=strtoupper($key);break;}}}
        if($couponInput!=='' && !$welcomeAutoApplied && $couponCode===null) {
            $cp=$db->prepare("SELECT * FROM bk_subscription_coupons WHERE code=? AND is_active=1 AND (starts_at IS NULL OR starts_at<=NOW()) AND (expires_at IS NULL OR expires_at>=NOW()) AND (max_uses=0 OR used_count<max_uses) LIMIT 1");
            $cp->bind_param('s',$couponInput);$cp->execute();$coupon=$cp->get_result()->fetch_assoc();$cp->close();
            if(!$coupon) $error='This coupon code is invalid, expired or fully redeemed.';
            else {$cut=$coupon['discount_type']==='percent'?(int)round($base*min(100,(float)$coupon['discount_value'])/100):(int)round((float)$coupon['discount_value']*100);$discount=min($base,$discount+$cut);$couponCode=(string)$coupon['code'];}
        }
        $amount=max(0,$base-$discount);
        if($error==='' && $amount>0 && $amount<100) $error='The payable amount must be at least ₹1.00. Please review the plan price or coupon.';
        if($error==='' && $amount===0) {
            $receipt='BK'.date('ymd').strtoupper(bin2hex(random_bytes(4)));
            $ins=$db->prepare("INSERT INTO bk_subscription_orders (user_id,plan_id,plan_code,plan_name,billing_period,duration_months,original_amount_paise,discount_amount_paise,amount_paise,coupon_code,status,gateway,gateway_mode,receipt,paid_at) VALUES (?,?,?,?,?,?,?,?,?,?,'paid','coupon','coupon',?,NOW())");
            $pid=(int)$plan['id'];$pcode=(string)$plan['code'];$pname=(string)$plan['name'];
            $ins->bind_param('iisssiiiiss',$uid,$pid,$pcode,$pname,$period,$months,$base,$discount,$amount,$couponCode,$receipt);
            if(!$ins->execute()) $error='Could not create the order.';
            else {$orderId=(int)$ins->insert_id;$ins->close();bk_subscription_activate($db,$uid,$pid,$pcode,$pname,$period,$months,$orderId);if($couponCode && !in_array(strtolower($couponCode),["newyear","republic","valentine","holi","summer","monsoon","independence","rakhi","ganesh","navratri","diwali","winter","christmas","newyear2"],true)){$up=$db->prepare("UPDATE bk_subscription_coupons SET used_count=used_count+1 WHERE code=?");$up->bind_param('s',$couponCode);$up->execute();$up->close();}bk_redirect('/subscription.php?updated=1');}
        } elseif($error==='' && (bk_razorpay_key_id()==='' || bk_razorpay_key_secret()==='')) {
            $error='Online payment is not enabled yet. The site owner must securely configure Razorpay in config.php.';
        } elseif($error==='') {
            $receipt='BK'.date('ymd').strtoupper(bin2hex(random_bytes(4)));
            $ins=$db->prepare("INSERT INTO bk_subscription_orders (user_id,plan_id,plan_code,plan_name,billing_period,duration_months,original_amount_paise,discount_amount_paise,amount_paise,coupon_code,status,gateway,gateway_mode,receipt) VALUES (?,?,?,?,?,?,?,?,?,?,'creating','razorpay',?,?)");
            $pid=(int)$plan['id'];$pcode=(string)$plan['code'];$pname=(string)$plan['name'];
            $gatewayKey=bk_razorpay_key_id();
            $gatewayMode=str_starts_with($gatewayKey,'rzp_live_')?'live':(str_starts_with($gatewayKey,'rzp_test_')?'test':'unknown');
            $ins->bind_param('iisssiiiisss',$uid,$pid,$pcode,$pname,$period,$months,$base,$discount,$amount,$couponCode,$gatewayMode,$receipt);
            if(!$ins->execute()) $error='Could not create your payment order. Please retry.';
            else {
                $localId=(int)$ins->insert_id;$ins->close();
                $api=bk_razorpay_request('POST','/orders',['amount'=>$amount,'currency'=>'INR','receipt'=>$receipt,'notes'=>['billkendra_order_id'=>(string)$localId,'account_id'=>(string)$uid,'plan'=>$pcode]]);
                if(!$api['ok'] || empty($api['data']['id'])) {
                    $up=$db->prepare("UPDATE bk_subscription_orders SET status='failed',notes='Gateway order creation failed' WHERE id=?");$up->bind_param('i',$localId);$up->execute();$up->close();$error=(string)($api['error']??'Payment gateway error.');
                } else {
                    $gatewayOrder=(string)$api['data']['id'];
                    $up=$db->prepare("UPDATE bk_subscription_orders SET status='created',gateway_order_id=? WHERE id=?");$up->bind_param('si',$gatewayOrder,$localId);$up->execute();$up->close();
                    $checkoutData=['local_id'=>$localId,'gateway_order'=>$gatewayOrder,'amount'=>$amount,'key'=>$gatewayKey,'plan'=>$pname,'period'=>$periods[$period]['label']];
                }
            }
        }
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Checkout | BillKendra</title><meta name="theme-color" content="#102b25"><link rel="manifest" href="/manifest.webmanifest"><link rel="icon" href="/assets/icons/billkendra.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="/assets/icons/billkendra.svg"><link rel="stylesheet" href="/assets/css/responsive.css?v=3"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#26372d;font:14px system-ui,Arial}.wrap{max-width:690px;margin:35px auto;padding:0 15px}.box{background:white;border:1px solid #dfe7df;border-radius:12px;padding:24px;box-shadow:0 8px 28px #1933260c}.brand{font-weight:850;color:#183e2c;font-size:20px;text-decoration:none}.brand b{color:#4b9d69}.box h1{font-size:24px;margin:18px 0 5px}.muted{color:#77847b;font-size:12px}.summary{display:flex;justify-content:space-between;gap:10px;padding:14px 0;border-bottom:1px solid #edf1ed}.summary strong{font-size:13px}.price{font-size:22px;font-weight:850}.checkout-limits{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px;margin:14px 0}.checkout-limit{padding:9px 10px;background:#f7faf7;border:1px solid #e7eee7;border-radius:7px}.checkout-limit span{display:block;font-size:10px;color:#79867d}.checkout-limit strong{display:block;margin-top:3px;color:#294b36}.checkout-features{list-style:none;padding:0;margin:10px 0 15px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px 15px}.checkout-features li{font-size:11px;color:#56645a;padding-left:16px;position:relative}.checkout-features li:before{content:"✓";position:absolute;left:0;color:#27804f;font-weight:900}.field{margin-top:17px}.field label{display:block;font-size:12px;font-weight:750;margin-bottom:7px}.field input{width:100%;padding:11px;border:1px solid #dce5dd;border-radius:6px;font:inherit}.btn{width:100%;border:0;border-radius:7px;background:#176b4b;color:#fff;padding:13px;font-weight:800;font-size:14px;margin-top:18px;cursor:pointer}.error{background:#fff1f0;color:#9d3732;border:1px solid #f1d2d0;padding:11px;border-radius:6px;margin-top:14px;font-size:12px}.secure{font-size:11px;color:#7c8980;text-align:center;margin-top:14px}[hidden]{display:none!important}.btn:disabled{opacity:.65;cursor:wait}
</style></head><body><main class="wrap"><section class="box"><a class="brand" href="/"><b>B</b>illKendra</a><h1>Complete your plan</h1><p class="muted">Review the selected plan and billing period before continuing.</p><?php if($error):?><div class="error"><?=bk_e($error)?></div><?php endif;?>
<?php if($plan):?><div class="summary"><div><strong><?=bk_e($plan['name'])?> · <?=bk_e($periods[$period]['label']??'Monthly')?></strong><div class="muted"><?=bk_e($plan['description'])?></div></div><strong class="price">₹<?=number_format((int)$plan['monthly_price_paise']/100,0)?><small style="font-size:11px;color:#758178"> / month</small></strong></div>
<div class="checkout-limits">
<div class="checkout-limit"><span>Max products</span><strong><?=$planLimitText($plan['max_products']??0)?></strong></div>
<div class="checkout-limit"><span>Max staff</span><strong><?=$planLimitText($plan['max_staff']??0)?></strong></div>
<div class="checkout-limit"><span>Max branches</span><strong><?=$planLimitText($plan['max_branches']??0)?></strong></div>
<div class="checkout-limit"><span>Active devices</span><strong><?=$planLimitText($plan['max_devices']??1)?></strong></div>
<div class="checkout-limit"><span>Invoices / month</span><strong><?=$planLimitText($plan['monthly_invoices']??0)?></strong></div>
</div>
<?php if($planFeatures):?><strong style="font-size:12px">Included features</strong><ul class="checkout-features"><?php foreach($planFeatures as $feature):?><li><?=bk_e($feature)?></li><?php endforeach;?></ul><?php endif;?>
<?php if(!$checkoutData):?><form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="plan" value="<?=bk_e($planCode)?>"><input type="hidden" name="period" value="<?=bk_e($period)?>"><div class="field"><label for="coupon"><?= $welcomeAutoApplied ? 'Welcome offer automatically applied' : 'Coupon code (optional)' ?></label><input id="coupon" name="coupon" maxlength="40" placeholder="Enter coupon code" value="<?=bk_e($couponInput)?>" <?= $welcomeAutoApplied ? 'readonly' : '' ?>></div><?php if($welcomeAutoApplied):?><p class="muted" style="color:#176b4b;font-weight:700;margin:8px 0 0">₹50 welcome discount will be applied automatically on your first purchase.</p><?php endif;?><button class="btn" type="submit">Continue to payment</button></form><?php endif;?>
<?php else:?><div class="error">Selected plan is unavailable. Please choose another plan.</div><?php endif;?>
<?php if($checkoutData):?><p class="muted" style="margin-top:16px">Payable amount: <strong>₹<?=number_format($checkoutData['amount']/100,2)?></strong></p><div id="payment-status" class="error" role="status" aria-live="polite" hidden></div><button class="btn" id="pay-now" type="button">Pay securely with Razorpay</button><form id="verify-form" method="post" action="/payment-verify.php" hidden><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="local_order_id" value="<?=(int)$checkoutData['local_id']?>"><input type="hidden" name="razorpay_order_id" value="<?=bk_e($checkoutData['gateway_order'])?>"><input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_signature"></form><script src="https://checkout.razorpay.com/v1/checkout.js"></script><script>
(function(){
 const payButton=document.getElementById('pay-now');
 const statusBox=document.getElementById('payment-status');
 const verifyForm=document.getElementById('verify-form');
 const originalLabel=payButton.textContent;
 function showStatus(message){statusBox.textContent=message;statusBox.hidden=false;}
 payButton.addEventListener('click',function(){
   statusBox.hidden=true;
   payButton.disabled=true;
   payButton.textContent='Opening secure checkout…';
   const options={
     key:<?=json_encode($checkoutData['key'])?>,
     amount:<?=json_encode((int)$checkoutData['amount'])?>,
     currency:'INR',
     name:'BillKendra',
     description:<?=json_encode($checkoutData['plan'].' plan · '.$checkoutData['period'])?>,
     order_id:<?=json_encode($checkoutData['gateway_order'])?>,
     prefill:{name:<?=json_encode((string)$user['name'])?>,email:<?=json_encode((string)$user['email'])?>},
     theme:{color:'#176b4b'},
     modal:{ondismiss:function(){
       payButton.disabled=false;
       payButton.textContent=originalLabel;
       showStatus('Checkout was closed. No payment confirmation was received. You can try again.');
     }},
     handler:function(response){
       payButton.textContent='Verifying payment…';
       if(!response || !response.razorpay_payment_id || !response.razorpay_signature){
         payButton.disabled=false;
         payButton.textContent=originalLabel;
         showStatus('Payment details were incomplete. Please try again or contact support.');
         return;
       }
       verifyForm.querySelector('[name=razorpay_payment_id]').value=response.razorpay_payment_id;
       verifyForm.querySelector('[name=razorpay_signature]').value=response.razorpay_signature;
       verifyForm.submit();
     }
   };
   try{
     if(typeof window.Razorpay!=='function') throw new Error('Secure checkout could not be loaded. Refresh the page and try again.');
     const razorpay=new Razorpay(options);
     razorpay.on('payment.failed',function(){
       payButton.disabled=false;
       payButton.textContent=originalLabel;
       showStatus('Payment failed or was declined. No plan change has been made. You can try again.');
     });
     razorpay.open();
   }catch(error){
     payButton.disabled=false;
     payButton.textContent=originalLabel;
     showStatus(error && error.message ? error.message : 'Unable to open secure checkout. Please refresh and try again.');
   }
 });
})();
</script><?php endif;?><div class="secure"><i class="bi bi-shield-lock"></i> Payment details are processed by Razorpay. BillKendra does not store card or UPI credentials. Displayed amounts are base plan prices; tax is not currently calculated in checkout. <a href="/terms.php" target="_blank" rel="noopener" style="color:#28734b">Terms</a> · <a href="/privacy-policy.php" target="_blank" rel="noopener" style="color:#28734b">Privacy</a> · <a href="/refund-policy.php" target="_blank" rel="noopener" style="color:#28734b">Refund &amp; Cancellation</a></div><a href="/pricing.php" style="display:inline-block;margin-top:15px;color:#28734b;text-decoration:none;font-size:12px;font-weight:700">← Back to plans</a></section></main><script src="/assets/js/pwa.js" defer></script></body></html>