<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!$database_available || !$mysqli) { http_response_code(503); echo json_encode(['ok'=>false,'message'=>'Database connection unavailable.']); exit; }
require_login();
$mysqli->query("CREATE TABLE IF NOT EXISTS purchases (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 supplier_id BIGINT UNSIGNED NOT NULL,
 supplier_name VARCHAR(180) NOT NULL,
 invoice_no VARCHAR(100) NOT NULL DEFAULT '',
 purchase_date DATE NOT NULL,
 total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
 notes TEXT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id), KEY idx_purchases_user(user_id), KEY idx_purchases_supplier(supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$userId=(int)$_SESSION['user_id'];
if($_SERVER['REQUEST_METHOD']==='GET'){
 $stmt=$mysqli->prepare('SELECT id,supplier_id,supplier_name,invoice_no,purchase_date,total_amount,notes FROM purchases WHERE user_id=? ORDER BY purchase_date DESC,id DESC');
 $stmt->bind_param('i',$userId);$stmt->execute();$rows=[];$res=$stmt->get_result();while($row=$res->fetch_assoc())$rows[]=$row;
 echo json_encode(['ok'=>true,'csrf'=>csrf_token(),'purchases'=>$rows],JSON_UNESCAPED_UNICODE);exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Method not allowed.']);exit;}
$p=json_decode(file_get_contents('php://input'),true);if(!is_array($p))$p=[];
$token=$_SERVER['HTTP_X_CSRF_TOKEN']??'';if(!is_string($token)||!hash_equals(csrf_token(),$token)){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Session expired. Refresh and try again.']);exit;}
$action=(string)($p['action']??'save');$id=(int)($p['id']??0);
if($action==='delete'){$s=$mysqli->prepare('DELETE FROM purchases WHERE id=? AND user_id=?');$s->bind_param('ii',$id,$userId);$s->execute();echo json_encode(['ok'=>true]);exit;}
$supplierId=(int)($p['supplier_id']??0);$invoice=trim((string)($p['invoice_no']??''));$date=(string)($p['purchase_date']??'');$amount=(float)($p['total_amount']??0);$notes=trim((string)($p['notes']??''));
if($supplierId<1||$date===''||$amount<0){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Supplier, date and valid amount are required.']);exit;}
$s=$mysqli->prepare('SELECT supplier_name FROM suppliers WHERE id=? AND user_id=?');$s->bind_param('ii',$supplierId,$userId);$s->execute();$supplier=$s->get_result()->fetch_assoc();if(!$supplier){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Select a valid supplier.']);exit;}
$name=$supplier['supplier_name'];
if($id>0){$s=$mysqli->prepare('UPDATE purchases SET supplier_id=?,supplier_name=?,invoice_no=?,purchase_date=?,total_amount=?,notes=? WHERE id=? AND user_id=?');$s->bind_param('isssdsii',$supplierId,$name,$invoice,$date,$amount,$notes,$id,$userId);}
else{$s=$mysqli->prepare('INSERT INTO purchases(user_id,supplier_id,supplier_name,invoice_no,purchase_date,total_amount,notes) VALUES(?,?,?,?,?,?,?)');$s->bind_param('iisssds',$userId,$supplierId,$name,$invoice,$date,$amount,$notes);}
$s->execute();echo json_encode(['ok'=>true,'id'=>$id?: (int)$mysqli->insert_id]);
