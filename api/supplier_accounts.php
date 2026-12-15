<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!$database_available || !$mysqli) { http_response_code(503); echo json_encode(['ok'=>false,'message'=>'Database connection unavailable.']); exit; }
require_login();
$mysqli->query("CREATE TABLE IF NOT EXISTS supplier_payments (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 company_id BIGINT UNSIGNED NOT NULL,
 supplier_id BIGINT UNSIGNED NOT NULL,
 payment_date DATE NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 payment_method VARCHAR(30) NOT NULL DEFAULT 'cash',
 reference VARCHAR(120) NOT NULL DEFAULT '',
 notes TEXT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), KEY idx_supplier_payments_scope(user_id,company_id,supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
try{$mysqli->query("ALTER TABLE supplier_payments ADD COLUMN company_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER user_id");}catch(Throwable $e){}
$mysqli->query("CREATE TABLE IF NOT EXISTS purchase_returns(
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,user_id BIGINT UNSIGNED NOT NULL,company_id BIGINT UNSIGNED NOT NULL,supplier_id BIGINT UNSIGNED NOT NULL,purchase_id BIGINT UNSIGNED NOT NULL,return_no VARCHAR(80) NOT NULL,return_date DATE NOT NULL,total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,reason VARCHAR(255) NOT NULL DEFAULT '',created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),KEY idx_purchase_returns_scope(user_id,company_id,purchase_id),KEY idx_purchase_returns_supplier(supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$userId=(int)$_SESSION['user_id'];
if($_SERVER['REQUEST_METHOD']==='GET'){
 $companyId=(int)($_GET['company_id']??0);$supplierId=(int)($_GET['supplier_id']??0);
 $q=$mysqli->prepare("SELECT s.id,s.supplier_name AS name,GREATEST(0,COALESCE(p.total,0)-COALESCE(pr.total,0)) AS purchases,COALESCE(r.total,0) AS payments FROM suppliers s LEFT JOIN (SELECT supplier_id,SUM(total_amount) total FROM purchases WHERE user_id=? AND company_id=? GROUP BY supplier_id) p ON p.supplier_id=s.id LEFT JOIN (SELECT supplier_id,SUM(total_amount) total FROM purchase_returns WHERE user_id=? AND company_id=? GROUP BY supplier_id) pr ON pr.supplier_id=s.id LEFT JOIN (SELECT supplier_id,SUM(amount) total FROM supplier_payments WHERE user_id=? AND company_id=? GROUP BY supplier_id) r ON r.supplier_id=s.id WHERE s.user_id=? AND s.company_id=?".($supplierId>0?" AND s.id=?":"")." ORDER BY s.supplier_name");
 if($supplierId>0)$q->bind_param('iiiiiiiii',$userId,$companyId,$userId,$companyId,$userId,$companyId,$userId,$companyId,$supplierId);else $q->bind_param('iiiiiiii',$userId,$companyId,$userId,$companyId,$userId,$companyId,$userId,$companyId);
 $q->execute();$rows=[];$rs=$q->get_result();while($x=$rs->fetch_assoc()){$x['purchases']=(float)$x['purchases'];$x['payments']=(float)$x['payments'];$x['due']=max(0,$x['purchases']-$x['payments']);$rows[]=$x;}
 $transactions=[];
 if($supplierId>0){
  $t=$mysqli->prepare("SELECT 'Purchase' AS kind,p.purchase_date AS entry_date,p.invoice_no AS reference,p.total_amount AS debit,0 AS credit,p.notes FROM purchases p WHERE p.user_id=? AND p.company_id=? AND p.supplier_id=? UNION ALL SELECT 'Payment' AS kind,sp.payment_date AS entry_date,CONCAT(sp.payment_method,' ',sp.reference) AS reference,0 AS debit,sp.amount AS credit,sp.notes FROM supplier_payments sp WHERE sp.user_id=? AND sp.company_id=? AND sp.supplier_id=? UNION ALL SELECT 'Purchase Return' AS kind,pr.return_date AS entry_date,pr.return_no AS reference,0 AS debit,pr.total_amount AS credit,pr.reason AS notes FROM purchase_returns pr WHERE pr.user_id=? AND pr.company_id=? AND pr.supplier_id=? ORDER BY entry_date DESC");
  $t->bind_param('iiiiiiiii',$userId,$companyId,$supplierId,$userId,$companyId,$supplierId,$userId,$companyId,$supplierId);$t->execute();$tr=$t->get_result();while($x=$tr->fetch_assoc()){$x['debit']=(float)$x['debit'];$x['credit']=(float)$x['credit'];$transactions[]=$x;}
 }
 echo json_encode(['ok'=>true,'csrf'=>csrf_token(),'accounts'=>$rows,'transactions'=>$transactions],JSON_UNESCAPED_UNICODE);exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Method not allowed.']);exit;}
$p=json_decode(file_get_contents('php://input'),true);if(!is_array($p))$p=[];
$t=$_SERVER['HTTP_X_CSRF_TOKEN']??'';if(!is_string($t)||!hash_equals(csrf_token(),$t)){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Session expired. Refresh and try again.']);exit;}
$companyId=(int)($p['company_id']??0);$supplierId=(int)($p['supplier_id']??0);$amount=round((float)($p['amount']??0),2);$date=(string)($p['payment_date']??date('Y-m-d'));$method=(string)($p['payment_method']??'cash');$reference=trim((string)($p['reference']??''));$notes=trim((string)($p['notes']??''));
if($amount<=0||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!in_array($method,['cash','upi','card','bank'],true)){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Valid date, payment mode and positive amount are required.']);exit;}
$s=$mysqli->prepare('SELECT id FROM suppliers WHERE id=? AND user_id=? AND company_id=?');$s->bind_param('iii',$supplierId,$userId,$companyId);$s->execute();if(!$s->get_result()->fetch_assoc()){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Select a valid supplier.']);exit;}
$s=$mysqli->prepare('SELECT COALESCE((SELECT SUM(total_amount) FROM purchases WHERE supplier_id=? AND user_id=? AND company_id=?),0)-COALESCE((SELECT SUM(total_amount) FROM purchase_returns WHERE supplier_id=? AND user_id=? AND company_id=?),0)-COALESCE((SELECT SUM(amount) FROM supplier_payments WHERE supplier_id=? AND user_id=? AND company_id=?),0) AS due');$s->bind_param('iiiiiiiii',$supplierId,$userId,$companyId,$supplierId,$userId,$companyId,$supplierId,$userId,$companyId);$s->execute();$due=max(0,(float)$s->get_result()->fetch_assoc()['due']);
if($amount>$due+0.009){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Payment amount outstanding supplier balance se zyada nahi ho sakta. Current due: '.number_format($due,2)]);exit;}
$s=$mysqli->prepare('INSERT INTO supplier_payments(user_id,company_id,supplier_id,payment_date,amount,payment_method,reference,notes) VALUES(?,?,?,?,?,?,?,?)');$s->bind_param('iiisdsss',$userId,$companyId,$supplierId,$date,$amount,$method,$reference,$notes);$s->execute();
echo json_encode(['ok'=>true,'id'=>(int)$mysqli->insert_id,'due_amount'=>round($due-$amount,2)]);
