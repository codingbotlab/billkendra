<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if(!$database_available||!$mysqli){http_response_code(503);echo json_encode(['ok'=>false,'message'=>'Database connection unavailable.']);exit;}
require_login();
$mysqli->query("CREATE TABLE IF NOT EXISTS purchase_returns(id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,user_id BIGINT UNSIGNED NOT NULL,company_id BIGINT UNSIGNED NOT NULL,supplier_id BIGINT UNSIGNED NOT NULL,purchase_id BIGINT UNSIGNED NOT NULL,return_no VARCHAR(80) NOT NULL,return_date DATE NOT NULL,total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,reason VARCHAR(255) NOT NULL DEFAULT '',created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),KEY idx_purchase_returns_scope(user_id,company_id,purchase_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$mysqli->query("CREATE TABLE IF NOT EXISTS purchase_return_items(id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,return_id BIGINT UNSIGNED NOT NULL,purchase_item_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,company_id BIGINT UNSIGNED NOT NULL,product_name VARCHAR(220) NOT NULL,sku VARCHAR(100) NOT NULL DEFAULT '',qty DECIMAL(12,3) NOT NULL,purchase_rate DECIMAL(12,2) NOT NULL,amount DECIMAL(12,2) NOT NULL,PRIMARY KEY(id),KEY idx_purchase_return_items_return(return_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$userId=(int)$_SESSION['user_id'];
$tables=[
 'supplier_payments'=>['id','user_id','company_id','supplier_id','payment_date','amount','payment_method','reference','notes','created_at'],
 'suppliers'=>['id','user_id','company_id','supplier_name','contact_person','mobile','email','gstin','address','city','state','created_at','updated_at'],
 'products'=>['id','user_id','company_id','name','sku','barcode','hsn','category','brand','color','size','unit','purchase_rate','sale_rate','mrp','gst','stock','min_stock','description','created_at','updated_at'],
 'customers'=>['id','user_id','company_id','customer_name','mobile','email','gstin','address','city','state','created_at','updated_at'],
 'purchase_returns'=>['id','user_id','company_id','supplier_id','purchase_id','return_no','return_date','total_amount','reason','created_at'],
 'purchase_return_items'=>['id','return_id','purchase_item_id','user_id','company_id','product_name','sku','qty','purchase_rate','amount'],
 'purchases'=>['id','user_id','company_id','supplier_id','supplier_name','invoice_no','purchase_date','total_amount','notes','created_at','updated_at'],
 'purchase_items'=>['id','purchase_id','user_id','company_id','product_name','sku','barcode','hsn','category','brand','color','size','unit','qty','purchase_rate','sale_rate','mrp','gst','amount'],
 'invoices'=>['id','user_id','company_id','customer_id','invoice_no','invoice_date','customer_name','customer_phone','subtotal','discount','tax_total','total','status','payment_method','paid_amount','due_amount','cash_amount','upi_amount','card_amount','notes','created_at','updated_at'],
 'invoice_items'=>['id','invoice_id','user_id','company_id','product_id','product_name','hsn','qty','rate','gst','amount','cost_rate'],
 'invoice_payments'=>['id','user_id','company_id','invoice_id','payment_date','amount','method','reference','created_at'],
 'parked_bills'=>['id','user_id','company_id','customer_id','customer_name','customer_phone','items_json','discount','created_at','updated_at'],
 'sales_returns'=>['id','user_id','company_id','invoice_id','return_no','return_date','amount','refund_method','reason','created_at'],
 'expenses'=>['id','user_id','company_id','expense_date','category','amount','payment_method','reference','notes','created_at','updated_at']
];
if($_SERVER['REQUEST_METHOD']==='GET'){
 $companyId=(int)($_GET['company_id']??0);
 $c=$mysqli->prepare('SELECT id,company_name,contact_person,mobile,email,gstin,address,city,state FROM companies WHERE id=? AND user_id=?');$c->bind_param('ii',$companyId,$userId);$c->execute();$company=$c->get_result()->fetch_assoc();
 if(!$company){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Select a valid company.']);exit;}
 $data=[];
 foreach($tables as $table=>$columns){$sql='SELECT * FROM '.$table.' WHERE user_id=? AND company_id=? ORDER BY id';$q=$mysqli->prepare($sql);$q->bind_param('ii',$userId,$companyId);$q->execute();$rows=[];$r=$q->get_result();while($row=$r->fetch_assoc())$rows[]=$row;$data[$table]=$rows;}
 echo json_encode(['ok'=>true,'csrf'=>csrf_token(),'backup'=>['format'=>'BillKendra company backup','version'=>1,'exported_at'=>date(DATE_ATOM),'company'=>$company,'data'=>$data]],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Method not allowed.']);exit;}
$p=json_decode(file_get_contents('php://input'),true);if(!is_array($p))$p=[];
$t=$_SERVER['HTTP_X_CSRF_TOKEN']??'';if(!is_string($t)||!hash_equals(csrf_token(),$t)){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Session expired. Refresh and try again.']);exit;}
$companyId=(int)($p['company_id']??0);$c=$mysqli->prepare('SELECT id FROM companies WHERE id=? AND user_id=?');$c->bind_param('ii',$companyId,$userId);$c->execute();if(!$c->get_result()->fetch_assoc()){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Select a valid company.']);exit;}
$b=$p['backup']??null;$data=is_array($b)?($b['data']??null):null;
if(!is_array($b)||($b['format']??'')!=='BillKendra company backup'||(int)($b['version']??0)!==1||!is_array($data)){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'This is not a valid BillKendra company backup.']);exit;}
if((int)($b['company']['id']??0)!==$companyId){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'This backup belongs to a different Company. Select the original Company before restoring.']);exit;}
foreach($tables as $table=>$columns){if(isset($data[$table])&&!is_array($data[$table])){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Invalid backup data for '.$table.'.']);exit;}}
$deleteOrder=['purchase_return_items','purchase_returns','supplier_payments','invoice_payments','sales_returns','invoice_items','invoices','purchase_items','purchases','parked_bills','expenses','customers','products','suppliers'];
$insertOrder=['suppliers','supplier_payments','products','customers','purchases','purchase_items','purchase_returns','purchase_return_items','invoices','invoice_items','invoice_payments','parked_bills','sales_returns','expenses'];
$integerColumns=['id','user_id','company_id','supplier_id','customer_id','purchase_id','invoice_id','product_id','return_id','purchase_item_id'];
$decimalColumns=['purchase_rate','sale_rate','mrp','gst','stock','min_stock','qty','amount','total_amount','subtotal','discount','tax_total','total','paid_amount','due_amount','cash_amount','upi_amount','card_amount','rate','cost_rate'];
function insertBackupRows(mysqli $db,string $table,array $rows,array $allowed,int $userId,int $companyId,array $intCols,array $decimalCols):void{
 foreach($rows as $row){if(!is_array($row))throw new RuntimeException('Invalid row in '.$table.'.');$clean=[];foreach($allowed as $col){if(array_key_exists($col,$row))$clean[$col]=$row[$col];}
  if(in_array('user_id',$allowed,true))$clean['user_id']=$userId;
  if(in_array('company_id',$allowed,true))$clean['company_id']=$companyId;
  if(!$clean)continue;
  $cols=array_keys($clean);$quoted=array_map(static fn($x)=>chr(96).$x.chr(96),$cols);$marks=implode(',',array_fill(0,count($cols),'?'));$sql='INSERT INTO '.$table.' ('.implode(',',$quoted).') VALUES ('.$marks.')';$stmt=$db->prepare($sql);
  $types='';$values=array_values($clean);foreach($cols as $col){if(in_array($col,$intCols,true))$types.='i';elseif(in_array($col,$decimalCols,true))$types.='d';else $types.='s';}
  $args=[$types];foreach($values as $k=>&$value)$args[]=&$value;unset($value);call_user_func_array([$stmt,'bind_param'],$args);$stmt->execute();
 }
}
$mysqli->begin_transaction();
try{
 foreach($deleteOrder as $table){$d=$mysqli->prepare('DELETE FROM '.$table.' WHERE user_id=? AND company_id=?');$d->bind_param('ii',$userId,$companyId);$d->execute();}
 foreach($insertOrder as $table){$rows=$data[$table]??[];insertBackupRows($mysqli,$table,$rows,$tables[$table],$userId,$companyId,$integerColumns,$decimalColumns);}
 $company=$b['company'];$name=trim((string)($company['company_name']??''));if($name!==''){$contact=(string)($company['contact_person']??'');$phone=(string)($company['mobile']??'');$email=(string)($company['email']??'');$gstin=(string)($company['gstin']??'');$address=(string)($company['address']??'');$city=(string)($company['city']??'');$state=(string)($company['state']??'');$u=$mysqli->prepare('UPDATE companies SET company_name=?,contact_person=?,mobile=?,email=?,gstin=?,address=?,city=?,state=? WHERE id=? AND user_id=?');$u->bind_param('ssssssssii',$name,$contact,$phone,$email,$gstin,$address,$city,$state,$companyId,$userId);$u->execute();}
 $mysqli->commit();echo json_encode(['ok'=>true,'message'=>'Company backup restored successfully.']);
}catch(Throwable $e){$mysqli->rollback();error_log('BillKendra backup restore failed: '.$e->getMessage());http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Backup restore failed. Nothing was changed. Check the backup version and try again.']);}
