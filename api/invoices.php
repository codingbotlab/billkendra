<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!$database_available || !$mysqli) { http_response_code(503); echo json_encode(['ok'=>false,'message'=>'Database connection unavailable.']); exit; }
require_login();
$userId=(int)$_SESSION['user_id'];

$mysqli->query("CREATE TABLE IF NOT EXISTS invoices (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, user_id BIGINT UNSIGNED NOT NULL, company_id BIGINT UNSIGNED NOT NULL,
 customer_id BIGINT UNSIGNED NULL, invoice_no VARCHAR(80) NOT NULL, invoice_date DATE NOT NULL,
 customer_name VARCHAR(180) NOT NULL DEFAULT 'Walk-in', customer_phone VARCHAR(30) NOT NULL DEFAULT '',
 subtotal DECIMAL(12,2) NOT NULL DEFAULT 0, discount DECIMAL(12,2) NOT NULL DEFAULT 0,
 tax_total DECIMAL(12,2) NOT NULL DEFAULT 0, total DECIMAL(12,2) NOT NULL DEFAULT 0,
 status VARCHAR(20) NOT NULL DEFAULT 'paid', payment_method VARCHAR(20) NOT NULL DEFAULT 'cash',
 paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0, due_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
 cash_amount DECIMAL(12,2) NOT NULL DEFAULT 0, upi_amount DECIMAL(12,2) NOT NULL DEFAULT 0, card_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
 notes TEXT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id), UNIQUE KEY uq_invoice_company_no(user_id,company_id,invoice_no), KEY idx_invoice_user_company_date(user_id,company_id,invoice_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$invoiceColumns=[
 'status'=>"ALTER TABLE invoices ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'paid'",
 'payment_method'=>"ALTER TABLE invoices ADD COLUMN payment_method VARCHAR(20) NOT NULL DEFAULT 'cash'",
 'paid_amount'=>"ALTER TABLE invoices ADD COLUMN paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0",
 'due_amount'=>"ALTER TABLE invoices ADD COLUMN due_amount DECIMAL(12,2) NOT NULL DEFAULT 0",
 'cash_amount'=>"ALTER TABLE invoices ADD COLUMN cash_amount DECIMAL(12,2) NOT NULL DEFAULT 0",
 'upi_amount'=>"ALTER TABLE invoices ADD COLUMN upi_amount DECIMAL(12,2) NOT NULL DEFAULT 0",
 'card_amount'=>"ALTER TABLE invoices ADD COLUMN card_amount DECIMAL(12,2) NOT NULL DEFAULT 0"
];
foreach($invoiceColumns as $column=>$sql){$safe=$mysqli->real_escape_string($column);$check=$mysqli->query("SHOW COLUMNS FROM invoices LIKE '$safe'");if(!$check||!$check->num_rows){$mysqli->query($sql);}}
$mysqli->query("UPDATE invoices SET paid_amount=total,due_amount=0 WHERE status='paid' AND paid_amount=0 AND due_amount=0 AND total>0");

$mysqli->query("CREATE TABLE IF NOT EXISTS invoice_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, invoice_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
 company_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NULL, product_name VARCHAR(220) NOT NULL, hsn VARCHAR(30) NOT NULL DEFAULT '',
 qty DECIMAL(12,3) NOT NULL DEFAULT 0, rate DECIMAL(12,2) NOT NULL DEFAULT 0, gst DECIMAL(5,2) NOT NULL DEFAULT 0,
 amount DECIMAL(12,2) NOT NULL DEFAULT 0, cost_rate DECIMAL(12,2) NOT NULL DEFAULT 0,
 PRIMARY KEY(id), KEY idx_invoice_items_invoice(invoice_id), KEY idx_invoice_items_product(product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$check=$mysqli->query("SHOW COLUMNS FROM invoice_items LIKE 'hsn'");if(!$check||!$check->num_rows)$mysqli->query("ALTER TABLE invoice_items ADD COLUMN hsn VARCHAR(30) NOT NULL DEFAULT '' AFTER product_name");
$check=$mysqli->query("SHOW COLUMNS FROM invoice_items LIKE 'cost_rate'");if(!$check||!$check->num_rows)$mysqli->query("ALTER TABLE invoice_items ADD COLUMN cost_rate DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER amount");
$mysqli->query("CREATE TABLE IF NOT EXISTS invoice_payments(
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,user_id BIGINT UNSIGNED NOT NULL,company_id BIGINT UNSIGNED NOT NULL,
 invoice_id BIGINT UNSIGNED NOT NULL,payment_date DATE NOT NULL,amount DECIMAL(12,2) NOT NULL,
 method VARCHAR(20) NOT NULL DEFAULT 'cash',reference VARCHAR(120) NOT NULL DEFAULT '',created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),KEY idx_invoice_payments_invoice(invoice_id),KEY idx_invoice_payments_company(user_id,company_id,payment_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

if($_SERVER['REQUEST_METHOD']==='GET'){
 $companyId=(int)($_GET['company_id']??0);
 $s=$mysqli->prepare('SELECT id,customer_id,invoice_no AS no,invoice_date AS date,customer_name AS customer,customer_phone AS phone,subtotal,discount,tax_total,total,status,payment_method,paid_amount,due_amount,cash_amount,upi_amount,card_amount FROM invoices WHERE user_id=? AND company_id=? ORDER BY invoice_date DESC,id DESC');
 $s->bind_param('ii',$userId,$companyId);$s->execute();$rows=[];$r=$s->get_result();$wanted=[];
 while($x=$r->fetch_assoc()){$x['id']=(string)$x['id'];foreach(['subtotal','discount','tax_total','total','paid_amount','due_amount','cash_amount','upi_amount','card_amount'] as $k)$x[$k]=(float)$x[$k];$x['items']=[];$key=$x['id'];$wanted[$key]=true;$rows[$key]=$x;}
 if($wanted){$q=$mysqli->prepare('SELECT invoice_id,product_id,product_name AS name,hsn,qty,rate,gst,amount,cost_rate FROM invoice_items WHERE user_id=? AND company_id=? ORDER BY id');$q->bind_param('ii',$userId,$companyId);$q->execute();$ir=$q->get_result();while($it=$ir->fetch_assoc()){$key=(string)$it['invoice_id'];if(isset($wanted[$key])){foreach(['qty','rate','gst','amount','cost_rate'] as $k)$it[$k]=(float)$it[$k];$rows[$key]['items'][]=$it;}}}
 echo json_encode(['ok'=>true,'csrf'=>csrf_token(),'invoices'=>array_values($rows)],JSON_UNESCAPED_UNICODE);exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Method not allowed.']);exit;}
$p=json_decode(file_get_contents('php://input'),true);if(!is_array($p))$p=[];
$t=$_SERVER['HTTP_X_CSRF_TOKEN']??'';if(!is_string($t)||!hash_equals(csrf_token(),$t)){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Session expired. Refresh and try again.']);exit;}
$companyId=(int)($p['company_id']??0);$co=$mysqli->prepare('SELECT id FROM companies WHERE id=? AND user_id=?');$co->bind_param('ii',$companyId,$userId);$co->execute();if(!$co->get_result()->fetch_assoc()){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Select a valid company first.']);exit;}
$action=(string)($p['action']??'save');$id=(int)($p['id']??0);

if($action==='receive_payment'){
 $amount=max(0,(float)($p['amount']??0));$method=(string)($p['method']??'cash');$date=(string)($p['date']??date('Y-m-d'));$reference=trim((string)($p['reference']??''));
 if($amount<=0||!in_array($method,['cash','upi','card'],true)||!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$date)){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Enter a valid amount, date and payment method.']);exit;}
 $mysqli->begin_transaction();try{
  $q=$mysqli->prepare('SELECT total,paid_amount,due_amount,status,payment_method FROM invoices WHERE id=? AND user_id=? AND company_id=? FOR UPDATE');$q->bind_param('iii',$id,$userId,$companyId);$q->execute();$head=$q->get_result()->fetch_assoc();if(!$head)throw new RuntimeException('Invoice not found.');if(($head['status']??'')==='returned')throw new RuntimeException('Returned invoice cannot receive payment.');
  $due=(float)$head['due_amount'];if($amount>$due+0.01)throw new RuntimeException('Payment amount cannot exceed outstanding due of ₹'.number_format($due,2));
  $paid=(float)$head['paid_amount']+$amount;$due=max(0,(float)$head['total']-$paid);$status=$due<=0.009?'paid':($paid>0?'partial':'unpaid');
  $q=$mysqli->prepare('UPDATE invoices SET paid_amount=?,due_amount=?,status=?,payment_method=IF(payment_method=?,payment_method,\'split\'),cash_amount=cash_amount+?,upi_amount=upi_amount+?,card_amount=card_amount+? WHERE id=? AND user_id=? AND company_id=?');
  $cashAdd=$method==='cash'?$amount:0;$upiAdd=$method==='upi'?$amount:0;$cardAdd=$method==='card'?$amount:0;
  $q->bind_param('ddssdddiii',$paid,$due,$status,$method,$cashAdd,$upiAdd,$cardAdd,$id,$userId,$companyId);$q->execute();
  $ins=$mysqli->prepare('INSERT INTO invoice_payments(user_id,company_id,invoice_id,payment_date,amount,method,reference) VALUES(?,?,?,?,?,?,?)');$ins->bind_param('iiisdss',$userId,$companyId,$id,$date,$amount,$method,$reference);$ins->execute();
  $mysqli->commit();echo json_encode(['ok'=>true,'paid_amount'=>$paid,'due_amount'=>$due,'status'=>$status]);
 }catch(Throwable $e){$mysqli->rollback();http_response_code(422);echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);}exit;
}
if($action==='delete'){
 $mysqli->begin_transaction();
 try{
  $q=$mysqli->prepare("SELECT status,paid_amount FROM invoices WHERE id=? AND user_id=? AND company_id=? FOR UPDATE");$q->bind_param('iii',$id,$userId,$companyId);$q->execute();$head=$q->get_result()->fetch_assoc();if(!$head)throw new RuntimeException('Invoice not found.');
  if(($head['status']??'')==='returned')throw new RuntimeException('Returned invoice is locked to preserve the return record.');
  $payments=$mysqli->prepare('SELECT COUNT(*) AS total FROM invoice_payments WHERE invoice_id=? AND user_id=? AND company_id=?');$payments->bind_param('iii',$id,$userId,$companyId);$payments->execute();if((float)$head['paid_amount']>0.009||(int)$payments->get_result()->fetch_assoc()['total']>0)throw new RuntimeException('This invoice has received payment. Use Sales Return to reverse it and keep the payment history.');
  $q=$mysqli->prepare('SELECT product_id,qty FROM invoice_items WHERE invoice_id=? AND user_id=? AND company_id=?');$q->bind_param('iii',$id,$userId,$companyId);$q->execute();$rr=$q->get_result();
  while($x=$rr->fetch_assoc()){if((int)$x['product_id']>0){$pid=(int)$x['product_id'];$qty=(float)$x['qty'];$u=$mysqli->prepare('UPDATE products SET stock=stock+? WHERE id=? AND user_id=? AND company_id=?');$u->bind_param('diii',$qty,$pid,$userId,$companyId);$u->execute();}}
  $d=$mysqli->prepare('DELETE FROM invoice_items WHERE invoice_id=? AND user_id=? AND company_id=?');$d->bind_param('iii',$id,$userId,$companyId);$d->execute();
  $d=$mysqli->prepare('DELETE FROM invoices WHERE id=? AND user_id=? AND company_id=?');$d->bind_param('iii',$id,$userId,$companyId);$d->execute();
  $mysqli->commit();echo json_encode(['ok'=>true]);
 }catch(Throwable $e){$mysqli->rollback();http_response_code(422);echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);}exit;
}

$no=trim((string)($p['no']??''));$date=(string)($p['date']??date('Y-m-d'));$customerId=(int)($p['customer_id']??0);$customer=trim((string)($p['customer']??'Walk-in'));$phone=trim((string)($p['phone']??''));$items=$p['items']??[];$discount=max(0,(float)($p['discount']??0));$notes=trim((string)($p['notes']??''));
$method=(string)($p['payment_method']??'cash');$cash=max(0,(float)($p['cash_amount']??0));$upi=max(0,(float)($p['upi_amount']??0));$card=max(0,(float)($p['card_amount']??0));
if(!in_array($method,['cash','upi','card','split','credit'],true))$method='cash';
if($no===''||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!is_array($items)||!count($items)){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Invoice number, date and at least one item are required.']);exit;}
if($customerId){$c=$mysqli->prepare('SELECT customer_name,mobile FROM customers WHERE id=? AND user_id=? AND company_id=?');$c->bind_param('iii',$customerId,$userId,$companyId);$c->execute();$cr=$c->get_result()->fetch_assoc();if(!$cr){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Invalid customer selected.']);exit;}$customer=$cr['customer_name'];$phone=$cr['mobile'];}
$subtotal=0;$tax=0;$clean=[];
foreach($items as $it){
 $name=trim((string)($it['name']??''));$qty=(float)($it['qty']??0);$rate=(float)($it['rate']??0);$gst=max(0,min(100,(float)($it['gst']??0)));$pid=(int)($it['product_id']??0);$hsn=trim((string)($it['hsn']??''));
 if($name===''||$qty<=0||$qty>100000||$rate<0){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Each invoice row needs an item and a positive quantity.']);exit;}
 $base=$qty*$rate;$amount=$base*(1+$gst/100);$subtotal+=$base;$tax+=$base*$gst/100;$cost=0;
 if($pid){$q=$mysqli->prepare('SELECT purchase_rate,hsn FROM products WHERE id=? AND user_id=? AND company_id=?');$q->bind_param('iii',$pid,$userId,$companyId);$q->execute();$product=$q->get_result()->fetch_assoc();if(!$product){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Invalid product selected.']);exit;}$cost=(float)$product['purchase_rate'];if($hsn==='')$hsn=(string)$product['hsn'];}
 $clean[]=['name'=>$name,'hsn'=>$hsn,'qty'=>$qty,'rate'=>$rate,'gst'=>$gst,'amount'=>$amount,'product_id'=>$pid,'cost_rate'=>$cost];
}
$discount=min($discount,$subtotal);$total=max(0,$subtotal+$tax-$discount);
$paid=max(0,(float)($p['paid_amount']??($method==='credit'?0:$total)));$paid=min($paid,$total);$due=max(0,$total-$paid);
if($method==='credit'){$paid=0;$due=$total;$cash=$upi=$card=0;}
elseif($method==='cash'){$cash=$paid;$upi=$card=0;}
elseif($method==='upi'){$upi=$paid;$cash=$card=0;}
elseif($method==='card'){$card=$paid;$cash=$upi=0;}
else{$split=$cash+$upi+$card;if($split>$total+0.009){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Split payment total cannot exceed invoice amount.']);exit;}if($split>0){$paid=$split;$due=max(0,$total-$paid);}else{$cash=$paid;$upi=$card=0;}}
$status=$due<=0.009?'paid':($paid>0?'partial':'unpaid');
if(!$id){$find=$mysqli->prepare('SELECT id FROM invoices WHERE user_id=? AND company_id=? AND invoice_no=? LIMIT 1');$find->bind_param('iis',$userId,$companyId,$no);$find->execute();$found=$find->get_result()->fetch_assoc();if($found)$id=(int)$found['id'];}
$mysqli->begin_transaction();
try{
 if($id){
  $old=$mysqli->prepare('SELECT status FROM invoices WHERE id=? AND user_id=? AND company_id=? FOR UPDATE');$old->bind_param('iii',$id,$userId,$companyId);$old->execute();$oldHead=$old->get_result()->fetch_assoc();if(!$oldHead)throw new RuntimeException('Invoice not found.');if(($oldHead['status']??'')==='returned')throw new RuntimeException('Returned invoice cannot be edited.');
  $q=$mysqli->prepare('SELECT product_id,qty FROM invoice_items WHERE invoice_id=? AND user_id=? AND company_id=?');$q->bind_param('iii',$id,$userId,$companyId);$q->execute();$rr=$q->get_result();
  while($x=$rr->fetch_assoc()){if((int)$x['product_id']>0){$pid=(int)$x['product_id'];$qty=(float)$x['qty'];$u=$mysqli->prepare('UPDATE products SET stock=stock+? WHERE id=? AND user_id=? AND company_id=?');$u->bind_param('diii',$qty,$pid,$userId,$companyId);$u->execute();}}
  $d=$mysqli->prepare('DELETE FROM invoice_items WHERE invoice_id=? AND user_id=? AND company_id=?');$d->bind_param('iii',$id,$userId,$companyId);$d->execute();
  $u=$mysqli->prepare('UPDATE invoices SET customer_id=?,invoice_no=?,invoice_date=?,customer_name=?,customer_phone=?,subtotal=?,discount=?,tax_total=?,total=?,status=?,payment_method=?,paid_amount=?,due_amount=?,cash_amount=?,upi_amount=?,card_amount=?,notes=? WHERE id=? AND user_id=? AND company_id=?');
  $u->bind_param('issssddddssdddddsiii',$customerId,$no,$date,$customer,$phone,$subtotal,$discount,$tax,$total,$status,$method,$paid,$due,$cash,$upi,$card,$notes,$id,$userId,$companyId);$u->execute();
 }else{
  $u=$mysqli->prepare('INSERT INTO invoices(user_id,company_id,customer_id,invoice_no,invoice_date,customer_name,customer_phone,subtotal,discount,tax_total,total,status,payment_method,paid_amount,due_amount,cash_amount,upi_amount,card_amount,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
  $u->bind_param('iiissssddddssddddds',$userId,$companyId,$customerId,$no,$date,$customer,$phone,$subtotal,$discount,$tax,$total,$status,$method,$paid,$due,$cash,$upi,$card,$notes);$u->execute();$id=(int)$mysqli->insert_id;
 }
 $ins=$mysqli->prepare('INSERT INTO invoice_items(invoice_id,user_id,company_id,product_id,product_name,hsn,qty,rate,gst,amount,cost_rate) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
 foreach($clean as $x){
  $pid=$x['product_id'];
  if($pid){$u=$mysqli->prepare('UPDATE products SET stock=stock-? WHERE id=? AND user_id=? AND company_id=? AND stock>=?');$qty=$x['qty'];$u->bind_param('diiid',$qty,$pid,$userId,$companyId,$qty);$u->execute();if($u->affected_rows!==1)throw new RuntimeException('Insufficient stock for '.$x['name'].'. Available stock is lower than the bill quantity.');}
  $ins->bind_param('iiiissddddd',$id,$userId,$companyId,$pid,$x['name'],$x['hsn'],$x['qty'],$x['rate'],$x['gst'],$x['amount'],$x['cost_rate']);$ins->execute();
 }
 $mysqli->commit();echo json_encode(['ok'=>true,'id'=>(string)$id,'total'=>$total,'paid_amount'=>$paid,'due_amount'=>$due,'status'=>$status]);
}catch(Throwable $e){$mysqli->rollback();http_response_code(422);echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);}
