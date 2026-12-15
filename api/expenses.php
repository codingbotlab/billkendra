<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if(!$database_available||!$mysqli){http_response_code(503);echo json_encode(['ok'=>false,'message'=>'Database connection unavailable.']);exit;}
require_login();$userId=(int)$_SESSION['user_id'];
$mysqli->query("CREATE TABLE IF NOT EXISTS expenses(
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,user_id BIGINT UNSIGNED NOT NULL,company_id BIGINT UNSIGNED NOT NULL,
 expense_date DATE NOT NULL,category VARCHAR(100) NOT NULL,amount DECIMAL(12,2) NOT NULL,
 payment_method VARCHAR(20) NOT NULL DEFAULT 'cash',reference VARCHAR(120) NOT NULL DEFAULT '',notes TEXT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),KEY idx_expenses_company_date(user_id,company_id,expense_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
if($_SERVER['REQUEST_METHOD']==='GET'){
 $companyId=(int)($_GET['company_id']??0);$s=$mysqli->prepare('SELECT id,expense_date AS date,category,amount,payment_method,reference,notes FROM expenses WHERE user_id=? AND company_id=? ORDER BY expense_date DESC,id DESC');$s->bind_param('ii',$userId,$companyId);$s->execute();$rows=[];$r=$s->get_result();while($x=$r->fetch_assoc()){$x['amount']=(float)$x['amount'];$rows[]=$x;}echo json_encode(['ok'=>true,'csrf'=>csrf_token(),'expenses'=>$rows],JSON_UNESCAPED_UNICODE);exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Method not allowed.']);exit;}
$p=json_decode(file_get_contents('php://input'),true);if(!is_array($p))$p=[];$t=$_SERVER['HTTP_X_CSRF_TOKEN']??'';if(!is_string($t)||!hash_equals(csrf_token(),$t)){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Session expired. Refresh and try again.']);exit;}
$companyId=(int)($p['company_id']??0);$co=$mysqli->prepare('SELECT id FROM companies WHERE id=? AND user_id=?');$co->bind_param('ii',$companyId,$userId);$co->execute();if(!$co->get_result()->fetch_assoc()){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Select a valid company first.']);exit;}
$id=(int)($p['id']??0);$action=(string)($p['action']??'save');
if($action==='delete'){$s=$mysqli->prepare('DELETE FROM expenses WHERE id=? AND user_id=? AND company_id=?');$s->bind_param('iii',$id,$userId,$companyId);$s->execute();echo json_encode(['ok'=>true]);exit;}
$date=(string)($p['date']??date('Y-m-d'));$category=trim((string)($p['category']??''));$amount=(float)($p['amount']??0);$method=(string)($p['payment_method']??'cash');$reference=trim((string)($p['reference']??''));$notes=trim((string)($p['notes']??''));
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||$category===''||$amount<=0||!in_array($method,['cash','upi','card','bank'],true)){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Date, expense category, positive amount and payment mode are required.']);exit;}
if($id){$s=$mysqli->prepare('UPDATE expenses SET expense_date=?,category=?,amount=?,payment_method=?,reference=?,notes=? WHERE id=? AND user_id=? AND company_id=?');$s->bind_param('ssdsssiii',$date,$category,$amount,$method,$reference,$notes,$id,$userId,$companyId);$s->execute();if(!$s->affected_rows){$q=$mysqli->prepare('SELECT id FROM expenses WHERE id=? AND user_id=? AND company_id=?');$q->bind_param('iii',$id,$userId,$companyId);$q->execute();if(!$q->get_result()->fetch_assoc()){http_response_code(404);echo json_encode(['ok'=>false,'message'=>'Expense not found.']);exit;}}}
else{$s=$mysqli->prepare('INSERT INTO expenses(user_id,company_id,expense_date,category,amount,payment_method,reference,notes) VALUES(?,?,?,?,?,?,?,?)');$s->bind_param('iissdsss',$userId,$companyId,$date,$category,$amount,$method,$reference,$notes);$s->execute();$id=(int)$mysqli->insert_id;}
echo json_encode(['ok'=>true,'id'=>$id]);
