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

$mysqli->query("CREATE TABLE IF NOT EXISTS purchase_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, purchase_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
 product_name VARCHAR(220) NOT NULL, sku VARCHAR(100) NOT NULL DEFAULT '', barcode VARCHAR(100) NOT NULL DEFAULT '', hsn VARCHAR(30) NOT NULL DEFAULT '',
 category VARCHAR(120) NOT NULL DEFAULT '', brand VARCHAR(120) NOT NULL DEFAULT '', color VARCHAR(80) NOT NULL DEFAULT '', size VARCHAR(80) NOT NULL DEFAULT '',
 unit VARCHAR(30) NOT NULL DEFAULT 'PCS', qty DECIMAL(12,3) NOT NULL DEFAULT 0, purchase_rate DECIMAL(12,2) NOT NULL DEFAULT 0,
 sale_rate DECIMAL(12,2) NOT NULL DEFAULT 0, mrp DECIMAL(12,2) NOT NULL DEFAULT 0, gst DECIMAL(5,2) NOT NULL DEFAULT 0,
 amount DECIMAL(12,2) NOT NULL DEFAULT 0, PRIMARY KEY(id), KEY idx_purchase_items_purchase(purchase_id), KEY idx_purchase_items_user(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
try{$mysqli->query("ALTER TABLE purchases ADD COLUMN company_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER user_id");}catch(Throwable $e){}
try{$mysqli->query("ALTER TABLE purchase_items ADD COLUMN company_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER user_id");}catch(Throwable $e){}
$mysqli->query("UPDATE purchases p JOIN suppliers s ON s.id=p.supplier_id AND s.user_id=p.user_id SET p.company_id=s.company_id WHERE p.company_id=0");
$mysqli->query("UPDATE purchase_items i JOIN purchases p ON p.id=i.purchase_id AND p.user_id=i.user_id SET i.company_id=p.company_id WHERE i.company_id=0");
$userId=(int)$_SESSION['user_id'];
if($_SERVER['REQUEST_METHOD']==='GET'){
 $companyId=(int)($_GET['company_id']??0);
 $stmt=$mysqli->prepare('SELECT id,company_id,supplier_id,supplier_name,invoice_no,purchase_date,total_amount,notes FROM purchases WHERE user_id=? AND company_id=? ORDER BY purchase_date DESC,id DESC');
 $stmt->bind_param('ii',$userId,$companyId);$stmt->execute();$rows=[];$res=$stmt->get_result();while($row=$res->fetch_assoc())$rows[]=$row;
 echo json_encode(['ok'=>true,'csrf'=>csrf_token(),'purchases'=>$rows],JSON_UNESCAPED_UNICODE);exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Method not allowed.']);exit;}
$p=json_decode(file_get_contents('php://input'),true);if(!is_array($p))$p=[];
$token=$_SERVER['HTTP_X_CSRF_TOKEN']??'';if(!is_string($token)||!hash_equals(csrf_token(),$token)){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Session expired. Refresh and try again.']);exit;}
$action=(string)($p['action']??'save');$id=(int)($p['id']??0);
if($action==='import'){
 $companyId=(int)($p['company_id']??0);$co=$mysqli->prepare('SELECT id FROM companies WHERE id=? AND user_id=?');$co->bind_param('ii',$companyId,$userId);$co->execute();if(!$co->get_result()->fetch_assoc()){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Select a valid company first.']);exit;}
 $invoices=$p['invoices']??[];if(!is_array($invoices)||!count($invoices)){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'No invoice rows supplied.']);exit;}
 $mysqli->begin_transaction();
 try{
  foreach($invoices as $inv){
   $supplierId=(int)($inv['supplier_id']??0);$date=(string)($inv['purchase_date']??'');$invoice=trim((string)($inv['invoice_no']??''));$amount=(float)($inv['total_amount']??0);$items=$inv['items']??[];
   if($supplierId<1||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!is_array($items)||!count($items))throw new RuntimeException('Supplier, valid date aur product rows zaroori hain.');
   $s=$mysqli->prepare('SELECT supplier_name FROM suppliers WHERE id=? AND user_id=? AND company_id=?');$s->bind_param('iii',$supplierId,$userId,$companyId);$s->execute();$sup=$s->get_result()->fetch_assoc();if(!$sup)throw new RuntimeException('Invalid supplier selected.');
   $name=$sup['supplier_name'];if($invoice!==''){$dupe=$mysqli->prepare('SELECT id FROM purchases WHERE user_id=? AND company_id=? AND supplier_id=? AND invoice_no=? LIMIT 1');$dupe->bind_param('iiis',$userId,$companyId,$supplierId,$invoice);$dupe->execute();if($dupe->get_result()->fetch_assoc())throw new RuntimeException('This supplier invoice number is already recorded. Duplicate import was stopped.');}$notes='Excel/CSV import';$s=$mysqli->prepare('INSERT INTO purchases(user_id,company_id,supplier_id,supplier_name,invoice_no,purchase_date,total_amount,notes) VALUES(?,?,?,?,?,?,?,?)');$s->bind_param('iiisssds',$userId,$companyId,$supplierId,$name,$invoice,$date,$amount,$notes);$s->execute();$purchaseId=(int)$mysqli->insert_id;
   $ins=$mysqli->prepare('INSERT INTO purchase_items(purchase_id,user_id,company_id,product_name,sku,barcode,hsn,category,brand,color,size,unit,qty,purchase_rate,sale_rate,mrp,gst,amount) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
   foreach($items as $it){
    $pn=trim((string)($it['name']??''));$sku=(string)($it['sku']??'');$barcode=(string)($it['barcode']??'');$hsn=(string)($it['hsn']??'');$cat=(string)($it['category']??'');$brand=(string)($it['brand']??'');$color=(string)($it['color']??'');$size=(string)($it['size']??'');$unit=(string)($it['unit']??'PCS');$qty=(float)($it['qty']??0);$rate=(float)($it['rate']??0);$sale=(float)($it['price']??0);$mrp=(float)($it['mrp']??0);$gst=(float)($it['gst']??0);$line=(float)($it['amount']??($qty*$rate));
    if($pn===''||$qty<=0)throw new RuntimeException('Product name aur positive quantity zaroori hai.');
    $ins->bind_param('iiisssssssssdddddd',$purchaseId,$userId,$companyId,$pn,$sku,$barcode,$hsn,$cat,$brand,$color,$size,$unit,$qty,$rate,$sale,$mrp,$gst,$line);$ins->execute();
    $find=$mysqli->prepare("SELECT id FROM products WHERE user_id=? AND company_id=? AND ((?<>'' AND sku=?) OR (?<>'' AND barcode=?) OR (name=? AND color=? AND size=?)) LIMIT 1");
    $find->bind_param('iisssssss',$userId,$companyId,$sku,$sku,$barcode,$barcode,$pn,$color,$size);$find->execute();$found=$find->get_result()->fetch_assoc();
    $desc=trim((string)($it['description']??''));
    if($found){$pid=(int)$found['id'];$up=$mysqli->prepare('UPDATE products SET name=?,sku=?,barcode=?,hsn=?,category=?,brand=?,color=?,size=?,unit=?,purchase_rate=?,sale_rate=?,mrp=?,gst=?,stock=stock+?,description=? WHERE id=? AND user_id=? AND company_id=?');$up->bind_param('sssssssssdddddsiii',$pn,$sku,$barcode,$hsn,$cat,$brand,$color,$size,$unit,$rate,$sale,$mrp,$gst,$qty,$desc,$pid,$userId,$companyId);$up->execute();}
    else{$up=$mysqli->prepare('INSERT INTO products(user_id,company_id,name,sku,barcode,hsn,category,brand,color,size,unit,purchase_rate,sale_rate,mrp,gst,stock,description) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');$up->bind_param('iisssssssssddddds',$userId,$companyId,$pn,$sku,$barcode,$hsn,$cat,$brand,$color,$size,$unit,$rate,$sale,$mrp,$gst,$qty,$desc);$up->execute();}
   }
  }
  $mysqli->commit();echo json_encode(['ok'=>true,'count'=>count($invoices)]);exit;
 }catch(Throwable $e){$mysqli->rollback();http_response_code(422);echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);exit;}
}
if($action==='delete'){$companyId=(int)($p['company_id']??0);$ret=$mysqli->prepare('SELECT COUNT(*) AS total FROM purchase_returns WHERE purchase_id=? AND user_id=? AND company_id=?');$ret->bind_param('iii',$id,$userId,$companyId);$ret->execute();if((int)$ret->get_result()->fetch_assoc()['total']>0){http_response_code(409);echo json_encode(['ok'=>false,'message'=>'Is purchase par return record maujood hai. History safe rakhne ke liye purchase delete nahi ho sakta.']);exit;}$mysqli->begin_transaction();try{
 $items=$mysqli->prepare('SELECT product_name,sku,barcode,color,size,qty FROM purchase_items WHERE purchase_id=? AND user_id=? AND company_id=?');$items->bind_param('iii',$id,$userId,$companyId);$items->execute();$ir=$items->get_result();
 while($it=$ir->fetch_assoc()){$pn=(string)$it['product_name'];$sku=(string)$it['sku'];$barcode=(string)$it['barcode'];$color=(string)$it['color'];$size=(string)$it['size'];$qty=(float)$it['qty'];$find=$mysqli->prepare("SELECT id,stock FROM products WHERE user_id=? AND company_id=? AND ((?<>'' AND sku=?) OR (?<>'' AND barcode=?) OR (name=? AND color=? AND size=?)) LIMIT 1");$find->bind_param('iisssssss',$userId,$companyId,$sku,$sku,$barcode,$barcode,$pn,$color,$size);$find->execute();$prod=$find->get_result()->fetch_assoc();if(!$prod)throw new RuntimeException('A product from this purchase could not be matched. Keep this purchase and review the product record first.');if((float)$prod['stock']<$qty)throw new RuntimeException('Purchase cannot be deleted because some stock has already been sold or adjusted.');$pid=(int)$prod['id'];$up=$mysqli->prepare('UPDATE products SET stock=stock-? WHERE id=? AND user_id=? AND company_id=?');$up->bind_param('diii',$qty,$pid,$userId,$companyId);$up->execute();}
 $s=$mysqli->prepare('DELETE FROM purchase_items WHERE purchase_id=? AND user_id=? AND company_id=?');$s->bind_param('iii',$id,$userId,$companyId);$s->execute();$s=$mysqli->prepare('DELETE FROM purchases WHERE id=? AND user_id=? AND company_id=?');$s->bind_param('iii',$id,$userId,$companyId);$s->execute();$mysqli->commit();echo json_encode(['ok'=>true]);}catch(Throwable $e){$mysqli->rollback();http_response_code(500);echo json_encode(['ok'=>false,'message'=>'Purchase delete failed.']);}exit;}
$companyId=(int)($p['company_id']??0);$co=$mysqli->prepare('SELECT id FROM companies WHERE id=? AND user_id=?');$co->bind_param('ii',$companyId,$userId);$co->execute();if(!$co->get_result()->fetch_assoc()){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Select a valid company first.']);exit;}
$supplierId=(int)($p['supplier_id']??0);$invoice=trim((string)($p['invoice_no']??''));$date=(string)($p['purchase_date']??'');$amount=(float)($p['total_amount']??0);$notes=trim((string)($p['notes']??''));
if($supplierId<1||$date===''||$amount<0){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Supplier, date and valid amount are required.']);exit;}
$s=$mysqli->prepare('SELECT supplier_name FROM suppliers WHERE id=? AND user_id=? AND company_id=?');$s->bind_param('iii',$supplierId,$userId,$companyId);$s->execute();$supplier=$s->get_result()->fetch_assoc();if(!$supplier){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Select a valid supplier.']);exit;}
$name=$supplier['supplier_name'];
$items=$p['items']??[];
if(!is_array($items)){$items=[];}
if($id>0 && count($items)){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Existing purchase item editing is not supported yet. Add a new purchase for stock changes.']);exit;}
if($invoice!==''){$dupe=$mysqli->prepare('SELECT id FROM purchases WHERE user_id=? AND company_id=? AND supplier_id=? AND invoice_no=? AND id<>? LIMIT 1');$dupe->bind_param('iiisi',$userId,$companyId,$supplierId,$invoice,$id);$dupe->execute();if($dupe->get_result()->fetch_assoc()){http_response_code(409);echo json_encode(['ok'=>false,'message'=>'This supplier invoice number is already recorded.']);exit;}}
$mysqli->begin_transaction();
try{
 if($id>0){$s=$mysqli->prepare('UPDATE purchases SET company_id=?,supplier_id=?,supplier_name=?,invoice_no=?,purchase_date=?,total_amount=?,notes=? WHERE id=? AND user_id=?');$s->bind_param('iisssdsii',$companyId,$supplierId,$name,$invoice,$date,$amount,$notes,$id,$userId);$s->execute();$purchaseId=$id;}
 else{$s=$mysqli->prepare('INSERT INTO purchases(user_id,company_id,supplier_id,supplier_name,invoice_no,purchase_date,total_amount,notes) VALUES(?,?,?,?,?,?,?,?)');$s->bind_param('iiisssds',$userId,$companyId,$supplierId,$name,$invoice,$date,$amount,$notes);$s->execute();$purchaseId=(int)$mysqli->insert_id;}
 if(count($items)){
  $sum=0.0;
  $ins=$mysqli->prepare('INSERT INTO purchase_items(purchase_id,user_id,company_id,product_name,sku,barcode,hsn,category,brand,color,size,unit,qty,purchase_rate,sale_rate,mrp,gst,amount) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
  foreach($items as $it){
   $pid=(int)($it['product_id']??0);$qty=(float)($it['qty']??0);$rate=(float)($it['rate']??0);
   if($pid<1||$qty<=0||$rate<0)throw new RuntimeException('Har item ke liye product, positive quantity aur valid purchase rate zaroori hai.');
   $find=$mysqli->prepare('SELECT id,name,sku,barcode,hsn,category,brand,color,size,unit,sale_rate,mrp,gst FROM products WHERE id=? AND user_id=? AND company_id=? LIMIT 1');$find->bind_param('iii',$pid,$userId,$companyId);$find->execute();$prod=$find->get_result()->fetch_assoc();if(!$prod)throw new RuntimeException('Selected product is not available in this company.');
   $pn=$prod['name'];$sku=$prod['sku'];$barcode=$prod['barcode'];$hsn=$prod['hsn'];$cat=$prod['category'];$brand=$prod['brand'];$color=$prod['color'];$size=$prod['size'];$unit=$prod['unit'];$sale=(float)$prod['sale_rate'];$mrp=(float)$prod['mrp'];$gst=(float)$prod['gst'];$line=round($qty*$rate,2);$sum+=$line;
   $ins->bind_param('iiisssssssssdddddd',$purchaseId,$userId,$companyId,$pn,$sku,$barcode,$hsn,$cat,$brand,$color,$size,$unit,$qty,$rate,$sale,$mrp,$gst,$line);$ins->execute();
   $up=$mysqli->prepare('UPDATE products SET stock=stock+?,purchase_rate=? WHERE id=? AND user_id=? AND company_id=?');$up->bind_param('ddiii',$qty,$rate,$pid,$userId,$companyId);$up->execute();
  }
  if(abs($sum-$amount)>0.02)throw new RuntimeException('Purchase total item amount se match nahi karta. Total: '.number_format($sum,2));
 }
 $mysqli->commit();echo json_encode(['ok'=>true,'id'=>$purchaseId]);
}catch(Throwable $e){$mysqli->rollback();http_response_code(422);echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);}

