<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/subscriptions.php';
require_once __DIR__ . '/includes/pass.php';
$user=bk_require_login();
if(bk_is_staff_session()){http_response_code(403);exit('Account owner required.');}
$db=bk_db();bk_tools_pass_schema($db);
$slug=preg_replace('/[^a-z0-9-]/','',strtolower((string)($_GET['tool']??$_POST['tool']??'')));
$term=(string)($_GET['term']??$_POST['term']??'monthly');
$terms=['monthly'=>['months'=>1,'column'=>'price_monthly_paise','label'=>'Monthly'],'6month'=>['months'=>6,'column'=>'price_6month_paise','label'=>'6 Months'],'yearly'=>['months'=>12,'column'=>'price_yearly_paise','label'=>'Yearly']];
if($slug===''||!isset($terms[$term])){http_response_code(400);exit('Invalid tool or subscription period.');}
$st=$db->prepare("SELECT tool_slug,tool_name,tool_url,is_free,price_monthly_paise,price_6month_paise,price_yearly_paise FROM bk_tools_catalog WHERE tool_slug=? LIMIT 1");
$st->bind_param('s',$slug);$st->execute();$tool=$st->get_result()->fetch_assoc();$st->close();
if(!$tool){http_response_code(404);exit('Tool not found.');}
if((int)$tool['is_free']===1){header('Location: '.$tool['tool_url']);exit;}
$amount=(int)$tool[$terms[$term]['column']];$error='';$checkout=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf())$error='Session expired. Refresh and try again.';
 elseif($amount<100)$error='This subscription period has no valid price. Please contact support.';
 elseif(bk_razorpay_key_id()===''||bk_razorpay_key_secret()==='')$error='Online payment is not configured. Please contact support.';
 else{
  $receipt='BKT'.date('ymd').strtoupper(bin2hex(random_bytes(4)));$uid=(int)$user['id'];$months=$terms[$term]['months'];
  $mode=str_starts_with(bk_razorpay_key_id(),'rzp_live_')?'live':(str_starts_with(bk_razorpay_key_id(),'rzp_test_')?'test':'unknown');
  $ins=$db->prepare("INSERT INTO bk_tools_pass_orders (user_id,tool_slug,plan_term,duration_months,amount_paise,currency,status,gateway,gateway_mode,receipt) VALUES (?,?,?,?,?,'INR','creating','razorpay',?,?)");
  if(!$ins)$error='Could not prepare your order.';
  else{
   $ins->bind_param('issiiss',$uid,$slug,$term,$months,$amount,$mode,$receipt);
   if(!$ins->execute()){$error='Could not create your order. Please retry.';$ins->close();}
   else{
    $localId=(int)$ins->insert_id;$ins->close();
    $api=bk_razorpay_request('POST','/orders',['amount'=>$amount,'currency'=>'INR','receipt'=>$receipt,'notes'=>['billkendra_tool_order_id'=>(string)$localId,'account_id'=>(string)$uid,'tool_slug'=>$slug,'term'=>$term]]);
    if(!$api['ok']||empty($api['data']['id'])){$up=$db->prepare("UPDATE bk_tools_pass_orders SET status='failed' WHERE id=?");$up->bind_param('i',$localId);$up->execute();$up->close();$error=(string)($api['error']??'Payment gateway error.');}
    else{$gatewayOrder=(string)$api['data']['id'];$up=$db->prepare("UPDATE bk_tools_pass_orders SET status='created',gateway_order_id=? WHERE id=?");$up->bind_param('si',$gatewayOrder,$localId);$up->execute();$up->close();$checkout=['local_id'=>$localId,'order_id'=>$gatewayOrder,'key'=>bk_razorpay_key_id()];}
   }
  }
 }
}
$e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$money=static fn($v)=>'₹'.number_format((int)$v/100,2);
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Tool Checkout | BillKendra</title><style>*{box-sizing:border-box}body{margin:0;background:#f2f6f3;color:#20382b;font:14px system-ui,Arial}.wrap{max-width:620px;margin:6vh auto;padding:18px}.card{background:#fff;border:1px solid #dce7df;border-radius:14px;padding:24px;box-shadow:0 10px 30px #1733260c}h1{font-size:24px;margin:8px 0}.muted{color:#718078}.price{font-size:30px;font-weight:850;margin:16px 0}.terms{display:flex;gap:8px;flex-wrap:wrap;margin:18px 0}.terms a{padding:8px 12px;border:1px solid #d8e4db;border-radius:8px;color:#31533e;text-decoration:none}.terms a.active{background:#e8f4eb;border-color:#7cb48d}.btn{display:block;width:100%;border:0;border-radius:8px;background:#176b4b;color:#fff;padding:13px;font-weight:800;cursor:pointer;text-align:center}.error{background:#fff0ee;color:#9d3732;padding:12px;border-radius:8px;margin:12px 0}.fine{font-size:11px;color:#7b887f;margin-top:15px;text-align:center}</style></head><body><main class="wrap"><section class="card"><a href="/tools/" style="color:#176b4b;text-decoration:none;font-weight:800">BillKendra Tools</a><h1><?= $e($tool['tool_name']) ?></h1><p class="muted">Individual tool subscription</p><nav class="terms"><?php foreach($terms as $key=>$meta):?><a class="<?= $term===$key?'active':'' ?>" href="/tools/checkout.php?tool=<?=rawurlencode($slug)?>&term=<?=rawurlencode($key)?>"><?= $e($meta['label']) ?> · <?= $money($tool[$meta['column']]) ?></a><?php endforeach;?></nav><div class="price"><?= $money($amount) ?></div>
<div style="background:#eef7f0;border:1px solid #cfe5d4;border-radius:10px;padding:13px 14px;margin:14px 0 18px">
<div style="font-size:11px;color:#557363;font-weight:800;text-transform:uppercase;letter-spacing:.5px">Signed in BillKendra account</div>
<div style="font-weight:800;font-size:15px;margin-top:4px"><?= $e($user['name']??'') ?></div>
<div style="font-size:14px;color:#245b40;margin-top:2px"><?= $e($user['email']??'') ?></div>
<div style="font-size:12px;color:#60756a;margin-top:6px">This same account and email are used for your BillKendra Tools and Billing workspace. Razorpay checkout will use this email.</div>
</div><?php if($error!==''):?><div class="error"><?= $e($error) ?></div><?php endif;?>
<?php if($checkout):?><p class="muted">Complete payment in Razorpay. Access activates after server-side verification.</p><button class="btn" id="pay-now" type="button">Pay securely with Razorpay</button><form id="verify-form" method="post" action="/tools/payment-verify.php" hidden><input type="hidden" name="csrf_token" value="<?= $e(bk_csrf_token()) ?>"><input type="hidden" name="local_order_id" value="<?=(int)$checkout['local_id']?>"><input type="hidden" name="razorpay_order_id" value="<?= $e($checkout['order_id']) ?>"><input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_signature"></form><script src="https://checkout.razorpay.com/v1/checkout.js"></script><script>
document.getElementById('pay-now').addEventListener('click',function(){const b=this;b.disabled=true;b.textContent='Opening secure checkout…';const r=new Razorpay({key:<?=json_encode($checkout['key'])?>,amount:<?=json_encode($amount)?>,currency:'INR',name:'BillKendra',description:<?=json_encode($tool['tool_name'].' · '.$terms[$term]['label'])?>,order_id:<?=json_encode($checkout['order_id'])?>,prefill:{name:<?=json_encode((string)($user['name']??''))?>,email:<?=json_encode((string)($user['email']??''))?>},theme:{color:'#176b4b'},modal:{ondismiss:()=>{b.disabled=false;b.textContent='Pay securely with Razorpay';}},handler:function(x){const f=document.getElementById('verify-form');f.querySelector('[name=razorpay_payment_id]').value=x.razorpay_payment_id;f.querySelector('[name=razorpay_signature]').value=x.razorpay_signature;f.submit();}});r.on('payment.failed',()=>{b.disabled=false;b.textContent='Pay securely with Razorpay';});r.open();});
</script><?php else:?><form method="post"><input type="hidden" name="csrf_token" value="<?= $e(bk_csrf_token()) ?>"><input type="hidden" name="tool" value="<?= $e($slug) ?>"><input type="hidden" name="term" value="<?= $e($term) ?>"><button class="btn" type="submit">Continue to payment</button></form><?php endif;?><p class="fine">Payment is processed by Razorpay. Access activates only after payment verification.</p></section></main></body></html>