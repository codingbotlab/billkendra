<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if(!$database_available||!$mysqli){http_response_code(503);echo json_encode(['ok'=>false,'message'=>'Database connection unavailable.']);exit;}
require_login();$userId=(int)$_SESSION['user_id'];
$mysqli->query("CREATE TABLE IF NOT EXISTS parked_bills(
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,user_id BIGINT UNSIGNED NOT NULL,company_id BIGINT UNSIGNED NOT NULL,
 customer_id BIGINT UNSIGNED NULL,customer_name VARCHAR(180) NOT NULL DEFAULT 'Walk-in',customer_phone VARCHAR(30) NOT NULL DEFAULT '',
 items_json LONGTEXT NOT NULL,discount DECIMAL(12,2) NOT NULL DEFAULT 0,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,PRIMARY KEY(id),
 KEY idx_parked_user_company(user_id,company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
if($_SERVER['REQUEST_METHOD']==='GET'){
 $companyId=(int)($_GET['company_id']??0);$s=$mysqli->prepare('SELECT id,customer_id,customer_name AS customer,customer_phone AS phone,items_json,discount,created_at FROM parked_bills WHERE user_id=? AND company_id=? ORDER BY updated_at DESC');$s->bind_param('ii',$userId,$companyId);$s->execute();$rows=[];$r=$s->get_result();while($x=$r->fetch_assoc()){$x['id']=(string)$x['id'];$x['discount']=(float)$x['discount'];$x['items']=json_decode($x['items_json'],true)?:[];unset($x['items_json']);$rows[]=$x;}echo json_encode(['ok'=>true,'csrf'=>csrf_token(),'parked'=>$rows],JSON_UNESCAPED_UNICODE);exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Method not allowed.']);exit;}
$p=json_decode(file_get_contents('php://input'),true);if(!is_array($p))$p=[];$t=$_SERVER['HTTP_X_CSRF_TOKEN']??'';if(!is_string($t)||!hash_equals(csrf_token(),$t)){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Session expired. Refresh and try again.']);exit;}
$companyId=(int)($p['company_id']??0);$co=$mysqli->prepare('SELECT id FROM companies WHERE id=? AND user_id=?');$co->bind_param('ii',$companyId,$userId);$co->execute();if(!$co->get_result()->fetch_assoc()){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Select a valid company first.']);exit;}
$action=(string)($p['action']??'save');$id=(int)($p['id']??0);
if($action==='delete'){$s=$mysqli->prepare('DELETE FROM parked_bills WHERE id=? AND user_id=? AND company_id=?');$s->bind_param('iii',$id,$userId,$companyId);$s->execute();echo json_encode(['ok'=>true]);exit;}
$items=$p['items']??[];if(!is_array($items)||!count($items)){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Add at least one item before parking this bill.']);exit;}
foreach($items as $x){if(!is_array($x)||trim((string)($x['name']??''))===''||(float)($x['qty']??0)<=0){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Invalid bill item.']);exit;}}
$customerId=(int)($p['customer_id']??0);if($customerId){$q=$mysqli->prepare('SELECT id FROM customers WHERE id=? AND user_id=? AND company_id=?');$q->bind_param('iii',$customerId,$userId,$companyId);$q->execute();if(!$q->get_result()->fetch_assoc())$customerId=0;}
$customer=trim((string)($p['customer']??'Walk-in'));$phone=trim((string)($p['phone']??''));$json=json_encode($items,JSON_UNESCAPED_UNICODE);$discount=max(0,(float)($p['discount']??0));
if($id){$s=$mysqli->prepare('UPDATE parked_bills SET customer_id=?,customer_name=?,customer_phone=?,items_json=?,discount=? WHERE id=? AND user_id=? AND company_id=?');$s->bind_param('isssdiii',$customerId,$customer,$phone,$json,$discount,$id,$userId,$companyId);$s->execute();if(!$s->affected_rows){$q=$mysqli->prepare('SELECT id FROM parked_bills WHERE id=? AND user_id=? AND company_id=?');$q->bind_param('iii',$id,$userId,$companyId);$q->execute();if(!$q->get_result()->fetch_assoc()){http_response_code(404);echo json_encode(['ok'=>false,'message'=>'Parked bill not found.']);exit;}}}
else{$s=$mysqli->prepare('INSERT INTO parked_bills(user_id,company_id,customer_id,customer_name,customer_phone,items_json,discount) VALUES(?,?,?,?,?,?,?)');$s->bind_param('iiisssd',$userId,$companyId,$customerId,$customer,$phone,$json,$discount);$s->execute();$id=(int)$mysqli->insert_id;}
echo json_encode(['ok'=>true,'id'=>(string)$id]);
