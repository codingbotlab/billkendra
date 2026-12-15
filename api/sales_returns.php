<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if(!$database_available||!$mysqli){http_response_code(503);echo json_encode(['ok'=>false,'message'=>'Database connection unavailable.']);exit;}
require_login();$userId=(int)$_SESSION['user_id'];
$mysqli->query("CREATE TABLE IF NOT EXISTS sales_returns(
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,user_id BIGINT UNSIGNED NOT NULL,company_id BIGINT UNSIGNED NOT NULL,
 invoice_id BIGINT UNSIGNED NOT NULL,return_no VARCHAR(80) NOT NULL,return_date DATE NOT NULL,
 amount DECIMAL(12,2) NOT NULL DEFAULT 0,refund_method VARCHAR(30) NOT NULL DEFAULT 'cash',reason VARCHAR(255) NOT NULL DEFAULT '',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),UNIQUE KEY uq_return_invoice(user_id,company_id,invoice_id),
 KEY idx_returns_user_company(user_id,company_id,return_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
if($_SERVER['REQUEST_METHOD']==='GET'){
 $companyId=(int)($_GET['company_id']??0);$s=$mysqli->prepare('SELECT r.id,r.invoice_id,r.return_no,r.return_date,r.amount,r.refund_method,r.reason,i.invoice_no,i.customer_name FROM sales_returns r JOIN invoices i ON i.id=r.invoice_id AND i.user_id=r.user_id AND i.company_id=r.company_id WHERE r.user_id=? AND r.company_id=? ORDER BY r.return_date DESC,r.id DESC');$s->bind_param('ii',$userId,$companyId);$s->execute();$rows=[];$rs=$s->get_result();while($x=$rs->fetch_assoc()){$x['amount']=(float)$x['amount'];$rows[]=$x;}echo json_encode(['ok'=>true,'csrf'=>csrf_token(),'returns'=>$rows],JSON_UNESCAPED_UNICODE);exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Method not allowed.']);exit;}
$p=json_decode(file_get_contents('php://input'),true);if(!is_array($p))$p=[];$t=$_SERVER['HTTP_X_CSRF_TOKEN']??'';if(!is_string($t)||!hash_equals(csrf_token(),$t)){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Session expired.']);exit;}
$companyId=(int)($p['company_id']??0);$invoiceId=(int)($p['invoice_id']??0);$method=(string)($p['refund_method']??'cash');$reason=trim((string)($p['reason']??''));$date=(string)($p['return_date']??date('Y-m-d'));
if(!in_array($method,['cash','upi','card','credit'],true)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Valid return date and refund method required.']);exit;}
$mysqli->begin_transaction();
try{
 $s=$mysqli->prepare('SELECT id,invoice_no,total,status FROM invoices WHERE id=? AND user_id=? AND company_id=? FOR UPDATE');$s->bind_param('iii',$invoiceId,$userId,$companyId);$s->execute();$invoice=$s->get_result()->fetch_assoc();if(!$invoice)throw new RuntimeException('Invoice not found.');
 if(($invoice['status']??'paid')==='returned')throw new RuntimeException('This invoice has already been returned.');
 $q=$mysqli->prepare('SELECT product_id,qty FROM invoice_items WHERE invoice_id=? AND user_id=? AND company_id=?');$q->bind_param('iii',$invoiceId,$userId,$companyId);$q->execute();$items=$q->get_result();
 while($it=$items->fetch_assoc()){if((int)$it['product_id']>0){$pid=(int)$it['product_id'];$qty=(float)$it['qty'];$u=$mysqli->prepare('UPDATE products SET stock=stock+? WHERE id=? AND user_id=? AND company_id=?');$u->bind_param('diii',$qty,$pid,$userId,$companyId);$u->execute();}}
 $returnNo='SR-'.$invoice['invoice_no'];$amount=(float)$invoice['total'];$s=$mysqli->prepare('INSERT INTO sales_returns(user_id,company_id,invoice_id,return_no,return_date,amount,refund_method,reason) VALUES(?,?,?,?,?,?,?,?)');$s->bind_param('iiissdss',$userId,$companyId,$invoiceId,$returnNo,$date,$amount,$method,$reason);$s->execute();
 $u=$mysqli->prepare("UPDATE invoices SET status='returned',paid_amount=0,due_amount=0 WHERE id=? AND user_id=? AND company_id=?");$u->bind_param('iii',$invoiceId,$userId,$companyId);$u->execute();
 $mysqli->commit();echo json_encode(['ok'=>true,'return_no'=>$returnNo,'amount'=>$amount]);
}catch(Throwable $e){$mysqli->rollback();http_response_code(422);echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);}
