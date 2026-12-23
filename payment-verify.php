<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();
if(bk_is_staff_session()){http_response_code(403);exit('Owner account required.');}
require_once __DIR__.'/includes/subscriptions.php';
if($_SERVER['REQUEST_METHOD']!=='POST' || !bk_verify_csrf()){http_response_code(400);exit('Invalid payment verification request.');}
$keySecret=bk_razorpay_key_secret();
if($keySecret===''){http_response_code(503);exit('Payment verification is not configured.');}
$db=bk_db();bk_subscription_schema($db);
$uid=(int)$user['id'];$localId=(int)($_POST['local_order_id']??0);$orderId=(string)($_POST['razorpay_order_id']??'');$paymentId=(string)($_POST['razorpay_payment_id']??'');$signature=(string)($_POST['razorpay_signature']??'');
if($localId<1 || !preg_match('/^order_[A-Za-z0-9]+$/',$orderId) || !preg_match('/^pay_[A-Za-z0-9]+$/',$paymentId) || !preg_match('/^[a-f0-9]{64}$/i',$signature)){http_response_code(400);exit('Payment details are incomplete.');}
$st=$db->prepare("SELECT * FROM bk_subscription_orders WHERE id=? AND user_id=? AND gateway='razorpay' LIMIT 1");$st->bind_param('ii',$localId,$uid);$st->execute();$order=$st->get_result()->fetch_assoc();$st->close();
if(!$order){http_response_code(404);exit('Payment order not found.');}
$trustedOrderId=(string)($order['gateway_order_id']??'');
if($trustedOrderId==='' || !hash_equals($trustedOrderId,$orderId)){http_response_code(400);exit('Payment order details do not match our records.');}
$expected=hash_hmac('sha256',$trustedOrderId.'|'.$paymentId,$keySecret);
if(!hash_equals($expected,$signature)){http_response_code(400);exit('Payment signature could not be verified.');}
$payment=bk_razorpay_request('GET','/payments/'.rawurlencode($paymentId));
if(!$payment['ok'] || !is_array($payment['data']??null)){http_response_code(503);exit('Payment status could not be checked yet. Please refresh My Plan later.');}
$p=$payment['data'];
if(($p['order_id']??'')!==$orderId || (int)($p['amount']??0)!==(int)$order['amount_paise'] || ($p['currency']??'')!=='INR'){http_response_code(400);exit('Payment details do not match this order.');}
if(($p['status']??'')!=='captured'){bk_redirect('/subscription.php?payment=processing');}
if(!bk_subscription_mark_paid($db,$order,$paymentId,$p)){http_response_code(503);exit('Payment received; subscription activation is pending. Please refresh My Plan shortly.');}
bk_redirect('/subscription.php?payment=success');
