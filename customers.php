<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();

function bk_rc_stmt(mysqli $db,string $sql,string $types,array $values): bool {
 $stmt=$db->prepare($sql);if(!$stmt)return false;$args=[];$args[]=&$types;
 foreach($values as $k=>&$v)$args[]=&$v;
 $ok=call_user_func_array([$stmt,'bind_param'],$args)&&$stmt->execute();$stmt->close();return $ok;
}
function bk_rc_date($value): ?string {
 $value=trim((string)$value);if($value===''||$value==='0000-00-00')return null;
 $date=DateTime::createFromFormat('!Y-m-d',$value);return $date&&$date->format('Y-m-d')===$value?$value:null;
}

$db->query("CREATE TABLE IF NOT EXISTS bk_customers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 customer_name VARCHAR(180) NOT NULL,phone VARCHAR(25) DEFAULT NULL,email VARCHAR(190) DEFAULT NULL,gstin VARCHAR(15) DEFAULT NULL,
 state VARCHAR(100) DEFAULT NULL,address VARCHAR(255) DEFAULT NULL,opening_balance DECIMAL(14,2) NOT NULL DEFAULT 0,
 short_name VARCHAR(80) DEFAULT NULL,send_sms TINYINT(1) NOT NULL DEFAULT 1,group_under VARCHAR(100) NOT NULL DEFAULT 'Sundry Debtors',
 customer_group VARCHAR(100) DEFAULT NULL,date_of_birth DATE DEFAULT NULL,gender VARCHAR(20) DEFAULT NULL,is_married TINYINT(1) NOT NULL DEFAULT 0,
 wedding_anniversary DATE DEFAULT NULL,transaction_price VARCHAR(80) DEFAULT NULL,balance_type VARCHAR(2) NOT NULL DEFAULT 'Dr',as_on_date DATE DEFAULT NULL,
 mailing_name VARCHAR(180) DEFAULT NULL,mailing_phone VARCHAR(25) DEFAULT NULL,mailing_address1 VARCHAR(255) DEFAULT NULL,
 mailing_address2 VARCHAR(255) DEFAULT NULL,mailing_address3 VARCHAR(255) DEFAULT NULL,mailing_area VARCHAR(120) DEFAULT NULL,
 mailing_pin VARCHAR(15) DEFAULT NULL,mailing_country VARCHAR(80) DEFAULT 'India',mailing_state VARCHAR(100) DEFAULT NULL,
 mailing_city VARCHAR(100) DEFAULT NULL,mailing_landmark VARCHAR(180) DEFAULT NULL,pan VARCHAR(10) DEFAULT NULL,
 dealer_type VARCHAR(50) DEFAULT NULL,tax_state VARCHAR(100) DEFAULT NULL,place_of_supply VARCHAR(100) DEFAULT NULL,
 effective_date DATE DEFAULT NULL,tin_no VARCHAR(30) DEFAULT NULL,tcs_applicable TINYINT(1) NOT NULL DEFAULT 0,
 image_path VARCHAR(255) DEFAULT NULL,shipping_addresses LONGTEXT DEFAULT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_customer_scope(user_id,business_id,branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$customerExtraColumns=[
 'short_name'=>"VARCHAR(80) DEFAULT NULL",'send_sms'=>"TINYINT(1) NOT NULL DEFAULT 1",'group_under'=>"VARCHAR(100) NOT NULL DEFAULT 'Sundry Debtors'",
 'customer_group'=>"VARCHAR(100) DEFAULT NULL",'date_of_birth'=>"DATE DEFAULT NULL",'gender'=>"VARCHAR(20) DEFAULT NULL",
 'is_married'=>"TINYINT(1) NOT NULL DEFAULT 0",'wedding_anniversary'=>"DATE DEFAULT NULL",'transaction_price'=>"VARCHAR(80) DEFAULT NULL",
 'balance_type'=>"VARCHAR(2) NOT NULL DEFAULT 'Dr'",'as_on_date'=>"DATE DEFAULT NULL",'mailing_name'=>"VARCHAR(180) DEFAULT NULL",
 'mailing_phone'=>"VARCHAR(25) DEFAULT NULL",'mailing_address1'=>"VARCHAR(255) DEFAULT NULL",'mailing_address2'=>"VARCHAR(255) DEFAULT NULL",
 'mailing_address3'=>"VARCHAR(255) DEFAULT NULL",'mailing_area'=>"VARCHAR(120) DEFAULT NULL",'mailing_pin'=>"VARCHAR(15) DEFAULT NULL",
 'mailing_country'=>"VARCHAR(80) DEFAULT 'India'",'mailing_state'=>"VARCHAR(100) DEFAULT NULL",'mailing_city'=>"VARCHAR(100) DEFAULT NULL",
 'mailing_landmark'=>"VARCHAR(180) DEFAULT NULL",'pan'=>"VARCHAR(10) DEFAULT NULL",'dealer_type'=>"VARCHAR(50) DEFAULT NULL",
 'tax_state'=>"VARCHAR(100) DEFAULT NULL",'place_of_supply'=>"VARCHAR(100) DEFAULT NULL",'effective_date'=>"DATE DEFAULT NULL",
 'tin_no'=>"VARCHAR(30) DEFAULT NULL",'tcs_applicable'=>"TINYINT(1) NOT NULL DEFAULT 0",'image_path'=>"VARCHAR(255) DEFAULT NULL",
 'shipping_addresses'=>"LONGTEXT DEFAULT NULL"
];
foreach($customerExtraColumns as $column=>$definition){
 $check=$db->query("SHOW COLUMNS FROM bk_customers LIKE '".$db->real_escape_string($column)."'");
 if($check&&$check->num_rows===0)$db->query("ALTER TABLE bk_customers ADD COLUMN ".$column." ".$definition);
 if($check instanceof mysqli_result)$check->free();
}
$db->query("CREATE TABLE IF NOT EXISTS bk_customer_settings (
 user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 items_link_applicable TINYINT(1) NOT NULL DEFAULT 0,capture_image TINYINT(1) NOT NULL DEFAULT 0,
 alias_prefix VARCHAR(60) NOT NULL DEFAULT '',last_number INT NOT NULL DEFAULT 0,
 updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,business_id,branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');
$q->bind_param('i',$uid);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$businesses[]=$x;$q->close();
if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);
$owned=array_column($businesses,'business_name','id');if(!isset($owned[$businessId]))$businessId=(int)$businesses[0]['id'];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name');
$q->bind_param('ii',$uid,$businessId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$branches[]=$x;$q->close();
$branchId=(int)($_REQUEST['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));
$valid=array_column($branches,'branch_name','id');if(!isset($valid[$branchId]))$branchId=(int)($branches[0]['id']??0);
$_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;

$settings=['items_link_applicable'=>0,'capture_image'=>0,'alias_prefix'=>'','last_number'=>0];
$q=$db->prepare('SELECT * FROM bk_customer_settings WHERE user_id=? AND business_id=? AND branch_id=?');
if($q){$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$found=$q->get_result()->fetch_assoc();$q->close();if($found)$settings=array_merge($settings,$found);}
$notice=isset($_GET['saved'])?'Customer saved successfully.':(isset($_GET['saved_settings'])?'Customer settings saved.':'');
$error='';$editId=(int)($_GET['edit']??0);$editing=null;
if($editId>0){
 $q=$db->prepare('SELECT * FROM bk_customers WHERE id=? AND user_id=? AND business_id=? AND branch_id=? LIMIT 1');
 $q->bind_param('iiii',$editId,$uid,$businessId,$branchId);$q->execute();$editing=$q->get_result()->fetch_assoc();$q->close();
 if(!$editing){$editId=0;$error='Customer record not found in this business/branch.';}
}
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['save_customer_settings'])){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired.');}
 $itemsLink=isset($_POST['items_link_applicable'])?1:0;$captureImage=isset($_POST['capture_image'])?1:0;
 $aliasPrefix=trim((string)($_POST['alias_prefix']??''));$lastNumber=max(0,(int)($_POST['last_number']??0));
 $ok=bk_rc_stmt($db,'INSERT INTO bk_customer_settings(user_id,business_id,branch_id,items_link_applicable,capture_image,alias_prefix,last_number)
 VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE items_link_applicable=VALUES(items_link_applicable),capture_image=VALUES(capture_image),
 alias_prefix=VALUES(alias_prefix),last_number=VALUES(last_number)','iiiiisi',[$uid,$businessId,$branchId,$itemsLink,$captureImage,$aliasPrefix,$lastNumber]);
 if(!$ok)$error='Customer settings could not be saved: '.$db->error;
 else bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&saved_settings=1');
}

$db->query("CREATE TABLE IF NOT EXISTS bk_sales (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 invoice_no VARCHAR(100) NOT NULL,invoice_date DATE NOT NULL,customer_name VARCHAR(180) DEFAULT NULL,customer_phone VARCHAR(30) DEFAULT NULL,
 subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,discount_total DECIMAL(14,2) NOT NULL DEFAULT 0,
 grand_total DECIMAL(14,2) NOT NULL DEFAULT 0,notes TEXT DEFAULT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_sales_scope(user_id,business_id,branch_id,invoice_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['delete_id'])){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired.');}
 $id=(int)$_POST['delete_id'];$q=$db->prepare('SELECT customer_name,phone FROM bk_customers WHERE id=? AND user_id=? AND business_id=? AND branch_id=? LIMIT 1');
 if(!$q)bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&select=1&delete_error=1');
 $q->bind_param('iiii',$id,$uid,$businessId,$branchId);$q->execute();$customer=$q->get_result()->fetch_assoc();$q->close();
 if(!$customer)bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&select=1&delete_error=1');
 $customerName=(string)$customer['customer_name'];$customerPhone=(string)($customer['phone']??'');
 $q=$db->prepare("SELECT COUNT(*) n FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND LOWER(TRIM(customer_name))=LOWER(TRIM(?)) AND COALESCE(TRIM(customer_phone),'')=COALESCE(TRIM(?),'')");
 $q->bind_param('iiiss',$uid,$businessId,$branchId,$customerName,$customerPhone);$q->execute();$used=(int)($q->get_result()->fetch_assoc()['n']??0);$q->close();
 if($used>0)bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&select=1&delete_error=1');
 $q=$db->prepare('DELETE FROM bk_customers WHERE id=? AND user_id=? AND business_id=? AND branch_id=?');
 $q->bind_param('iiii',$id,$uid,$businessId,$branchId);$q->execute();$deleted=$q->affected_rows;$q->close();
 if($deleted!==1)bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&select=1&delete_error=1');
 bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&select=1&deleted=1');
}

if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['save_customer'])){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired.');}
 $id=(int)($_POST['id']??0);$name=trim((string)($_POST['customer_name']??''));$phone=trim((string)($_POST['phone']??''));
 $shortName=trim((string)($_POST['short_name']??''));$email=trim((string)($_POST['email']??''));$customerGroup=trim((string)($_POST['customer_group']??''));
 $sendSms=isset($_POST['send_sms'])?1:0;$dateOfBirth=bk_rc_date($_POST['date_of_birth']??'');$gender=trim((string)($_POST['gender']??''));
 $isMarried=isset($_POST['is_married'])?1:0;$weddingAnniversary=$isMarried?bk_rc_date($_POST['wedding_anniversary']??''):null;
 $transactionPrice=trim((string)($_POST['transaction_price']??''));$openingBalance=max(0,(float)($_POST['opening_balance']??0));
 $balanceType=((string)($_POST['balance_type']??'Dr'))==='Cr'?'Cr':'Dr';$asOnDate=bk_rc_date($_POST['as_on_date']??'');
 $mailingName=trim((string)($_POST['mailing_name']??''));$mailingPhone=trim((string)($_POST['mailing_phone']??''));
 $mailingAddress1=trim((string)($_POST['mailing_address1']??''));$mailingAddress2=trim((string)($_POST['mailing_address2']??''));
 $mailingAddress3=trim((string)($_POST['mailing_address3']??''));$mailingArea=trim((string)($_POST['mailing_area']??''));
 $mailingPin=trim((string)($_POST['mailing_pin']??''));$mailingCountry=trim((string)($_POST['mailing_country']??'India'));
 $mailingState=trim((string)($_POST['mailing_state']??''));$mailingCity=trim((string)($_POST['mailing_city']??''));
 $mailingLandmark=trim((string)($_POST['mailing_landmark']??''));$pan=strtoupper(trim((string)($_POST['pan']??'')));
 $dealerType=trim((string)($_POST['dealer_type']??''));$taxState=trim((string)($_POST['tax_state']??''));
 $placeOfSupply=trim((string)($_POST['place_of_supply']??''));$gstin=strtoupper(trim((string)($_POST['gstin']??'')));
 $effectiveDate=bk_rc_date($_POST['effective_date']??'');$tinNo=trim((string)($_POST['tin_no']??''));$tcsApplicable=isset($_POST['tcs_applicable'])?1:0;
 $shipping=['name'=>trim((string)($_POST['shipping_name']??'')),'phone'=>trim((string)($_POST['shipping_phone']??'')),
 'address1'=>trim((string)($_POST['shipping_address1']??'')),'address2'=>trim((string)($_POST['shipping_address2']??'')),
 'address3'=>trim((string)($_POST['shipping_address3']??'')),'area'=>trim((string)($_POST['shipping_area']??'')),
 'pin'=>trim((string)($_POST['shipping_pin']??'')),'country'=>trim((string)($_POST['shipping_country']??'India')),
 'state'=>trim((string)($_POST['shipping_state']??'')),'city'=>trim((string)($_POST['shipping_city']??'')),
 'landmark'=>trim((string)($_POST['shipping_landmark']??''))];
 $shippingHasData=count(array_filter($shipping,static fn($v)=>$v!==''&&$v!=='India'))>0;
 $shippingJson=$shippingHasData?json_encode([$shipping],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):'[]';
 $address=implode(', ',array_values(array_filter([$mailingAddress1,$mailingAddress2,$mailingAddress3,$mailingArea,$mailingCity,$mailingState,$mailingPin],static fn($v)=>$v!=='')));
 $imagePath=(string)($editing['image_path']??'');
 if(isset($_FILES['customer_image'])&&(int)($_FILES['customer_image']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
  if((int)($settings['capture_image']??0)!==1)$error='Enable Capture Image for Customer in Settings first.';
  elseif((int)$_FILES['customer_image']['error']!==UPLOAD_ERR_OK)$error='Customer image upload failed.';
  elseif((int)$_FILES['customer_image']['size']>2*1024*1024)$error='Customer image must be 2 MB or smaller.';
  else{
   $tmp=(string)$_FILES['customer_image']['tmp_name'];$info=@getimagesize($tmp);$mime=(string)($info['mime']??'');
   $ext=match($mime){'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp',default=>''};
   if($ext==='')$error='Use a JPG, PNG or WebP customer image.';
   else{$dir=__DIR__.'/uploads/customers/'.$uid;if(!is_dir($dir)&&!@mkdir($dir,0755,true)&&!is_dir($dir))$error='Customer image folder could not be created.';
    else{$file=bin2hex(random_bytes(12)).'.'.$ext;if(!move_uploaded_file($tmp,$dir.'/'.$file))$error='Customer image could not be saved.';else$imagePath='/uploads/customers/'.$uid.'/'.$file;}
   }
  }
 }
 if($error===''){
  if($name==='')$error='Customer Name is required.';
  elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))$error='Enter a valid Email Id.';
  elseif($gstin!==''&&!preg_match('/^[0-9A-Z]{15}$/',$gstin))$error='GSTIN must contain 15 letters/numbers.';
  elseif($pan!==''&&!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/',$pan))$error='Enter a valid PAN number.';
 }
 if($error===''){
  $autoNumber=0;if($shortName===''&&trim((string)$settings['alias_prefix'])!==''){$autoNumber=(int)$settings['last_number']+1;$shortName=(string)$settings['alias_prefix'].$autoNumber;}
  $data=[
   'customer_name'=>$name,'phone'=>$phone,'short_name'=>$shortName,'send_sms'=>(string)$sendSms,'email'=>$email,
   'group_under'=>'Sundry Debtors','customer_group'=>$customerGroup,'date_of_birth'=>$dateOfBirth,'gender'=>$gender,
   'is_married'=>(string)$isMarried,'wedding_anniversary'=>$weddingAnniversary,'transaction_price'=>$transactionPrice,
   'opening_balance'=>(string)$openingBalance,'balance_type'=>$balanceType,'as_on_date'=>$asOnDate,
   'mailing_name'=>$mailingName,'mailing_phone'=>$mailingPhone,'mailing_address1'=>$mailingAddress1,
   'mailing_address2'=>$mailingAddress2,'mailing_address3'=>$mailingAddress3,'mailing_area'=>$mailingArea,
   'mailing_pin'=>$mailingPin,'mailing_country'=>$mailingCountry,'mailing_state'=>$mailingState,'mailing_city'=>$mailingCity,
   'mailing_landmark'=>$mailingLandmark,'pan'=>$pan,'dealer_type'=>$dealerType,'tax_state'=>$taxState,
   'place_of_supply'=>$placeOfSupply,'gstin'=>$gstin,'effective_date'=>$effectiveDate,'tin_no'=>$tinNo,
   'tcs_applicable'=>(string)$tcsApplicable,'state'=>($taxState!==''?$taxState:$mailingState),'address'=>$address,
   'image_path'=>$imagePath,'shipping_addresses'=>$shippingJson
  ];
  if($id>0){
   $ownedStmt=$db->prepare('SELECT id FROM bk_customers WHERE id=? AND user_id=? AND business_id=? AND branch_id=? LIMIT 1');
   $ownedStmt->bind_param('iiii',$id,$uid,$businessId,$branchId);$ownedStmt->execute();$ownedRow=$ownedStmt->get_result()->fetch_assoc();$ownedStmt->close();
   if(!$ownedRow)$error='Customer record is not available in this business/branch.';
   else{$sets=[];foreach(array_keys($data) as $column)$sets[]=$column.'=?';$sql='UPDATE bk_customers SET '.implode(',',$sets).' WHERE id=? AND user_id=? AND business_id=? AND branch_id=?';
    $values=array_values($data);array_push($values,$id,$uid,$businessId,$branchId);
    if(!bk_rc_stmt($db,$sql,str_repeat('s',count($data)).'iiii',$values))$error='Customer update failed: '.$db->error;
   }
  }else{
   $dup=$db->prepare("SELECT id FROM bk_customers WHERE user_id=? AND business_id=? AND branch_id=? AND LOWER(TRIM(customer_name))=LOWER(TRIM(?)) AND COALESCE(phone,'')=COALESCE(?,'') LIMIT 1");
   $dup->bind_param('iiiss',$uid,$businessId,$branchId,$name,$phone);$dup->execute();$exists=$dup->get_result()->fetch_assoc();$dup->close();
   if($exists)$error='This customer already exists. Use Edit (F2) to update the existing record.';
   else{$columns=array_keys($data);$sql='INSERT INTO bk_customers(user_id,business_id,branch_id,'.implode(',',$columns).') VALUES(?,?,?,'.implode(',',array_fill(0,count($columns),'?')).')';
    $values=[$uid,$businessId,$branchId];foreach(array_values($data) as $v)$values[]=$v;
    if(!bk_rc_stmt($db,$sql,'iii'.str_repeat('s',count($data)),$values))$error='Customer could not be saved: '.$db->error;
   }
  }
  if($error===''&&$autoNumber>0)bk_rc_stmt($db,'UPDATE bk_customer_settings SET last_number=? WHERE user_id=? AND business_id=? AND branch_id=?','iiii',[$autoNumber,$uid,$businessId,$branchId]);
  if($error===''){if((string)($_POST['close_after_save']??'0')==='1')bk_redirect('/dashboard.php');bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&saved=1');}
 }
}

/* Bring POS-entered names into the same Retail Customer selection grid. */
$sync=$db->prepare("INSERT INTO bk_customers(user_id,business_id,branch_id,customer_name,phone,email,gstin,state,address,opening_balance)
 SELECT s.user_id,s.business_id,s.branch_id,s.customer_name,s.phone,'','','','',0
 FROM (SELECT DISTINCT user_id,business_id,branch_id,TRIM(customer_name) customer_name,NULLIF(TRIM(customer_phone),'') phone
       FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND TRIM(COALESCE(customer_name,''))<>'') s
 WHERE NOT EXISTS (SELECT 1 FROM bk_customers c WHERE c.user_id=s.user_id AND c.business_id=s.business_id
 AND c.branch_id=s.branch_id AND LOWER(TRIM(c.customer_name))=LOWER(s.customer_name)
 AND COALESCE(NULLIF(TRIM(c.phone),''),'')=COALESCE(s.phone,''))");
if($sync instanceof mysqli_stmt){$sync->bind_param('iii',$uid,$businessId,$branchId);$sync->execute();$sync->close();}
$rows=[];$q=$db->prepare('SELECT id,customer_name,phone,short_name FROM bk_customers WHERE user_id=? AND business_id=? AND branch_id=? ORDER BY customer_name,phone');
$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$rows[]=$x;$q->close();
$customerGroups=[];$q=$db->prepare("SELECT DISTINCT customer_group FROM bk_customers WHERE user_id=? AND business_id=? AND branch_id=? AND COALESCE(TRIM(customer_group),'')<>'' ORDER BY customer_group");
$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$customerGroups[]=(string)$x['customer_group'];$q->close();

$formData=$editing??[];
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['save_customer']))$formData=array_merge($formData,$_POST);
$activeTab=(string)($formData['active_tab']??'personal');
$shippingData=[];
if(!empty($formData['shipping_addresses'])){$decoded=json_decode((string)$formData['shipping_addresses'],true);if(is_array($decoded)&&isset($decoded[0])&&is_array($decoded[0]))$shippingData=$decoded[0];}
$hasShipping=isset($_GET['add_address'])||count(array_filter($shippingData,static fn($v)=>$v!==''&&$v!=='India'))>0;
$now=new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata'));
$fiscalStart=$now->format('n')>=4?$now->format('Y').'-04-01':((string)((int)$now->format('Y')-1)).'-04-01';
$defaults=['customer_name'=>'','phone'=>'','short_name'=>'','email'=>'','send_sms'=>'1','group_under'=>'Sundry Debtors','customer_group'=>'',
 'date_of_birth'=>'','gender'=>'','is_married'=>'0','wedding_anniversary'=>'','transaction_price'=>'','opening_balance'=>'0.00',
 'balance_type'=>'Dr','as_on_date'=>$fiscalStart,'mailing_name'=>'','mailing_phone'=>'','mailing_address1'=>'','mailing_address2'=>'',
 'mailing_address3'=>'','mailing_area'=>'','mailing_pin'=>'','mailing_country'=>'India','mailing_state'=>'','mailing_city'=>'',
 'mailing_landmark'=>'','pan'=>'','dealer_type'=>'','tax_state'=>'','place_of_supply'=>'','gstin'=>'','effective_date'=>$now->format('Y-m-d'),
 'tin_no'=>'','tcs_applicable'=>'0','image_path'=>''];
$formData=array_merge($defaults,$formData);
$get=static function(string $key,string $fallback='')use($formData):string{return (string)($formData[$key]??$fallback);};
$checked=static function(string $key)use($formData):string{return !empty($formData[$key])?'checked':'';};
$states=['Andaman and Nicobar Islands','Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chandigarh','Chhattisgarh',
 'Dadra and Nagar Haveli and Daman and Diu','Delhi','Goa','Gujarat','Haryana','Himachal Pradesh','Jammu and Kashmir',
 'Jharkhand','Karnataka','Kerala','Ladakh','Lakshadweep','Madhya Pradesh','Maharashtra','Manipur','Meghalaya',
 'Mizoram','Nagaland','Odisha','Puducherry','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura',
 'Uttar Pradesh','Uttarakhand','West Bengal'];
?><!doctype html><html lang="en"><head>
<?php require_once __DIR__.'/includes/theme-runtime.php'; ?>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Retail Customer | BillKendra</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root{--qb-font:Tahoma,"Segoe UI",Arial,sans-serif}*{box-sizing:border-box}html,body{margin:0;min-height:100%;font:13px var(--qb-font);color:#111}body{background:#898989!important}
#bkRetailWindow{position:fixed;z-index:9500;top:96px;left:2px;width:688px;max-width:calc(100vw - 4px);background:#c7ddf7;border:1px solid #618db5;box-shadow:2px 3px 8px #0003;display:flex;flex-direction:column;font:13px var(--qb-font)}
#bkRetailWindow .qb-titlebar{height:40px;flex:0 0 40px;display:flex;align-items:center;justify-content:space-between;padding:0 6px;background:linear-gradient(#87c4f0,#4c9edb 45%,#176eb6);border-bottom:1px solid #3c80b4;color:#fff;font-size:17px;font-weight:700;cursor:move;user-select:none}
#bkRetailWindow .qb-close{width:23px;height:23px;padding:0;border:0;background:transparent;color:#fff;font-size:17px;cursor:pointer}
#bkRetailWindow .qb-content{display:grid;grid-template-columns:570px 108px;align-items:stretch;min-height:0}
#bkRetailWindow .qb-left{min-width:0;padding:7px 4px 0;display:flex;flex-direction:column}
#bkRetailWindow .qb-basic{height:177px;flex:0 0 177px;padding:7px 8px 6px;border:1px solid #91aed0;background:#c9def8;display:flex;flex-direction:column;gap:4px}
#bkRetailWindow .qb-row{display:grid;grid-template-columns:110px 295px;align-items:center;min-height:23px}
#bkRetailWindow .qb-row label,#bkRetailWindow .qb-field label{font-size:12px;font-weight:400;color:#102235;white-space:nowrap}
#bkRetailWindow input,#bkRetailWindow select,#bkCustomerSettings input,#bkCustomerSelection input{height:23px;min-height:23px;padding:2px 5px;border:1px solid #9eb7d5;border-radius:0;background:#fff;color:#111;font:12px var(--qb-font)}
#bkRetailWindow input:focus,#bkRetailWindow select:focus{outline:1px solid #5e9ccf}
#bkRetailWindow .qb-name input,#bkRetailWindow .qb-short input,#bkRetailWindow .qb-email input,#bkRetailWindow .qb-group select{width:295px}
#bkRetailWindow .qb-phone input{width:160px}
#bkRetailWindow .qb-phone .sms{display:inline-flex;align-items:center;gap:4px;margin-left:7px;font-size:12px}
#bkRetailWindow .qb-phone .sms input,#bkRetailWindow .qb-checkbox input{width:13px;height:13px;min-height:13px;margin:0;accent-color:#1976c9}
#bkRetailWindow .qb-group select[disabled]{background:#eef2f6;color:#777}
#bkRetailWindow .qb-extra-toggle{height:27px;flex:0 0 27px;margin:3px 0 2px;padding:0 5px;border:0;background:transparent;text-align:left;color:#172d43;font:12px var(--qb-font);cursor:pointer}
#bkRetailWindow .qb-extra-toggle i{display:inline-flex;align-items:center;justify-content:center;width:17px;height:17px;margin-right:4px;border:1px solid #9bb6d5;border-radius:50%;background:#e5f1ff;color:#123f69}
#bkRetailWindow .qb-extra{margin:0 0 5px;padding:4px 5px 5px;border:1px solid #8eaed3;background:#c8def8}
#bkRetailWindow .qb-tabs{height:29px;display:flex;align-items:stretch;gap:2px;border-bottom:1px solid #91afd0}
#bkRetailWindow .qb-tab{min-width:88px;padding:0 9px;border:1px solid transparent;border-bottom:0;background:transparent;color:#152a40;font:12px var(--qb-font);cursor:pointer}
#bkRetailWindow .qb-tab.active{background:#edf5ff;border-color:#94afd0;color:#111}
#bkRetailWindow .qb-page{height:245px;min-height:245px;padding:9px 10px;border:1px solid #a0b9d7;border-top:0;background:#cfe2fb;overflow:auto}
#bkRetailWindow .qb-page[hidden]{display:none}
#bkRetailWindow .qb-personal{display:grid;grid-template-columns:300px 1fr;gap:14px;height:100%}
#bkRetailWindow .qb-fields{display:flex;flex-direction:column;gap:5px}
#bkRetailWindow .qb-field{display:grid;grid-template-columns:122px minmax(0,1fr);align-items:center;min-height:23px}
#bkRetailWindow .qb-field input,#bkRetailWindow .qb-field select{width:100%}
#bkRetailWindow .qb-field .qb-inline{display:flex;align-items:center;gap:5px}
#bkRetailWindow .qb-field .qb-inline input[type=number]{width:100px;text-align:right}
#bkRetailWindow .qb-field .qb-inline select{width:48px}
#bkRetailWindow .qb-field .qb-inline .qb-as-on{font-size:11px;white-space:nowrap;color:#23384d}
#bkRetailWindow .qb-imagebox{height:207px;border:1px solid #9db7d4;background:#c3daf6;display:flex;flex-direction:column;align-items:stretch;justify-content:space-between;padding:4px}
#bkRetailWindow .qb-imagebox img{display:block;width:100%;height:165px;object-fit:contain;background:#c3daf6}
#bkRetailWindow .qb-image-empty{height:165px}
#bkRetailWindow .qb-imagebox input[type=file]{display:none}
#bkRetailWindow .qb-imagebox .qb-image-btn{height:27px;min-height:27px;width:100%;border:1px solid #9eb7d5;background:linear-gradient(#f5f9ff,#d3e3f6);color:#244d72;font:11px var(--qb-font);cursor:pointer}
#bkRetailWindow .qb-imagebox .qb-image-btn:disabled{background:#e5e8ec;color:#888;cursor:default}
#bkRetailWindow .qb-mail-grid{display:grid;grid-template-columns:60px minmax(0,1fr) 38px 140px;align-items:center;gap:4px 5px}
#bkRetailWindow .qb-mail-grid .wide,#bkRetailWindow .qb-mail-grid .spanall{grid-column:2/5}
#bkRetailWindow .qb-mail-grid input,#bkRetailWindow .qb-mail-grid select{width:100%}
#bkRetailWindow .qb-tax-grid{display:grid;grid-template-columns:70px 152px 105px 150px;align-items:center;gap:8px 5px}
#bkRetailWindow .qb-tax-grid input,#bkRetailWindow .qb-tax-grid select{width:100%}
#bkRetailWindow .qb-bottom{height:73px;flex:0 0 73px;display:flex;align-items:center;justify-content:center;gap:5px;margin:5px 0 0;padding:4px;background:#c5dcf8;border:1px solid #9bb9db}
#bkRetailWindow .qb-command{width:90px;height:62px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;padding:2px;border:1px solid #8da9c9;background:linear-gradient(#eff6ff,#c8dcf4);color:#102e4a;font:11px var(--qb-font);cursor:pointer;text-decoration:none}
#bkRetailWindow .qb-command:hover,#bkRetailWindow .qb-tool:hover{background:linear-gradient(#fff,#dbeafa)}
#bkRetailWindow .qb-command i{font-size:27px;line-height:28px;color:#1a5e9b}
#bkRetailWindow .qb-command .hotkey{align-self:flex-start;height:10px;margin-left:2px;font-size:9px;color:#b00000}
#bkRetailWindow .qb-status{height:24px;flex:0 0 24px;padding:4px 7px;background:linear-gradient(#79b8e8,#287dbd);border-top:1px solid #4e8fbe;color:#fff;font-size:11px}
#bkRetailWindow .qb-tools{padding:7px 5px;display:flex;flex-direction:column;align-items:center;gap:5px;background:#c4dcfa;border-left:1px solid #8eacd0}
#bkRetailWindow .qb-tool{width:90px;height:62px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;padding:2px;border:1px solid #8da9c9;background:linear-gradient(#edf5ff,#c7dbf4);color:#163d62;text-decoration:none;font:11px var(--qb-font);cursor:pointer}
#bkRetailWindow .qb-tool i{font-size:27px;line-height:29px;color:#2872ac}
#bkRetailWindow .qb-tool .hotkey{align-self:flex-start;height:9px;margin-left:2px;color:#a00000;font-size:9px}
#bkRetailWindow .qb-resize{position:absolute;right:1px;bottom:1px;width:13px;height:13px;cursor:nwse-resize;background:linear-gradient(135deg,transparent 48%,#477fa5 50%,#477fa5 57%,transparent 59%,transparent 68%,#477fa5 70%,#477fa5 77%,transparent 79%)}
#bkRetailWindow .qb-error,#bkRetailWindow .qb-notice{margin:5px 8px 0;padding:5px 8px;font-size:12px}
#bkRetailWindow .qb-error{border:1px solid #d99a92;background:#fff0ee;color:#8a2921}
#bkRetailWindow .qb-notice{border:1px solid #8bb9a1;background:#edf9f1;color:#205c34}
.qb-backdrop{position:fixed;inset:0;z-index:9600;background:#0005}.qb-dialog{position:fixed;z-index:9601;top:105px;left:35px;width:640px;max-width:calc(100vw - 20px);background:#c6dcf8;border:1px solid #668fb5;box-shadow:2px 4px 10px #0005;font:13px var(--qb-font)}
.qb-dialog[hidden],.qb-backdrop[hidden]{display:none}
.qb-dialog .qb-dialog-title{height:40px;display:flex;align-items:center;justify-content:space-between;padding:0 6px;background:linear-gradient(#87c4f0,#176eb6);color:#fff;font-size:17px;font-weight:700}
.qb-dialog .qb-dialog-title button{border:0;background:transparent;color:#fff;font-size:18px;cursor:pointer}
.qb-dialog .qb-dialog-body{padding:12px 14px 15px}
.qb-settings-search{display:flex;justify-content:flex-end;align-items:center;gap:8px;margin-bottom:8px}
.qb-settings-box{min-height:310px;border:1px solid #94aed0;background:#fff;padding:5px 8px}
.qb-settings-box h3{margin:0 -3px 10px;padding:7px 5px;background:#666;color:#fff;font-size:17px;font-weight:400}
.qb-settings-line{display:grid;grid-template-columns:310px 1fr;align-items:center;gap:10px;margin:8px 0;font-size:12px}
.qb-settings-line input[type=text],.qb-settings-line input[type=number]{width:200px;height:27px}
.qb-dialog-actions{height:70px;display:flex;justify-content:flex-end;align-items:center;gap:8px;padding:6px 12px;border-top:1px solid #9bb7d6}
.qb-dialog-actions button{width:90px;height:60px;border:1px solid #8da9c9;background:linear-gradient(#eff6ff,#c8dcf4);font:11px var(--qb-font);color:#173f60;cursor:pointer}
.qb-dialog-actions i{display:block;font-size:26px;color:#236da7}
#bkCustomerSelection{width:540px;height:440px}#bkCustomerSelection .qb-dialog-body{padding:13px}
#bkCustomerSelection .qb-select-search{height:28px;width:100%;margin-bottom:1px}
#bkCustomerSelection .qb-select-grid{height:340px;overflow:auto;background:#fff;border:1px solid #9ab3d0}
#bkCustomerSelection table{width:100%;border-collapse:collapse;font:12px var(--qb-font)}
#bkCustomerSelection th{height:29px;position:sticky;top:0;background:#d4e5f8;border:1px solid #9db5d0;font-weight:400}
#bkCustomerSelection td{height:25px;padding:3px 7px;border:1px solid #e0e8ef}
#bkCustomerSelection tbody tr{cursor:pointer}#bkCustomerSelection tbody tr:hover{background:#fff1c8}
#bkCustomerSelection .empty{padding:20px;text-align:center;color:#667}
@media(max-width:820px){
 #bkRetailWindow{top:0;left:0;width:100vw;max-width:none;height:100dvh;overflow:auto;border:0;box-shadow:none}
 #bkRetailWindow .qb-content{grid-template-columns:minmax(0,1fr);grid-template-rows:auto auto}
 #bkRetailWindow .qb-left{padding:7px 7px 0}#bkRetailWindow .qb-basic{height:auto;flex-basis:auto;min-height:177px}
 #bkRetailWindow .qb-tools{flex-direction:row;flex-wrap:wrap;justify-content:flex-start;border:0;border-top:1px solid #9bb7d6;padding:7px}
 #bkRetailWindow .qb-page{height:auto;min-height:245px}#bkRetailWindow .qb-personal{grid-template-columns:minmax(0,1fr) 135px}
 #bkRetailWindow .qb-row{grid-template-columns:105px minmax(0,1fr)}
 #bkRetailWindow .qb-name input,#bkRetailWindow .qb-short input,#bkRetailWindow .qb-email input,#bkRetailWindow .qb-group select{width:100%}
 #bkRetailWindow .qb-phone input{width:min(160px,55%)}
 #bkRetailWindow .qb-mail-grid{grid-template-columns:58px minmax(0,1fr)}
 #bkRetailWindow .qb-mail-grid .wide,#bkRetailWindow .qb-mail-grid .spanall{grid-column:2}
 #bkRetailWindow .qb-tax-grid{grid-template-columns:70px minmax(0,1fr)}
 #bkRetailWindow .qb-tax-grid .tax-label2{grid-column:1}
 #bkRetailWindow .qb-bottom{margin-top:6px}#bkRetailWindow .qb-resize{display:none}
 .qb-dialog{top:8px;left:8px;width:calc(100vw - 16px);max-width:none;max-height:calc(100dvh - 16px);overflow:auto}
 #bkCustomerSelection{height:calc(100dvh - 16px)}#bkCustomerSelection .qb-select-grid{height:calc(100dvh - 165px)}
}
</style></head><body>
<header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<section id="bkRetailWindow" aria-label="Retail Customer">
 <div class="qb-titlebar" id="bkRetailTitle"><span>Retail Customer</span><button class="qb-close" type="button" title="Exit" onclick="window.location.href='/dashboard.php'"><i class="bi bi-x-lg"></i></button></div>
 <?php if($notice!==''):?><div class="qb-notice"><?=bk_e($notice)?></div><?php endif;?>
 <?php if($error!==''):?><div class="qb-error"><?=bk_e($error)?></div><?php endif;?>
 <form method="post" enctype="multipart/form-data" id="bkRetailForm" autocomplete="off">
  <input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>">
  <input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>">
  <input type="hidden" name="active_tab" id="bkActiveTab" value="<?=bk_e($activeTab)?>">
  <input type="hidden" name="close_after_save" id="bkCloseAfterSave" value="0">
  <div class="qb-content">
   <div class="qb-left">
    <div class="qb-basic">
     <div class="qb-row qb-name"><label for="rcName">Customer Name</label><input id="rcName" name="customer_name" maxlength="180" required value="<?=bk_e($get('customer_name'))?>"></div>
     <div class="qb-row qb-phone"><label for="rcPhone">Mobile Number</label><div><input id="rcPhone" name="phone" maxlength="25" inputmode="tel" value="<?=bk_e($get('phone'))?>"><label class="sms"><input type="checkbox" name="send_sms" value="1" <?=$checked('send_sms')?>> Send SMS</label></div></div>
     <div class="qb-row qb-short"><label for="rcShortName">Short Name</label><input id="rcShortName" name="short_name" maxlength="80" placeholder="Short Name" value="<?=bk_e($get('short_name'))?>"></div>
     <div class="qb-row qb-email"><label for="rcEmail">Email Id</label><input id="rcEmail" type="email" name="email" maxlength="190" value="<?=bk_e($get('email'))?>"></div>
     <div class="qb-row qb-group"><label for="rcGroupUnder">Group Under</label><select id="rcGroupUnder" disabled><option selected>Sundry Debtors</option></select></div>
     <input type="hidden" name="group_under" value="Sundry Debtors">
     <div class="qb-row qb-group"><label for="rcCustomerGroup">Customer Group</label><select id="rcCustomerGroup" name="customer_group"><option value=""></option><?php foreach($customerGroups as $group):?><option value="<?=bk_e($group)?>" <?=$get('customer_group')===$group?'selected':''?>><?=bk_e($group)?></option><?php endforeach;?></select></div>
    </div>
    <button type="button" class="qb-extra-toggle" id="bkExtraToggle" aria-expanded="false"><i class="bi bi-chevron-down" id="bkExtraIcon"></i>Additional Information</button>
    <div class="qb-extra" id="bkExtraPanel" hidden>
     <div class="qb-tabs" role="tablist">
      <button type="button" class="qb-tab active" data-tab="personal">Personal Details</button>
      <button type="button" class="qb-tab" data-tab="mailing">Mailing Details</button>
      <button type="button" class="qb-tab" data-tab="tax">Tax Details</button>
      <button type="button" class="qb-tab" data-tab="shipping" id="bkShippingTab" <?=$hasShipping?'':'hidden'?>>Shipping Address</button>
     </div>
     <div class="qb-page" data-page="personal">
      <div class="qb-personal"><div class="qb-fields">
       <div class="qb-field"><label for="rcDob">Date of Birth</label><input type="date" id="rcDob" name="date_of_birth" value="<?=bk_e($get('date_of_birth'))?>"></div>
       <div class="qb-field"><label for="rcGender">Gender</label><select id="rcGender" name="gender"><option value=""></option><?php foreach(['Male','Female','Other'] as $v):?><option value="<?=$v?>" <?=$get('gender')===$v?'selected':''?>><?=$v?></option><?php endforeach;?></select></div>
       <div class="qb-field"><label for="rcMarried">Is Married</label><label class="qb-checkbox"><input type="checkbox" id="rcMarried" name="is_married" value="1" <?=$checked('is_married')?>></label></div>
       <div class="qb-field"><label for="rcAnniversary">Wedding Aniversery</label><input type="date" id="rcAnniversary" name="wedding_anniversary" value="<?=bk_e($get('wedding_anniversary'))?>" <?=$get('is_married')?'':'disabled'?>></div>
       <div class="qb-field"><label for="rcPrice">Transaction Price</label><select id="rcPrice" name="transaction_price"><option value=""></option><?php foreach(['Retail','Wholesale','MRP','Standard'] as $v):?><option value="<?=$v?>" <?=$get('transaction_price')===$v?'selected':''?>><?=$v?></option><?php endforeach;?></select></div>
       <div class="qb-field"><label for="rcOpening">Opening Balance</label><div class="qb-inline"><input type="number" id="rcOpening" name="opening_balance" min="0" step="0.01" value="<?=bk_e($get('opening_balance','0.00'))?>"><select name="balance_type" aria-label="Balance type"><option value="Dr" <?=$get('balance_type')==='Dr'?'selected':''?>>Dr</option><option value="Cr" <?=$get('balance_type')==='Cr'?'selected':''?>>Cr</option></select></div></div>
       <div class="qb-field"><label></label><div class="qb-inline"><span class="qb-as-on">(as on <span id="rcAsOnText"><?=bk_e(date('d/m/Y',strtotime($get('as_on_date',$fiscalStart))))?></span>)</span><input type="date" name="as_on_date" id="rcAsOn" value="<?=bk_e($get('as_on_date',$fiscalStart))?>" style="width:1px;opacity:0;position:absolute;pointer-events:none"></div></div>
      </div><div class="qb-imagebox"><?php if($get('image_path')!==''):?><img src="<?=bk_e($get('image_path'))?>" alt="Customer image"><?php else:?><div class="qb-image-empty"></div><?php endif;?><input type="file" name="customer_image" id="rcCustomerImage" accept="image/jpeg,image/png,image/webp" aria-label="Select Image">
       <button type="button" class="qb-image-btn" id="bkChooseCustomerImage" <?=$settings['capture_image']?'':'disabled'?>>Select Image</button></div></div>
     </div>
     <div class="qb-page" data-page="mailing" hidden>
      <div class="qb-mail-grid">
       <label for="rcMailName">Name</label><input id="rcMailName" name="mailing_name" value="<?=bk_e($get('mailing_name'))?>">
       <label for="rcMailPhone">Phone</label><input id="rcMailPhone" name="mailing_phone" value="<?=bk_e($get('mailing_phone'))?>">
       <label>Address</label><input class="wide" name="mailing_address1" value="<?=bk_e($get('mailing_address1'))?>">
       <span></span><input class="spanall" name="mailing_address2" value="<?=bk_e($get('mailing_address2'))?>">
       <span></span><input class="spanall" name="mailing_address3" value="<?=bk_e($get('mailing_address3'))?>">
       <label for="rcMailArea">Area</label><input id="rcMailArea" name="mailing_area" value="<?=bk_e($get('mailing_area'))?>">
       <label for="rcMailPin">Pin</label><input id="rcMailPin" name="mailing_pin" value="<?=bk_e($get('mailing_pin'))?>">
       <label for="rcMailCountry">Country</label><select id="rcMailCountry" name="mailing_country"><option value="India" <?=$get('mailing_country','India')==='India'?'selected':''?>>India</option><option value="Other" <?=$get('mailing_country')==='Other'?'selected':''?>>Other</option></select>
       <label for="rcMailState">State</label><select id="rcMailState" name="mailing_state"><option value=""></option><?php foreach($states as $v):?><option value="<?=bk_e($v)?>" <?=$get('mailing_state')===$v?'selected':''?>><?=bk_e($v)?></option><?php endforeach;?></select>
       <label for="rcMailCity">City</label><input id="rcMailCity" name="mailing_city" value="<?=bk_e($get('mailing_city'))?>">
       <label for="rcMailLandmark">Landmark</label><input id="rcMailLandmark" name="mailing_landmark" value="<?=bk_e($get('mailing_landmark'))?>">
      </div>
     </div>
     <div class="qb-page" data-page="tax" hidden>
      <div class="qb-tax-grid">
       <label for="rcPan">PAN</label><input id="rcPan" name="pan" maxlength="10" autocapitalize="characters" value="<?=bk_e($get('pan'))?>">
       <label for="rcDealer">Dealer Type</label><select id="rcDealer" name="dealer_type"><option value=""></option><?php foreach(['Regular','Composition','Unregistered','Consumer','SEZ','Export'] as $v):?><option value="<?=$v?>" <?=$get('dealer_type')===$v?'selected':''?>><?=$v?></option><?php endforeach;?></select>
       <label for="rcTaxState">State</label><select id="rcTaxState" name="tax_state"><option value=""></option><?php foreach($states as $v):?><option value="<?=bk_e($v)?>" <?=$get('tax_state')===$v?'selected':''?>><?=bk_e($v)?></option><?php endforeach;?></select>
       <label for="rcPlace">Place of Supply</label><select id="rcPlace" name="place_of_supply"><option value=""></option><?php foreach($states as $v):?><option value="<?=bk_e($v)?>" <?=$get('place_of_supply')===$v?'selected':''?>><?=bk_e($v)?></option><?php endforeach;?></select>
       <label for="rcGstin">GSTIN</label><input id="rcGstin" name="gstin" maxlength="15" autocapitalize="characters" value="<?=bk_e($get('gstin'))?>">
       <label for="rcEffective">Effective Date</label><input id="rcEffective" type="date" name="effective_date" value="<?=bk_e($get('effective_date',$now->format('Y-m-d')))?>">
       <label for="rcTin">TIN No.</label><input id="rcTin" name="tin_no" value="<?=bk_e($get('tin_no'))?>">
       <span></span><span></span>
       <label class="qb-checkbox" style="grid-column:1/5"><input type="checkbox" name="tcs_applicable" value="1" <?=$checked('tcs_applicable')?>> Tax Collected at Source (TCS) Applicable</label>
      </div>
     </div>
     <div class="qb-page" data-page="shipping" hidden>
      <div class="qb-mail-grid">
       <label for="rcShipName">Name</label><input id="rcShipName" name="shipping_name" value="<?=bk_e((string)($shippingData['name']??''))?>">
       <label for="rcShipPhone">Phone</label><input id="rcShipPhone" name="shipping_phone" value="<?=bk_e((string)($shippingData['phone']??''))?>">
       <label>Address</label><input class="wide" name="shipping_address1" value="<?=bk_e((string)($shippingData['address1']??''))?>">
       <span></span><input class="spanall" name="shipping_address2" value="<?=bk_e((string)($shippingData['address2']??''))?>">
       <span></span><input class="spanall" name="shipping_address3" value="<?=bk_e((string)($shippingData['address3']??''))?>">
       <label for="rcShipArea">Area</label><input id="rcShipArea" name="shipping_area" value="<?=bk_e((string)($shippingData['area']??''))?>">
       <label for="rcShipPin">Pin</label><input id="rcShipPin" name="shipping_pin" value="<?=bk_e((string)($shippingData['pin']??''))?>">
       <label for="rcShipCountry">Country</label><select id="rcShipCountry" name="shipping_country"><option value="India">India</option><option value="Other">Other</option></select>
       <label for="rcShipState">State</label><select id="rcShipState" name="shipping_state"><option value="<?=bk_e((string)($shippingData['state']??''))?>"><?=bk_e((string)($shippingData['state']??''))?></option><?php foreach($states as $v):?><option value="<?=bk_e($v)?>"><?=bk_e($v)?></option><?php endforeach;?></select>
       <label for="rcShipCity">City</label><input id="rcShipCity" name="shipping_city" value="<?=bk_e((string)($shippingData['city']??''))?>">
       <label for="rcShipLandmark">Landmark</label><input id="rcShipLandmark" name="shipping_landmark" value="<?=bk_e((string)($shippingData['landmark']??''))?>">
      </div>
     </div>
    </div>
    <div class="qb-bottom">
     <button class="qb-command" type="submit" name="save_customer" value="1"><span class="hotkey">F10</span><i class="bi bi-floppy"></i><span>Save</span></button>
     <button class="qb-command" type="submit" name="save_customer" value="1" onclick="document.getElementById('bkCloseAfterSave').value='1'"><i class="bi bi-save2"></i><span>Save and Close</span></button>
     <button class="qb-command" type="button" id="bkClear"><i class="bi bi-x-lg"></i><span>Clear</span></button>
     <a class="qb-command" href="/dashboard.php"><i class="bi bi-door-open"></i><span>Exit</span></a>
    </div>
   </div>
   <aside class="qb-tools">
    <button type="button" class="qb-tool" id="bkOpenSettings"><i class="bi bi-tools"></i><span>Settings</span></button>
    <a class="qb-tool" href="/customers.php?select=1&amp;business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><span class="hotkey">F2</span><i class="bi bi-pencil-fill"></i><span>Edit</span></a>
    <a class="qb-tool" href="/master-catalogue.php?type=ledger&amp;business_id=<?=$businessId?>" title="Open Credit Customer master"><i class="bi bi-person-lines-fill"></i><span>Credit Customer</span></a>
    <button type="button" class="qb-tool" id="bkAddAddress"><i class="bi bi-plus-circle-fill"></i><span>Add Address</span></button>
   </aside>
  </div>
 </form>
 <div class="qb-status"><?= $error!==''?bk_e($error):'Status' ?></div><span class="qb-resize" aria-hidden="true"></span>
</section>

<div class="qb-backdrop" id="bkDialogBackdrop" <?=isset($_GET['settings'])?'':'hidden'?>></div>
<section class="qb-dialog" id="bkCustomerSettings" aria-label="System Configuration" <?=isset($_GET['settings'])?'':'hidden'?>>
 <div class="qb-dialog-title"><span>System Configuration</span><button type="button" data-close-dialog="settings"><i class="bi bi-x-lg"></i></button></div>
 <form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>">
  <div class="qb-dialog-body">
   <div class="qb-settings-search"><label for="bkSettingsSearch">Search</label><input id="bkSettingsSearch" type="search" style="width:300px"></div>
   <div class="qb-settings-box"><h3>Customer</h3>
    <label class="qb-settings-line"><span>Items Link Applicable</span><span><input type="checkbox" name="items_link_applicable" value="1" <?=$settings['items_link_applicable']?'checked':''?>></span></label>
    <label class="qb-settings-line"><span>Capture Image for Customer</span><span><input type="checkbox" name="capture_image" value="1" <?=$settings['capture_image']?'checked':''?>></span></label>
    <label class="qb-settings-line"><span>Prefix for Customer Alias Auto Generation</span><span><input type="text" name="alias_prefix" value="<?=bk_e((string)$settings['alias_prefix'])?>"></span></label>
    <label class="qb-settings-line"><span>Last Number for Customer Alias Auto Generation</span><span><input type="number" min="0" name="last_number" value="<?=(int)$settings['last_number']?>"></span></label>
   </div>
  </div>
  <div class="qb-dialog-actions"><button type="submit" name="save_customer_settings" value="1"><i class="bi bi-floppy"></i>Save [F10]</button><button type="button" data-close-dialog="settings"><i class="bi bi-door-open"></i>Exit</button></div>
 </form>
</section>
<div class="qb-backdrop" id="bkSelectionBackdrop" <?=isset($_GET['select'])?'':'hidden'?>></div>
<section class="qb-dialog" id="bkCustomerSelection" aria-label="Retail Customer Selection" <?=isset($_GET['select'])?'':'hidden'?>>
 <div class="qb-dialog-title"><span>Retail Customer Selection</span><button type="button" data-close-dialog="selection"><i class="bi bi-x-lg"></i></button></div>
 <div class="qb-dialog-body"><input type="search" class="qb-select-search" id="bkCustomerSearch" autocomplete="off" aria-label="Search customer">
  <div class="qb-select-grid"><table><thead><tr><th style="width:52%">Customer Name</th><th style="width:23%">Mobile No</th><th>Short Name</th></tr></thead><tbody id="bkCustomerRows">
   <?php foreach($rows as $row):?><tr data-search="<?=bk_e(strtolower((string)$row['customer_name'].' '.(string)$row['phone'].' '.(string)$row['short_name']))?>" data-href="/customers.php?edit=<?=(int)$row['id']?>&amp;business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><td><?=bk_e($row['customer_name'])?></td><td><?=bk_e((string)$row['phone'])?></td><td><?=bk_e((string)$row['short_name'])?></td></tr><?php endforeach;?>
  </tbody></table><?php if(!$rows):?><div class="empty">No Retail Customers found.</div><?php endif;?></div>
 </div>
</section>
<script>
(function(){
 const form=document.getElementById('bkRetailForm'),extra=document.getElementById('bkExtraPanel'),toggle=document.getElementById('bkExtraToggle'),icon=document.getElementById('bkExtraIcon');
 const tabs=[...document.querySelectorAll('#bkRetailWindow .qb-tab')],pages=[...document.querySelectorAll('#bkRetailWindow .qb-page')],active=document.getElementById('bkActiveTab');
 function showTab(name){tabs.forEach(t=>t.classList.toggle('active',t.dataset.tab===name));pages.forEach(p=>p.hidden=p.dataset.page!==name);if(active)active.value=name;}
 function expand(name){if(extra.hidden){extra.hidden=false;toggle.setAttribute('aria-expanded','true');icon.className='bi bi-chevron-up';}if(name)showTab(name);}
 toggle.addEventListener('click',()=>{extra.hidden=!extra.hidden;toggle.setAttribute('aria-expanded',String(!extra.hidden));icon.className=extra.hidden?'bi bi-chevron-down':'bi bi-chevron-up';});
 tabs.forEach(t=>t.addEventListener('click',()=>showTab(t.dataset.tab)));
 const initialTab=<?=json_encode(in_array($activeTab,['personal','mailing','tax','shipping'],true)?$activeTab:'personal')?>;
 if(initialTab!=='personal'||<?=json_encode($hasShipping)?>){expand(initialTab);}
 document.getElementById('bkAddAddress').addEventListener('click',()=>{document.getElementById('bkShippingTab').hidden=false;expand('shipping');});
 const imageInput=document.getElementById('rcCustomerImage'),imageButton=document.getElementById('bkChooseCustomerImage');
 imageButton?.addEventListener('click',()=>imageInput?.click());
 imageInput?.addEventListener('change',()=>{if(imageInput.files&&imageInput.files[0])imageButton.textContent=imageInput.files[0].name;});
 document.getElementById('rcMarried').addEventListener('change',e=>{document.getElementById('rcAnniversary').disabled=!e.target.checked;});
 document.getElementById('bkClear').addEventListener('click',()=>{form.reset();form.querySelector('[name=id]').value='0';document.getElementById('bkCloseAfterSave').value='0';document.getElementById('rcGroupUnder').value='Sundry Debtors';document.getElementById('rcAnniversary').disabled=true;document.getElementById('rcOpening').value='0.00';showTab('personal');extra.hidden=true;toggle.setAttribute('aria-expanded','false');icon.className='bi bi-chevron-down';});
 const settings=document.getElementById('bkCustomerSettings'),sel=document.getElementById('bkCustomerSelection'),backdrop=document.getElementById('bkDialogBackdrop'),selBackdrop=document.getElementById('bkSelectionBackdrop');
 document.getElementById('bkOpenSettings').addEventListener('click',()=>{settings.hidden=false;backdrop.hidden=false;});
 function closeDialog(which){if(which==='settings'){settings.hidden=true;backdrop.hidden=true;}else{sel.hidden=true;selBackdrop.hidden=true;}}
 document.querySelectorAll('[data-close-dialog]').forEach(b=>b.addEventListener('click',()=>closeDialog(b.dataset.closeDialog)));
 document.getElementById('bkSettingsSearch').addEventListener('input',e=>{const q=e.target.value.toLowerCase();document.querySelectorAll('#bkCustomerSettings .qb-settings-line').forEach(line=>line.hidden=!line.textContent.toLowerCase().includes(q));});
 const search=document.getElementById('bkCustomerSearch'),rows=[...document.querySelectorAll('#bkCustomerRows tr')];
 search?.addEventListener('input',()=>{const q=search.value.toLowerCase();rows.forEach(r=>r.hidden=!r.dataset.search.includes(q));});
 rows.forEach(r=>r.addEventListener('dblclick',()=>location.href=r.dataset.href));
 rows.forEach(r=>r.addEventListener('click',()=>{rows.forEach(x=>x.style.background='');r.style.background='#ffe5a0';}));
 document.addEventListener('keydown',e=>{
  if(e.key==='F10'){if(!settings.hidden){e.preventDefault();document.querySelector('#bkCustomerSettings button[name=save_customer_settings]')?.click();}else if(!e.target.matches('input,textarea,select')){e.preventDefault();form.requestSubmit(form.querySelector('button[name=save_customer]'));}}
  if(e.key==='F2'&&!e.target.matches('input,textarea,select')){e.preventDefault();location.href='/customers.php?select=1&business_id=<?=$businessId?>&branch_id=<?=$branchId?>';}
  if(e.key==='Escape'){if(!settings.hidden)closeDialog('settings');else if(!sel.hidden)closeDialog('selection');}
  if(e.key==='Enter'&&sel&&!sel.hidden&&e.target===search){const visible=rows.filter(r=>!r.hidden);if(visible.length)location.href=visible[0].dataset.href;}
 });
 const title=document.getElementById('bkRetailTitle'),win=document.getElementById('bkRetailWindow'),resize=win.querySelector('.qb-resize');let drag=null;
 title.addEventListener('pointerdown',e=>{if(e.button!==0||e.target.closest('button')||innerWidth<=820)return;const r=win.getBoundingClientRect();drag={x:e.clientX-r.left,y:e.clientY-r.top};title.setPointerCapture(e.pointerId);});
 title.addEventListener('pointermove',e=>{if(!drag)return;win.style.left=Math.max(0,Math.min(innerWidth-win.offsetWidth,e.clientX-drag.x))+'px';win.style.top=Math.max(48,Math.min(innerHeight-80,e.clientY-drag.y))+'px';});
 title.addEventListener('pointerup',()=>drag=null);title.addEventListener('pointercancel',()=>drag=null);
 let sizing=null;resize.addEventListener('pointerdown',e=>{if(innerWidth<=820)return;const r=win.getBoundingClientRect();sizing={x:e.clientX,y:e.clientY,w:r.width};resize.setPointerCapture(e.pointerId);e.preventDefault();});
 resize.addEventListener('pointermove',e=>{if(sizing)win.style.width=Math.max(688,sizing.w+e.clientX-sizing.x)+'px';});
 resize.addEventListener('pointerup',()=>sizing=null);resize.addEventListener('pointercancel',()=>sizing=null);
 const asOn=document.getElementById('rcAsOn'),asOnText=document.getElementById('rcAsOnText');asOn?.addEventListener('change',()=>{const p=asOn.value.split('-');if(p.length===3)asOnText.textContent=p[2]+'/'+p[1]+'/'+p[0];});
 search?.focus();
})();
</script>
</body></html>
