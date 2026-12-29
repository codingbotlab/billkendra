<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/subscriptions.php';
require_once __DIR__ . '/includes/pass.php';
$user=bk_require_login();
if(bk_is_staff_session()){http_response_code(403);exit('Account owner required.');}
if($_SERVER['REQUEST_METHOD']!=='POST'||!bk_verify_csrf()){http_response_code(400);exit('Invalid payment verification request.');}
$db=bk_db();bk_tools_pass_schema($db);
$secret=bk_razorpay_key_secret();
if($secret===''){http_response_code(503);exit('Payment verification is not configured.');}
$uid=(int)$user['id'];$localId=(int)($_POST['local_order_id']??0);$orderId=(string)($_POST['razorpay_order_id']??'');$paymentId=(string)($_POST['razorpay_payment_id']??'');$signature=(string)($_POST['razorpay_signature']??'');
if($localId<1||!preg_match('/^order_[A-Za-z0-9]+$/',$orderId)||!preg_match('/^pay_[A-Za-z0-9]+$/',$paymentId)||!preg_match('/^[a-f0-9]{64}$/i',$signature)){http_response_code(400);exit('Payment details are incomplete.');}
$st=$db->prepare("SELECT * FROM bk_tools_pass_orders WHERE id=? AND user_id=? AND gateway='razorpay' AND tool_slug<>'' LIMIT 1");
$st->bind_param('ii',$localId,$uid);$st->execute();$order=$st->get_result()->fetch_assoc();$st->close();
if(!$order){http_response_code(404);exit('Tool payment order not found.');}
if(!hash_equals((string)$order['gateway_order_id'],$orderId)){http_response_code(400);exit('Payment order does not match our records.');}
$expected=hash_hmac('sha256',$orderId.'|'.$paymentId,$secret);
if(!hash_equals($expected,$signature)){http_response_code(400);exit('Payment signature could not be verified.');}
if((string)$order['status']==='paid'&&hash_equals((string)$order['gateway_payment_id'],$paymentId)){header('Location: /tools/?payment=success');exit;}
$payment=bk_razorpay_request('GET','/payments/'.rawurlencode($paymentId));
if(!$payment['ok']||!is_array($payment['data']??null)){http_response_code(503);exit('Payment status could not be checked. Please try again.');}
$p=$payment['data'];
if(($p['order_id']??'')!==$orderId||(int)($p['amount']??0)!==(int)$order['amount_paise']||($p['currency']??'')!=='INR'){http_response_code(400);exit('Payment details do not match this order.');}
if(($p['status']??'')!=='captured'){header('Location: /tools/tool-access.php?tool='.rawurlencode((string)$order['tool_slug']).'&payment=processing');exit;}
$months=max(1,min(12,(int)$order['duration_months']));
$expires=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->modify('+'.$months.' months')->format('Y-m-d H:i:s');
try{
 $db->begin_transaction();
 $lock=$db->prepare("SELECT status,gateway_payment_id FROM bk_tools_pass_orders WHERE id=? AND user_id=? FOR UPDATE");
 $lock->bind_param('ii',$localId,$uid);$lock->execute();$fresh=$lock->get_result()->fetch_assoc();$lock->close();
 if(!$fresh)throw new RuntimeException('Order not found.');
 if((string)$fresh['status']==='paid'){
  if(!hash_equals((string)$fresh['gateway_payment_id'],$paymentId))throw new RuntimeException('A different payment is already attached.');
  $db->commit();header('Location: /tools/?payment=success');exit;
 }
 $up=$db->prepare("UPDATE bk_tools_pass_orders SET status='paid',gateway_payment_id=?,paid_at=NOW() WHERE id=? AND status IN ('created','creating')");
 $up->bind_param('si',$paymentId,$localId);if(!$up->execute()||$up->affected_rows!==1)throw new RuntimeException('Order could not be marked paid.');$up->close();
 $slug=(string)$order['tool_slug'];$planTerm=(string)$order['plan_term'];
 $access=$db->prepare("INSERT INTO bk_tool_access (user_id,tool_slug,plan_term,status,starts_at,expires_at,source) VALUES (?,?,?,'active',NOW(),?,'razorpay') ON DUPLICATE KEY UPDATE plan_term=VALUES(plan_term),status='active',starts_at=VALUES(starts_at),expires_at=VALUES(expires_at),source='razorpay'");
 if(!$access)throw new RuntimeException('Access activation could not be prepared.');
 $access->bind_param('isss',$uid,$slug,$planTerm,$expires);
 if(!$access->execute())throw new RuntimeException('Tool access activation failed.');$access->close();
 $db->commit();
}catch(Throwable $e){$db->rollback();error_log('BillKendra tool payment activation failed: '.$e->getMessage());http_response_code(503);exit('Payment received but access activation is pending. Please contact support.');}
header('Location: /tools/?payment=success');exit;
