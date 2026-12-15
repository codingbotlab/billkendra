<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if(!$database_available||!$mysqli){http_response_code(503);echo json_encode(['ok'=>false,'message'=>'Database connection unavailable.']);exit;}
require_login();
$userId=(int)$_SESSION['user_id'];
$mysqli->query("CREATE TABLE IF NOT EXISTS purchase_returns(
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,user_id BIGINT UNSIGNED NOT NULL,company_id BIGINT UNSIGNED NOT NULL,supplier_id BIGINT UNSIGNED NOT NULL,purchase_id BIGINT UNSIGNED NOT NULL,return_no VARCHAR(80) NOT NULL,return_date DATE NOT NULL,total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,reason VARCHAR(255) NOT NULL DEFAULT '',created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),KEY idx_purchase_returns_scope(user_id,company_id,purchase_id),KEY idx_purchase_returns_supplier(supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$mysqli->query("CREATE TABLE IF NOT EXISTS purchase_return_items(
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,return_id BIGINT UNSIGNED NOT NULL,purchase_item_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,company_id BIGINT UNSIGNED NOT NULL,product_name VARCHAR(220) NOT NULL,sku VARCHAR(100) NOT NULL DEFAULT '',qty DECIMAL(12,3) NOT NULL,purchase_rate DECIMAL(12,2) NOT NULL,amount DECIMAL(12,2) NOT NULL,PRIMARY KEY(id),KEY idx_purchase_return_items_return(return_id),KEY idx_purchase_return_items_item(purchase_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
if($_SERVER['REQUEST_METHOD']==='GET'){
 $companyId=(int)($_GET['company_id']??0);$purchaseId=(int)($_GET['purchase_id']??0);
 if($purchaseId){
  $q=$mysqli->prepare("SELECT pi.id,pi.product_name,pi.sku,pi.qty,pi.purchase_rate,pi.amount,COALESCE((SELECT SUM(pri.qty) FROM purchase_return_items pri JOIN purchase_returns pr ON pr.id=pri.return_id WHERE pri.purchase_item_id=pi.id AND pri.user_id=? AND pri.company_id=?),0) returned_qty FROM purchase_items pi JOIN purchases p ON p.id=pi.purchase_id AND p.user_id=pi.user_id AND p.company_id=pi.company_id WHERE p.id=? AND p.user_id=? AND p.company_id=? ORDER BY pi.id");
  $q->bind_param('iiiii',$userId,$companyId,$purchaseId,$userId,$companyId);$q->execute();$items=[];$rr=$q->get_result();while($x=$rr->fetch_assoc()){$x['qty']=(float)$x['qty'];$x['purchase_rate']=(float)$x['purchase_rate'];$x['returned_qty']=(float)$x['returned_qty'];$x['available_qty']=max(0,$x['qty']-$x['returned_qty']);$items[]=$x;}
  $p=$mysqli->prepare('SELECT id,supplier_name,invoice_no,purchase_date FROM purchases WHERE id=? AND user_id=? AND company_id=?');$p->bind_param('iii',$purchaseId,$userId,$companyId);$p->execute();$purchase=$p->get_result()->fetch_assoc();
  echo json_encode(['ok'=>true,'purchase'=>$purchase,'items'=>$items,'csrf'=>csrf_token()],JSON_UNESCAPED_UNICODE);exit;
 }
 $q=$mysqli->prepare('SELECT pr.id,pr.return_no,pr.return_date,pr.purchase_id,pr.supplier_id,pr.total_amount,pr.reason,p.invoice_no,p.supplier_name FROM purchase_returns pr LEFT JOIN purchases p ON p.id=pr.purchase_id AND p.user_id=pr.user_id AND p.company_id=pr.company_id WHERE pr.user_id=? AND pr.company_id=? ORDER BY pr.return_date DESC,pr.id DESC');
 $q->bind_param('ii',$userId,$companyId);$q->execute();$rows=[];$rr=$q->get_result();while($x=$rr->fetch_assoc()){$x['total_amount']=(float)$x['total_amount'];$rows[]=$x;}
 echo json_encode(['ok'=>true,'returns'=>$rows,'csrf'=>csrf_token()],JSON_UNESCAPED_UNICODE);exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Method not allowed.']);exit;}
$p=json_decode(file_get_contents('php://input'),true);if(!is_array($p))$p=[];
if(!hash_equals(csrf_token(),(string)($_SERVER['HTTP_X_CSRF_TOKEN']??''))){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Session expired. Refresh and try again.']);exit;}
$companyId=(int)($p['company_id']??0);$purchaseId=(int)($p['purchase_id']??0);$date=(string)($p['return_date']??date('Y-m-d'));$reason=trim((string)($p['reason']??''));$items=$p['items']??[];
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!is_array($items)||!count($items)){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Valid return date and at least one item are required.']);exit;}
$mysqli->begin_transaction();
try{
 $q=$mysqli->prepare('SELECT supplier_id,supplier_name,invoice_no FROM purchases WHERE id=? AND user_id=? AND company_id=? FOR UPDATE');$q->bind_param('iii',$purchaseId,$userId,$companyId);$q->execute();$purchase=$q->get_result()->fetch_assoc();if(!$purchase)throw new RuntimeException('Purchase not found.');
 $clean=[];$total=0.0;
 foreach($items as $it){$itemId=(int)($it['purchase_item_id']??0);$qty=(float)($it['qty']??0);if($qty<=0)continue;
  $q=$mysqli->prepare("SELECT pi.product_name,pi.sku,pi.color,pi.size,pi.qty,pi.purchase_rate,COALESCE((SELECT SUM(pri.qty) FROM purchase_return_items pri JOIN purchase_returns pr ON pr.id=pri.return_id WHERE pri.purchase_item_id=pi.id AND pri.user_id=? AND pri.company_id=?),0) returned_qty FROM purchase_items pi WHERE pi.id=? AND pi.purchase_id=? AND pi.user_id=? AND pi.company_id=? FOR UPDATE");
  $q->bind_param('iiiiii',$userId,$companyId,$itemId,$purchaseId,$userId,$companyId);$q->execute();$line=$q->get_result()->fetch_assoc();if(!$line)throw new RuntimeException('Invalid purchase item.');
  $available=(float)$line['qty']-(float)$line['returned_qty'];if($qty>$available+0.0001)throw new RuntimeException('Return quantity exceeds remaining purchased quantity for '.$line['product_name'].'.');
  $sku=(string)$line['sku'];$name=(string)$line['product_name'];$color=(string)$line['color'];$size=(string)$line['size'];
  $f=$mysqli->prepare("SELECT id,stock FROM products WHERE user_id=? AND company_id=? AND ((?<>'' AND sku=?) OR (name=? AND color=? AND size=?)) LIMIT 1 FOR UPDATE");$f->bind_param('iisssss',$userId,$companyId,$sku,$sku,$name,$color,$size);$f->execute();$product=$f->get_result()->fetch_assoc();if(!$product)throw new RuntimeException('Product matching '.$name.' was not found. Return not posted.');
  if((float)$product['stock']+0.0001<$qty)throw new RuntimeException('Available stock is less than return quantity for '.$name.'.');
  $rate=(float)$line['purchase_rate'];$amount=round($qty*$rate,2);$total+=$amount;$clean[]=['item_id'=>$itemId,'name'=>$name,'sku'=>$sku,'qty'=>$qty,'rate'=>$rate,'amount'=>$amount,'product_id'=>(int)$product['id']];
 }
 if(!$clean)throw new RuntimeException('Enter a return quantity for at least one item.');
 $supplierId=(int)$purchase['supplier_id'];$returnNo='PR-'.date('Ymd').'-'.str_pad((string)random_int(1,99999),5,'0',STR_PAD_LEFT);
 $q=$mysqli->prepare('INSERT INTO purchase_returns(user_id,company_id,supplier_id,purchase_id,return_no,return_date,total_amount,reason) VALUES(?,?,?,?,?,?,?,?)');$q->bind_param('iiiissds',$userId,$companyId,$supplierId,$purchaseId,$returnNo,$date,$total,$reason);$q->execute();$returnId=(int)$mysqli->insert_id;
 $ins=$mysqli->prepare('INSERT INTO purchase_return_items(return_id,purchase_item_id,user_id,company_id,product_name,sku,qty,purchase_rate,amount) VALUES(?,?,?,?,?,?,?,?,?)');
 foreach($clean as $x){$ins->bind_param('iiiissddd',$returnId,$x['item_id'],$userId,$companyId,$x['name'],$x['sku'],$x['qty'],$x['rate'],$x['amount']);$ins->execute();$up=$mysqli->prepare('UPDATE products SET stock=stock-? WHERE id=? AND user_id=? AND company_id=? AND stock>=?');$up->bind_param('diiid',$x['qty'],$x['product_id'],$userId,$companyId,$x['qty']);$up->execute();if($up->affected_rows!==1)throw new RuntimeException('Stock changed while posting return. Please retry.');}
 $mysqli->commit();echo json_encode(['ok'=>true,'return_no'=>$returnNo,'amount'=>$total]);
}catch(Throwable $e){$mysqli->rollback();http_response_code(422);echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);}
