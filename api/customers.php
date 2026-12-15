<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!$database_available || !$mysqli) { http_response_code(503); echo json_encode(['ok'=>false,'message'=>'Database connection unavailable.']); exit; }
require_login();
$userId=(int)$_SESSION['user_id'];
$mysqli->query("CREATE TABLE IF NOT EXISTS customers (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, user_id BIGINT UNSIGNED NOT NULL, company_id BIGINT UNSIGNED NOT NULL,
 customer_name VARCHAR(180) NOT NULL, mobile VARCHAR(30) NOT NULL DEFAULT '', email VARCHAR(190) NOT NULL DEFAULT '',
 gstin VARCHAR(20) NOT NULL DEFAULT '', address TEXT NULL, city VARCHAR(100) NOT NULL DEFAULT '',
 state VARCHAR(100) NOT NULL DEFAULT '', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id), KEY idx_customers_user_company(user_id,company_id), KEY idx_customers_mobile(user_id,company_id,mobile)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
if($_SERVER['REQUEST_METHOD']==='GET'){
 $companyId=(int)($_GET['company_id']??0);
 $s=$mysqli->prepare('SELECT id,company_id,customer_name AS name,mobile AS phone,email,gstin,address,city,state FROM customers WHERE user_id=? AND company_id=? ORDER BY customer_name');
 $s->bind_param('ii',$userId,$companyId);$s->execute();$rows=[];$r=$s->get_result();while($x=$r->fetch_assoc())$rows[]=$x;
 echo json_encode(['ok'=>true,'csrf'=>csrf_token(),'customers'=>$rows],JSON_UNESCAPED_UNICODE);exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Method not allowed.']);exit;}
$p=json_decode(file_get_contents('php://input'),true);if(!is_array($p))$p=[];
$t=$_SERVER['HTTP_X_CSRF_TOKEN']??'';if(!is_string($t)||!hash_equals(csrf_token(),$t)){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Session expired. Refresh and try again.']);exit;}
$companyId=(int)($p['company_id']??0);$co=$mysqli->prepare('SELECT id FROM companies WHERE id=? AND user_id=?');$co->bind_param('ii',$companyId,$userId);$co->execute();if(!$co->get_result()->fetch_assoc()){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Select a valid company first.']);exit;}
$action=(string)($p['action']??'save');$id=(int)($p['id']??0);
if($action==='delete'){$s=$mysqli->prepare('SELECT id FROM invoices WHERE customer_id=? AND user_id=? AND company_id=? LIMIT 1');$s->bind_param('iii',$id,$userId,$companyId);$s->execute();if($s->get_result()->fetch_assoc()){http_response_code(409);echo json_encode(['ok'=>false,'message'=>'Is customer ke invoices maujood hain. Pehle invoices manage karein.']);exit;}$s=$mysqli->prepare('DELETE FROM customers WHERE id=? AND user_id=? AND company_id=?');$s->bind_param('iii',$id,$userId,$companyId);$s->execute();echo json_encode(['ok'=>true]);exit;}
$name=trim((string)($p['name']??''));if($name===''){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Customer name is required.']);exit;}
$phone=trim((string)($p['phone']??''));$email=trim((string)($p['email']??''));$gstin=strtoupper(trim((string)($p['gstin']??'')));$address=trim((string)($p['address']??''));$city=trim((string)($p['city']??''));$state=trim((string)($p['state']??''));
if($id){$s=$mysqli->prepare('UPDATE customers SET customer_name=?,mobile=?,email=?,gstin=?,address=?,city=?,state=? WHERE id=? AND user_id=? AND company_id=?');$s->bind_param('sssssssiii',$name,$phone,$email,$gstin,$address,$city,$state,$id,$userId,$companyId);$s->execute();if(!$s->affected_rows){$q=$mysqli->prepare('SELECT id FROM customers WHERE id=? AND user_id=? AND company_id=?');$q->bind_param('iii',$id,$userId,$companyId);$q->execute();if(!$q->get_result()->fetch_assoc()){http_response_code(404);echo json_encode(['ok'=>false,'message'=>'Customer not found.']);exit;}}}
else{$s=$mysqli->prepare('INSERT INTO customers(user_id,company_id,customer_name,mobile,email,gstin,address,city,state) VALUES(?,?,?,?,?,?,?,?,?)');$s->bind_param('iisssssss',$userId,$companyId,$name,$phone,$email,$gstin,$address,$city,$state);$s->execute();$id=(int)$mysqli->insert_id;}
echo json_encode(['ok'=>true,'id'=>$id]);
