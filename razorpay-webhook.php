<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
require_once __DIR__.'/includes/subscriptions.php';
require_once __DIR__.'/tools/includes/pass.php';
$db=bk_db();bk_subscription_schema($db);bk_tools_pass_schema($db);
$webhookSecret=bk_razorpay_webhook_secret();
if($webhookSecret===''){http_response_code(503);exit('Webhook is not configured.');}
$raw=file_get_contents('php://input');$signature=(string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE']??'');
$expected=hash_hmac('sha256',(string)$raw,$webhookSecret);
if($raw===false || $signature==='' || !hash_equals($expected,$signature)){http_response_code(400);exit('Invalid webhook signature.');}
$payload=json_decode($raw,true);
if(!is_array($payload)){http_response_code(400);exit('Invalid webhook payload.');}
$event=(string)($payload['event']??'unknown');
$eventId=(string)($_SERVER['HTTP_X_RAZORPAY_EVENT_ID']??hash('sha256',$raw));
$db=bk_db();$ins=$db->prepare("INSERT IGNORE INTO bk_subscription_webhook_events (gateway_event_id,event_type) VALUES (?,?)");$ins->bind_param('ss',$eventId,$event);$ins->execute();$newEvent=$ins->affected_rows===1;$ins->close();
if(!$newEvent && $event!=='payment.captured'){
    $check=$db->prepare("SELECT processed FROM bk_subscription_webhook_events WHERE gateway_event_id=? LIMIT 1");
    $check->bind_param('s',$eventId);$check->execute();$existing=$check->get_result()->fetch_assoc();$check->close();
    if($existing && (int)$existing['processed']===1){http_response_code(200);exit('Duplicate event acknowledged.');}
}
// Captured-payment events are deliberately re-applied idempotently: this lets a
// webhook retry repair a paid order whose subscription activation needs reconciliation.

$payment=$payload['payload']['payment']['entity']??null;
if($event==='payment.captured' && is_array($payment)){
    $gatewayOrder=(string)($payment['order_id']??'');$paymentId=(string)($payment['id']??'');
    $st=$db->prepare("SELECT * FROM bk_subscription_orders WHERE gateway_order_id=? AND gateway='razorpay' LIMIT 1");$st->bind_param('s',$gatewayOrder);$st->execute();$order=$st->get_result()->fetch_assoc();$st->close();
    if($order && (int)($payment['amount']??0)===(int)$order['amount_paise'] && ($payment['currency']??'')==='INR' && $paymentId!==''){
        if(!bk_subscription_mark_paid($db,$order,$paymentId,$payment)){http_response_code(500);exit('Payment captured; processing will be retried.');}
    } else {
        // Individual Tools purchases use their own order/access tables, separate from Billing subscriptions.
        $toolSt=$db->prepare("SELECT * FROM bk_tools_pass_orders WHERE gateway_order_id=? AND gateway='razorpay' AND tool_slug<>'' LIMIT 1");
        if(!$toolSt){http_response_code(500);exit('Tool order lookup failed.');}
        $toolSt->bind_param('s',$gatewayOrder);$toolSt->execute();$toolOrder=$toolSt->get_result()->fetch_assoc();$toolSt->close();
        if($toolOrder && (int)($payment['amount']??0)===(int)$toolOrder['amount_paise'] && ($payment['currency']??'')==='INR' && $paymentId!==''){
            try{
                $db->begin_transaction();
                $lock=$db->prepare("SELECT * FROM bk_tools_pass_orders WHERE id=? FOR UPDATE");
                $toolOrderId=(int)$toolOrder['id'];$lock->bind_param('i',$toolOrderId);$lock->execute();$fresh=$lock->get_result()->fetch_assoc();$lock->close();
                if(!$fresh)throw new RuntimeException('Tool order not found.');
                if(!empty($fresh['gateway_payment_id']) && !hash_equals((string)$fresh['gateway_payment_id'],$paymentId))throw new RuntimeException('Different payment already attached to tool order.');
                $paidAt=(string)($fresh['paid_at']??'');
                if((string)$fresh['status']!=='paid'){
                    $up=$db->prepare("UPDATE bk_tools_pass_orders SET status='paid',gateway_payment_id=?,paid_at=NOW() WHERE id=?");
                    $up->bind_param('si',$paymentId,$toolOrderId);
                    if(!$up->execute())throw new RuntimeException('Could not mark tool order paid.');
                    $up->close();$paidAt=date('Y-m-d H:i:s');
                }
                if($paidAt==='')$paidAt=date('Y-m-d H:i:s');
                $months=max(1,min(12,(int)$fresh['duration_months']));
                $start=new DateTimeImmutable($paidAt,new DateTimeZone('Asia/Kolkata'));
                $expires=$start->modify('+'.$months.' months')->format('Y-m-d H:i:s');
                $slug=(string)$fresh['tool_slug'];$uid=(int)$fresh['user_id'];$term=(string)$fresh['plan_term'];
                $access=$db->prepare("INSERT INTO bk_tool_access (user_id,tool_slug,plan_term,status,starts_at,expires_at,source) VALUES (?,?,?,'active',?,?, 'razorpay') ON DUPLICATE KEY UPDATE plan_term=VALUES(plan_term),status='active',starts_at=VALUES(starts_at),expires_at=VALUES(expires_at),source='razorpay'");
                if(!$access)throw new RuntimeException('Tool access query could not be prepared.');
                $access->bind_param('issss',$uid,$slug,$term,$paidAt,$expires);
                if(!$access->execute())throw new RuntimeException('Could not activate tool access.');
                $access->close();$db->commit();
            }catch(Throwable $e){
                $db->rollback();error_log('BillKendra tool payment webhook failed: '.$e->getMessage());
                http_response_code(500);exit('Tool payment captured; processing will be retried.');
            }
        }
    }
}
$up=$db->prepare("UPDATE bk_subscription_webhook_events SET processed=1 WHERE gateway_event_id=?");$up->bind_param('s',$eventId);$up->execute();$up->close();
http_response_code(200);echo 'Webhook processed.';
