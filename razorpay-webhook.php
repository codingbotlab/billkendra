<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
require_once __DIR__.'/includes/subscriptions.php';
bk_subscription_schema(bk_db());
if(!defined('BK_RAZORPAY_WEBHOOK_SECRET') || (string)BK_RAZORPAY_WEBHOOK_SECRET===''){http_response_code(503);exit('Webhook is not configured.');}
$raw=file_get_contents('php://input');$signature=(string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE']??'');
$expected=hash_hmac('sha256',(string)$raw,(string)BK_RAZORPAY_WEBHOOK_SECRET);
if($raw===false || $signature==='' || !hash_equals($expected,$signature)){http_response_code(400);exit('Invalid webhook signature.');}
$payload=json_decode($raw,true);
if(!is_array($payload)){http_response_code(400);exit('Invalid webhook payload.');}
$event=(string)($payload['event']??'unknown');
$eventId=(string)($_SERVER['HTTP_X_RAZORPAY_EVENT_ID']??hash('sha256',$raw));
$db=bk_db();$ins=$db->prepare("INSERT IGNORE INTO bk_subscription_webhook_events (gateway_event_id,event_type) VALUES (?,?)");$ins->bind_param('ss',$eventId,$event);$ins->execute();$newEvent=$ins->affected_rows===1;$ins->close();
if(!$newEvent){
    $check=$db->prepare("SELECT processed FROM bk_subscription_webhook_events WHERE gateway_event_id=? LIMIT 1");
    $check->bind_param('s',$eventId);$check->execute();$existing=$check->get_result()->fetch_assoc();$check->close();
    if($existing && (int)$existing['processed']===1){http_response_code(200);exit('Duplicate event acknowledged.');}
}
$payment=$payload['payload']['payment']['entity']??null;
if($event==='payment.captured' && is_array($payment)){
    $gatewayOrder=(string)($payment['order_id']??'');$paymentId=(string)($payment['id']??'');
    $st=$db->prepare("SELECT * FROM bk_subscription_orders WHERE gateway_order_id=? AND gateway='razorpay' LIMIT 1");$st->bind_param('s',$gatewayOrder);$st->execute();$order=$st->get_result()->fetch_assoc();$st->close();
    if($order && (int)($payment['amount']??0)===(int)$order['amount_paise'] && ($payment['currency']??'')==='INR' && $paymentId!==''){
        if(!bk_subscription_mark_paid($db,$order,$paymentId,$payment)){http_response_code(500);exit('Payment captured; processing will be retried.');}
    }
}
$up=$db->prepare("UPDATE bk_subscription_webhook_events SET processed=1 WHERE gateway_event_id=?");$up->bind_param('s',$eventId);$up->execute();$up->close();
http_response_code(200);echo 'Webhook processed.';
