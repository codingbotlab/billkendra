<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login(); $uid=(int)$user['id']; $db=bk_db();

// Add the fields used by QuickBill-style Supplier Creation to existing supplier records.
$bkSupplierColumnDefinitions = [
 'short_name'=>"VARCHAR(80) DEFAULT NULL",'send_sms'=>"TINYINT(1) NOT NULL DEFAULT 0",
 'group_under'=>"VARCHAR(100) NOT NULL DEFAULT 'Sundry Creditors'",'supplier_group'=>"VARCHAR(120) DEFAULT NULL",
 'transaction_price'=>"VARCHAR(30) DEFAULT NULL",'credit_allowed'=>"TINYINT(1) NOT NULL DEFAULT 1",
 'credit_days'=>"INT NOT NULL DEFAULT 0",'credit_limit'=>"DECIMAL(14,2) NOT NULL DEFAULT 0",
 'maintain_bill_references'=>"TINYINT(1) NOT NULL DEFAULT 1",'allow_stock_transfers'=>"TINYINT(1) NOT NULL DEFAULT 0",
 'allow_sales'=>"TINYINT(1) NOT NULL DEFAULT 0",'pan'=>"VARCHAR(10) DEFAULT NULL",
 'dealer_type'=>"VARCHAR(60) DEFAULT NULL",'place_of_supply'=>"VARCHAR(100) DEFAULT NULL",
 'effective_date'=>"DATE DEFAULT NULL",'tin_no'=>"VARCHAR(30) DEFAULT NULL",'party_type'=>"VARCHAR(40) DEFAULT NULL",
 'tcs_applicable'=>"TINYINT(1) NOT NULL DEFAULT 0",'opening_balance_type'=>"VARCHAR(2) NOT NULL DEFAULT 'Cr'",
 'mail_name'=>"VARCHAR(180) DEFAULT NULL",'mail_address1'=>"VARCHAR(255) DEFAULT NULL",
 'mail_address2'=>"VARCHAR(255) DEFAULT NULL",'mail_address3'=>"VARCHAR(255) DEFAULT NULL",
 'mail_address4'=>"VARCHAR(255) DEFAULT NULL",'area'=>"VARCHAR(120) DEFAULT NULL",
 'pin_code'=>"VARCHAR(12) DEFAULT NULL",'country'=>"VARCHAR(80) DEFAULT 'India'",
 'mail_state'=>"VARCHAR(100) DEFAULT NULL",'city'=>"VARCHAR(120) DEFAULT NULL",
 'mail_phone'=>"VARCHAR(25) DEFAULT NULL",'mail_mobile'=>"VARCHAR(25) DEFAULT NULL",
 'bank_name'=>"VARCHAR(120) DEFAULT NULL",'bank_branch'=>"VARCHAR(120) DEFAULT NULL",
 'bank_ifsc'=>"VARCHAR(20) DEFAULT NULL",'bank_account_name'=>"VARCHAR(180) DEFAULT NULL",
 'bank_account_no'=>"VARCHAR(40) DEFAULT NULL",'bank_account_type'=>"VARCHAR(40) DEFAULT NULL",'shipping_addresses'=>"LONGTEXT DEFAULT NULL",'attachment_path'=>"VARCHAR(255) DEFAULT NULL"
];
$bkSupplierExistingColumns=[];
$bkSupplierColumnResult=$db->query('SHOW COLUMNS FROM bk_suppliers');
if(!$bkSupplierColumnResult){http_response_code(500);exit('Supplier fields could not be checked. Please contact support.');}
while($bkSupplierColumn=$bkSupplierColumnResult->fetch_assoc())$bkSupplierExistingColumns[(string)$bkSupplierColumn['Field']]=true;
$bkSupplierAddColumns=[];
foreach($bkSupplierColumnDefinitions as $bkColumnName=>$bkColumnDefinition)if(!isset($bkSupplierExistingColumns[$bkColumnName]))$bkSupplierAddColumns[]='ADD COLUMN '.$bkColumnName.' '.$bkColumnDefinition;
if($bkSupplierAddColumns&&!$db->query('ALTER TABLE bk_suppliers '.implode(', ',$bkSupplierAddColumns))&&(int)$db->errno!==1060){http_response_code(500);exit('Supplier form upgrade failed. Please refresh or contact support.');}
$indianStates=['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry'];
// Supplier records are user-owned; never create shared-looking demo suppliers automatically.
$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name,id');$q->bind_param('i',$uid);$q->execute();$rs=$q->get_result();while($r=$rs->fetch_assoc())$businesses[]=$r;$q->close();
if(!$businesses) bk_redirect('/businesses.php?add=1');
$businessId=(int)($_POST['business_id']??$_GET['business_id']??($_SESSION['bk_business_id']??$businesses[0]['id']));$businessNames=[];foreach($businesses as $b)$businessNames[(int)$b['id']]=$b['business_name'];if(!isset($businessNames[$businessId]))$businessId=(int)$businesses[0]['id'];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name,id');$q->bind_param('ii',$uid,$businessId);$q->execute();$rs=$q->get_result();while($r=$rs->fetch_assoc())$branches[]=$r;$q->close();$branchNames=[];foreach($branches as $b)$branchNames[(int)$b['id']]=$b['branch_name'];
$branchId=(int)($_POST['branch_id']??$_GET['branch_id']??($_SESSION['bk_branch_id']??($branches[0]['id']??0)));if(!isset($branchNames[$branchId]))$branchId=(int)($branches[0]['id']??0);$business=['business_name'=>$businessNames[$businessId]];$branch=['branch_name'=>$branchNames[$branchId]??'No branch available'];
$supplierSettings=['items_link_applicable'=>0];
$db->query("CREATE TABLE IF NOT EXISTS bk_supplier_settings(user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,items_link_applicable TINYINT(1) NOT NULL DEFAULT 0,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,PRIMARY KEY(user_id,business_id,branch_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$settingsQuery=$db->prepare('SELECT items_link_applicable FROM bk_supplier_settings WHERE user_id=? AND business_id=? AND branch_id=?');
if($settingsQuery){$settingsQuery->bind_param('iii',$uid,$businessId,$branchId);$settingsQuery->execute();$settingsRow=$settingsQuery->get_result()->fetch_assoc();$settingsQuery->close();if($settingsRow)$supplierSettings=array_merge($supplierSettings,$settingsRow);}
$error='';$notice=isset($_GET['saved'])?'Supplier saved successfully.':(isset($_GET['saved_settings'])?'Supplier settings saved.':(isset($_GET['deleted'])?'Supplier deleted successfully.':''));$editId=(int)($_GET['edit']??0);$editing=null;if($editId&&$branchId){$q=$db->prepare('SELECT * FROM bk_suppliers WHERE id=? AND user_id=? AND business_id=? AND branch_id=?');$q->bind_param('iiii',$editId,$uid,$businessId,$branchId);$q->execute();$editing=$q->get_result()->fetch_assoc();$q->close();if(!$editing)$editId=0;}
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['save_supplier_settings'])){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $itemsLink=isset($_POST['items_link_applicable'])?1:0;
 $saveSettings=$db->prepare('INSERT INTO bk_supplier_settings(user_id,business_id,branch_id,items_link_applicable) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE items_link_applicable=VALUES(items_link_applicable)');
 if(!$saveSettings){$error='Supplier settings could not be saved.';}
 else{$saveSettings->bind_param('iiii',$uid,$businessId,$branchId,$itemsLink);if($saveSettings->execute()){$saveSettings->close();bk_redirect('/suppliers.php?add=1&business_id='.$businessId.'&branch_id='.$branchId.'&saved_settings=1');}$error='Supplier settings could not be saved.';$saveSettings->close();}
}
if($_SERVER['REQUEST_METHOD']==='POST'&&!isset($_POST['save_supplier_settings'])){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $action=(string)($_POST['action']??'save');
 if($action==='delete'){
  $deleteId=(int)($_POST['id']??0);
  $used=0;$check=$db->prepare('SELECT COUNT(*) n FROM bk_purchases WHERE supplier_id=? AND user_id=? AND business_id=? AND branch_id=?');
  if($check){$check->bind_param('iiii',$deleteId,$uid,$businessId,$branchId);$check->execute();$used=(int)($check->get_result()->fetch_assoc()['n']??0);$check->close();}
  if($used){$error='Supplier has purchase history and cannot be deleted. Keep the history and edit supplier details instead.';}
  else{$del=$db->prepare('DELETE FROM bk_suppliers WHERE id=? AND user_id=? AND business_id=? AND branch_id=?');$del->bind_param('iiii',$deleteId,$uid,$businessId,$branchId);if($del->execute()&&$del->affected_rows){$del->close();bk_redirect('/suppliers.php?business_id='.$businessId.'&branch_id='.$branchId.'&deleted=1');}else{$error='Supplier could not be deleted.';$del->close();}}
 }else{
  $businessId=(int)($_POST['business_id']??0);$branchId=(int)($_POST['branch_id']??0);
  if(!isset($businessNames[$businessId]))$error='Select a valid business.';
  elseif(!isset($branchNames[$branchId])||!$branchId)$error='Select a branch for the selected business.';
  else{$ownBranch=$db->prepare('SELECT id FROM bk_branches WHERE id=? AND user_id=? AND business_id=? LIMIT 1');$ownBranch->bind_param('iii',$branchId,$uid,$businessId);$ownBranch->execute();$validBranch=(bool)$ownBranch->get_result()->fetch_assoc();$ownBranch->close();if(!$validBranch)$error='Selected branch does not belong to this user and business.';}

  $id=(int)($_POST['id']??0);$name=trim((string)($_POST['supplier_name']??''));
  $shortName=trim((string)($_POST['short_name']??''));$phone=trim((string)($_POST['phone']??''));
  $email=trim((string)($_POST['email']??''));$gstin=strtoupper(trim((string)($_POST['gstin']??'')));
  $state=trim((string)($_POST['state']??''));$balance=max(0,(float)($_POST['opening_balance']??0));
  $balanceType=in_array((string)($_POST['opening_balance_type']??'Cr'),['Cr','Dr'],true)?(string)$_POST['opening_balance_type']:'Cr';
  $mailName=trim((string)($_POST['mail_name']??''));if($mailName==='')$mailName=$name;
  $mailAddress1=trim((string)($_POST['mail_address1']??''));$mailAddress2=trim((string)($_POST['mail_address2']??''));
  $mailAddress3=trim((string)($_POST['mail_address3']??''));$mailAddress4=trim((string)($_POST['mail_address4']??''));
  $address=implode(', ',array_values(array_filter([$mailAddress1,$mailAddress2,$mailAddress3,$mailAddress4],static fn($v)=>$v!=='')));
  $pan=strtoupper(trim((string)($_POST['pan']??'')));$bankIfsc=strtoupper(trim((string)($_POST['bank_ifsc']??'')));
  $placeOfSupply=trim((string)($_POST['place_of_supply']??''));if($placeOfSupply==='')$placeOfSupply=$state;
  $mailState=trim((string)($_POST['mail_state']??''));if($mailState==='')$mailState=$state;
  $pinCode=trim((string)($_POST['pin_code']??''));$effectiveDate=trim((string)($_POST['effective_date']??date('Y-m-d')));
  $shippingFields=['name'=>trim((string)($_POST['shipping_name']??'')),'address1'=>trim((string)($_POST['shipping_address1']??'')),'address2'=>trim((string)($_POST['shipping_address2']??'')),'address3'=>trim((string)($_POST['shipping_address3']??'')),'address4'=>trim((string)($_POST['shipping_address4']??'')),'area'=>trim((string)($_POST['shipping_area']??'')),'pin'=>trim((string)($_POST['shipping_pin']??'')),'country'=>trim((string)($_POST['shipping_country']??'India')),'state'=>trim((string)($_POST['shipping_state']??'')),'city'=>trim((string)($_POST['shipping_city']??'')),'phone'=>trim((string)($_POST['shipping_phone']??'')),'mobile'=>trim((string)($_POST['shipping_mobile']??'')),'email'=>trim((string)($_POST['shipping_email']??''))];
  $shippingHasData=count(array_filter($shippingFields,static fn($v)=>$v!==''&&$v!=='India'))>0;
  $shippingJson=$shippingHasData?json_encode([$shippingFields],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):'[]';
  $attachmentPath=(string)($editing['attachment_path']??'');
  if(isset($_FILES['supplier_attachment'])&&(int)($_FILES['supplier_attachment']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
   if((int)$_FILES['supplier_attachment']['error']!==UPLOAD_ERR_OK)$error='Supplier attachment upload failed.';
   elseif((int)$_FILES['supplier_attachment']['size']>5*1024*1024)$error='Supplier attachment must be 5 MB or smaller.';
   else{$tmp=(string)$_FILES['supplier_attachment']['tmp_name'];$finfo=new finfo(FILEINFO_MIME_TYPE);$mime=(string)$finfo->file($tmp);$ext=match($mime){'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp',default=>''};
    if($ext==='')$error='Attach a PDF, JPG, PNG or WebP file.';
    else{$dir=__DIR__.'/uploads/suppliers/'.$uid;if(!is_dir($dir)&&!@mkdir($dir,0755,true)&&!is_dir($dir))$error='Supplier attachment folder could not be created.';else{$file=bin2hex(random_bytes(12)).'.'.$ext;if(!move_uploaded_file($tmp,$dir.'/'.$file))$error='Supplier attachment could not be saved.';else$attachmentPath='/uploads/suppliers/'.$uid.'/'.$file;}}
   }
  }
  $creditDays=max(0,(int)($_POST['credit_days']??0));$creditLimit=max(0,(float)($_POST['credit_limit']??0));
  $groupUnder=(string)($_POST['group_under']??'Sundry Creditors');if($groupUnder!=='Sundry Creditors')$groupUnder='Sundry Creditors';
  if(!$error&&$name==='')$error='Supplier name is required.';
  elseif(!$error&&$email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))$error='Enter a valid email address.';
  elseif(!$error&&$gstin!==''&&!preg_match('/^[0-9A-Z]{15}$/',$gstin))$error='GSTIN must contain 15 letters/numbers.';
  elseif(!$error&&$pan!==''&&!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/',$pan))$error='PAN must be in the format ABCDE1234F.';
  elseif(!$error&&$bankIfsc!==''&&!preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/',$bankIfsc))$error='Enter a valid 11-character IFSC code.';
  elseif(!$error&&$pinCode!==''&&!preg_match('/^[0-9]{6}$/',$pinCode))$error='PIN code must contain 6 digits.';
  elseif(!$error&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$effectiveDate)||strtotime($effectiveDate)===false||date('Y-m-d',strtotime($effectiveDate))!==$effectiveDate))$error='Select a valid effective date.';
  elseif(!$error){
   $supplierData=[
    'supplier_name'=>$name,'short_name'=>$shortName,'contact_person'=>$mailName,'phone'=>$phone,'email'=>$email,'gstin'=>$gstin,
    'address'=>$address,'state'=>$state,'opening_balance'=>$balance,'opening_balance_type'=>$balanceType,
    'send_sms'=>isset($_POST['send_sms'])?1:0,'group_under'=>$groupUnder,
    'supplier_group'=>trim((string)($_POST['supplier_group']??'')),
    'transaction_price'=>in_array((string)($_POST['transaction_price']??''),['Cost Price','Retail Price','Last Sold Price'],true)?(string)$_POST['transaction_price']:'',
    'credit_allowed'=>isset($_POST['credit_allowed'])?1:0,'credit_days'=>$creditDays,'credit_limit'=>$creditLimit,
    'maintain_bill_references'=>isset($_POST['maintain_bill_references'])?1:0,
    'allow_stock_transfers'=>isset($_POST['allow_stock_transfers'])?1:0,'allow_sales'=>isset($_POST['allow_sales'])?1:0,
    'pan'=>$pan,'dealer_type'=>trim((string)($_POST['dealer_type']??'')),'place_of_supply'=>$placeOfSupply,
    'effective_date'=>$effectiveDate,'tin_no'=>trim((string)($_POST['tin_no']??'')),
    'party_type'=>trim((string)($_POST['party_type']??'')),'tcs_applicable'=>isset($_POST['tcs_applicable'])?1:0,
    'mail_name'=>$mailName,'mail_address1'=>$mailAddress1,'mail_address2'=>$mailAddress2,'mail_address3'=>$mailAddress3,
    'mail_address4'=>$mailAddress4,'area'=>trim((string)($_POST['area']??'')),'pin_code'=>$pinCode,
    'country'=>trim((string)($_POST['country']??'India')),'mail_state'=>$mailState,
    'city'=>trim((string)($_POST['city']??'')),'mail_phone'=>trim((string)($_POST['mail_phone']??'')),
    'mail_mobile'=>trim((string)($_POST['mail_mobile']??'')),'bank_name'=>trim((string)($_POST['bank_name']??'')),
    'bank_branch'=>trim((string)($_POST['bank_branch']??'')),'bank_ifsc'=>$bankIfsc,
    'bank_account_name'=>trim((string)($_POST['bank_account_name']??'')),
    'bank_account_no'=>trim((string)($_POST['bank_account_no']??'')),
    'bank_account_type'=>trim((string)($_POST['bank_account_type']??'')),
    'shipping_addresses'=>$shippingJson,'attachment_path'=>$attachmentPath
   ];
   $supplierTypes=[
    'supplier_name'=>'s','short_name'=>'s','contact_person'=>'s','phone'=>'s','email'=>'s','gstin'=>'s','address'=>'s','state'=>'s',
    'opening_balance'=>'d','opening_balance_type'=>'s','send_sms'=>'i','group_under'=>'s','supplier_group'=>'s','transaction_price'=>'s',
    'credit_allowed'=>'i','credit_days'=>'i','credit_limit'=>'d','maintain_bill_references'=>'i','allow_stock_transfers'=>'i','allow_sales'=>'i',
    'pan'=>'s','dealer_type'=>'s','place_of_supply'=>'s','effective_date'=>'s','tin_no'=>'s','party_type'=>'s','tcs_applicable'=>'i',
    'mail_name'=>'s','mail_address1'=>'s','mail_address2'=>'s','mail_address3'=>'s','mail_address4'=>'s','area'=>'s','pin_code'=>'s',
    'country'=>'s','mail_state'=>'s','city'=>'s','mail_phone'=>'s','mail_mobile'=>'s','bank_name'=>'s','bank_branch'=>'s',
    'bank_ifsc'=>'s','bank_account_name'=>'s','bank_account_no'=>'s','bank_account_type'=>'s','shipping_addresses'=>'s','attachment_path'=>'s'
   ];
   $supplierColumns=array_keys($supplierData);$supplierFieldTypes=implode('',array_map(static fn($column)=>$supplierTypes[$column],$supplierColumns));
   if($id){
    $setSql=implode(',',array_map(static fn($column)=>$column.'=?',$supplierColumns));
    $q=$db->prepare('UPDATE bk_suppliers SET '.$setSql.',updated_at=NOW() WHERE id=? AND user_id=? AND business_id=? AND branch_id=?');
    if(!$q)$error='Supplier update could not be prepared.';
    else{
     $bindValues=array_merge([$supplierFieldTypes.'iiii'],array_values($supplierData),[$id,$uid,$businessId,$branchId]);$bindRefs=[];
     foreach($bindValues as $bindIndex=>&$bindValue)$bindRefs[$bindIndex]=&$bindValue;unset($bindValue);
     call_user_func_array([$q,'bind_param'],$bindRefs);
     if(!$q->execute())$error='Supplier update failed. '.$q->error;else $notice='Supplier updated.';
     $q->close();
    }
   }else{
    $insertColumns=array_merge(['user_id','business_id','branch_id'],$supplierColumns);
    $q=$db->prepare('INSERT INTO bk_suppliers ('.implode(',',$insertColumns).') VALUES ('.implode(',',array_fill(0,count($insertColumns),'?')).')');
    if(!$q)$error='Supplier save could not be prepared.';
    else{
     $bindValues=array_merge(['iii'.$supplierFieldTypes],[$uid,$businessId,$branchId],array_values($supplierData));$bindRefs=[];
     foreach($bindValues as $bindIndex=>&$bindValue)$bindRefs[$bindIndex]=&$bindValue;unset($bindValue);
     call_user_func_array([$q,'bind_param'],$bindRefs);
     if(!$q->execute())$error='Supplier could not be saved. '.$q->error;else $notice='Supplier added.';
     $q->close();
    }
   }
   if(!$error){
    $_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;
    $saveMode=(string)($_POST['save_mode']??'close');
    $target='/suppliers.php?business_id='.$businessId.'&branch_id='.$branchId.'&saved=1';
    if($saveMode==='stay')$target.=$id?'&edit='.$id:'&add=1';
    bk_redirect($target);
   }
  }
 }
}
$show=isset($_GET['add'])||$editId>0||($error!==''&&(string)($_POST['action']??'save')!=='delete');
$bkSupplierGroups=[];
$bkGroupQuery=$db->prepare("SELECT DISTINCT supplier_group FROM bk_suppliers WHERE user_id=? AND business_id=? AND branch_id=? AND supplier_group IS NOT NULL AND supplier_group<>'' ORDER BY supplier_group");
if($bkGroupQuery){$bkGroupQuery->bind_param('iii',$uid,$businessId,$branchId);$bkGroupQuery->execute();$bkGroupRows=$bkGroupQuery->get_result();while($bkGroupRow=$bkGroupRows->fetch_assoc())$bkSupplierGroups[]=(string)$bkGroupRow['supplier_group'];$bkGroupQuery->close();}
$bkCityOptions=['Moradabad','Delhi','Ghaziabad','Noida','Lucknow','Bareilly','Rampur','Sambhal','Amroha','Agra','Kanpur','Meerut','Dehradun','Haridwar','Gurugram','Faridabad','Jaipur','Mumbai','Kolkata','Bengaluru','Chennai','Hyderabad','Pune'];
$cityResult=$db->prepare("SELECT DISTINCT city FROM bk_suppliers WHERE user_id=? AND business_id=? AND branch_id=? AND COALESCE(TRIM(city),'')<>'' ORDER BY city");if($cityResult){$cityResult->bind_param('iii',$uid,$businessId,$branchId);$cityResult->execute();$cityRows=$cityResult->get_result();while($cityRow=$cityRows->fetch_assoc())if(!in_array((string)$cityRow['city'],$bkCityOptions,true))$bkCityOptions[]=(string)$cityRow['city'];$cityResult->close();}
$shippingData=[];$shippingRaw=(string)($editing['shipping_addresses']??'[]');$shippingDecoded=json_decode($shippingRaw,true);if(is_array($shippingDecoded)&&isset($shippingDecoded[0])&&is_array($shippingDecoded[0]))$shippingData=$shippingDecoded[0];
foreach([(string)($_POST['city']??''),(string)($editing['city']??''),(string)($_POST['shipping_city']??''),(string)($shippingData['city']??'')] as $cityValue)if($cityValue!==''&&!in_array($cityValue,$bkCityOptions,true))$bkCityOptions[]=$cityValue;
$hasShipping=!empty($shippingData)||!empty($_POST['shipping_name'])||isset($_POST['shipping_address1']);
$bkSupplierValue=static function(string $key,$fallback='')use($editing):string{
 $value=$_POST[$key]??null;
 if($value===null)$value=$editing[$key]??$fallback;
 return (string)($value??'');
};
$bkSupplierChecked=static function(string $key,bool $default=false)use($editing):bool{
 if(array_key_exists($key,$_POST))return isset($_POST[$key]);
 return isset($editing[$key])?(bool)$editing[$key]:$default;
};
$bkOpeningBalanceDate=(int)date('n')<4?(int)date('Y')-1:(int)date('Y');
$bkOpeningBalanceDateLabel='01/04/'.$bkOpeningBalanceDate;
$q=$db->prepare('SELECT id,supplier_name,contact_person,phone,email,gstin,address,state,opening_balance,short_name FROM bk_suppliers WHERE user_id=? AND business_id=? AND branch_id=? ORDER BY supplier_name,id');
$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$rs=$q->get_result();$rows=[];while($r=$rs->fetch_assoc())$rows[]=$r;$q->close();
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Suppliers | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}
html,body{min-height:100%;margin:0;background:#dceef7;color:#000;font:14px/1.45 Tahoma,"Segoe UI",Arial,sans-serif}
body{min-height:100vh;display:flex;flex-direction:column}
.top{height:58px;flex:0 0 58px;display:flex;align-items:center;padding:0 22px;background:#cfe7f4;border-bottom:1px solid #9fc5da}
.logo{font-size:19px;font-weight:800;color:#111;text-decoration:none}.logo b{color:#176b4b}.right{margin-left:auto;color:#111;text-decoration:none}
.nav{min-height:43px;background:#cfe7f4;border-bottom:1px solid #9fc5da;display:flex;align-items:stretch;flex-wrap:wrap;padding:0 20px;gap:3px;overflow:visible}
.nav>a,.nav>.menu-group>.menu-parent{display:flex;align-items:center;gap:8px;min-height:43px;padding:0 15px;color:#111;text-decoration:none;font-weight:600;border-bottom:2px solid transparent;white-space:nowrap}
.nav>a:hover,.nav>.menu-group>.menu-parent:hover{background:#b9dced;color:#111}
.nav .menu-group{position:relative;display:flex;align-items:stretch}.nav .menu-parent{cursor:pointer}.nav .menu-parent .bi-chevron-down{font-size:10px}
.nav .submenu{display:none;position:absolute;z-index:100;top:100%;left:0;min-width:190px;padding:5px;background:#f7fbfe;border:1px solid #9fc5da;box-shadow:0 8px 20px #14251b20}
.nav .menu-group:hover .submenu,.nav .menu-group:focus-within .submenu{display:block}
.nav .submenu a{display:flex;align-items:center;gap:9px;padding:10px 12px;color:#111;font-size:12px;font-weight:600;text-decoration:none;white-space:nowrap}
.nav .submenu a:hover,.nav .submenu a.active{background:#dceef7;color:#111}
.wrap{flex:1 0 auto;width:100%;max-width:none;min-height:calc(100vh - 101px);margin:0;padding:18px 20px;background:#dceef7}
.head{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:12px 15px;margin:0 0 14px;background:linear-gradient(#fafdff,#d8ebf6);border:1px solid #9fc5da;border-radius:4px;box-shadow:inset 0 1px #fff,0 2px 5px #31576c18}
.head h1{margin:0 0 4px;color:#102b3b;font:700 23px Tahoma,"Segoe UI",Arial,sans-serif}.muted{color:#405968;font-size:13px}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:38px;padding:8px 13px;border:1px solid #8fb9d1;border-radius:4px;font:700 13px Tahoma,"Segoe UI",Arial,sans-serif;text-decoration:none;cursor:pointer}
.primary{background:#cfe7f4;color:#000}.secondary{background:#edf6fb;color:#000}.btn:hover{background:#b9dced;border-color:#5796b8;color:#071d2a}
.panel{width:100%;height:auto;min-height:0;margin-bottom:14px;padding:13px;background:#f7fbfe;color:#111;border:1px solid #9fc5da;border-radius:4px;box-shadow:inset 0 1px #fff,0 1px 2px #254a601c}
#supplierScope{display:grid;grid-template-columns:repeat(2,minmax(220px,320px));gap:14px;align-items:end}
.field{min-width:0;margin:0 0 12px}.field label{display:block;margin:0 0 7px;color:#17384a;font:700 14px Tahoma,"Segoe UI",Arial,sans-serif}
.field input,.field select,.field textarea,#supplierScope select{width:100%;min-height:40px;padding:9px 11px;background:#fff;color:#111;border:1px solid #8fb6ca;border-radius:4px;font:14px Tahoma,"Segoe UI",Arial,sans-serif}
.field textarea{min-height:90px}.field input:focus,.field select:focus,.field textarea:focus,#supplierScope select:focus{outline:2px solid #438eb8;outline-offset:1px}
.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:900px}th,td{text-align:left;padding:10px 9px;border:1px solid #d8e8f1;font-size:12px;overflow-wrap:anywhere}th{background:#c5e2f1;color:#17384a;font-weight:700}td{background:#fff;color:#111}tbody tr:nth-child(even) td{background:#eef7fc}tbody tr:hover td{background:#dceef8}td strong{font-size:13px;color:#000}
.row-actions{display:flex;align-items:center;gap:7px;white-space:nowrap}.row-actions form{display:inline-flex;margin:0}
.row-action{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:34px;padding:6px 9px;border-radius:4px;font:700 12px Tahoma,Arial,sans-serif;text-decoration:none;cursor:pointer}
.edit-action{background:#d9f0df;border:1px solid #83bd91;color:#176b35}.delete-action{background:#fde2e0;border:1px solid #e4a09a;color:#a32620}
.row-action i,body .bi{color:#111!important}.empty{text-align:center;padding:36px 14px;color:#435c69;font-size:14px}
.alert{padding:11px 13px;margin-bottom:12px;background:#eaf5fb;color:#111;border:1px solid #9fc5da;border-radius:4px;font-size:13px}.alert.err{background:#fff1ef;border-color:#e6b8b2;color:#8a2d25}
.form-screen{position:fixed;inset:0;z-index:9999;display:flex;flex-direction:column;width:100vw;height:100vh;height:100dvh;min-height:100vh;min-height:100dvh;overflow:auto;padding:0;background:#dceef7}
.form-screen>div:first-child{width:100%;min-height:70px;flex:0 0 auto;margin:0;padding:13px 22px;display:flex;align-items:center;justify-content:space-between;gap:12px;background:#cfe7f4;border-bottom:1px solid #8fb9d1}
.form-screen>div:first-child h2{margin:0 0 3px;color:#102b3b;font:700 22px Tahoma,"Segoe UI",Arial,sans-serif}.form-screen>div:first-child .muted{color:#29495b;font-size:13px}
.form-screen>section.panel{width:100%;max-width:none;min-height:calc(100dvh - 70px);height:auto;flex:1 0 auto;margin:0;padding:24px clamp(14px,3vw,42px);overflow:visible;background:#eaf5fb;border:0;border-radius:0;box-shadow:none}
.form-screen .form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:5px 22px;width:100%;max-width:1500px;margin:0 auto}
.form-screen .field{margin:0 0 16px}.form-screen .field label{font-size:15px;color:#17384a}
.form-screen .field input,.form-screen .field select,.form-screen .field textarea{min-height:44px;padding:10px 12px;background:#f5fbff;border:1px solid #8fb8ce;border-radius:4px;color:#000;font:15px Tahoma,"Segoe UI",Arial,sans-serif}
.form-screen .field textarea{min-height:110px}.form-screen .span2{grid-column:span 2}
.form-screen .actions{display:flex;align-items:center;gap:10px;padding:8px 0}.form-screen .actions .btn{min-height:42px}
a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible{outline:2px solid #438eb8;outline-offset:2px}
@media(max-width:750px){
 body{display:block}.top{padding:0 13px}.nav{padding:0 7px}.nav>a,.nav>.menu-group>.menu-parent{min-height:40px;padding:0 11px}
 .wrap{min-height:calc(100vh - 58px);padding:10px}.head{align-items:flex-start;padding:10px}.head>div:last-child{width:100%}.head h1{font-size:21px}
 .panel{padding:9px}#supplierScope{grid-template-columns:1fr;gap:8px}
 .tablewrap{overflow:visible}table{min-width:0;width:100%}table thead{display:none}table,tbody,tr,td{display:block;width:100%}
 tbody tr{margin-bottom:12px;padding:8px 12px;background:#fff;border:1px solid #b9d5e4;border-radius:5px}
 td{display:grid;grid-template-columns:minmax(105px,36%) minmax(0,1fr);gap:8px;padding:8px 2px;border:0;border-bottom:1px solid #e1edf3;font-size:13px}
 td:last-child{border-bottom:0}
 td:nth-child(1):before{content:"Supplier"}td:nth-child(2):before{content:"Contact Person"}td:nth-child(3):before{content:"Phone"}td:nth-child(4):before{content:"Email"}td:nth-child(5):before{content:"GSTIN"}td:nth-child(6):before{content:"Address"}td:nth-child(7):before{content:"State"}td:nth-child(8):before{content:"Opening Balance"}td:nth-child(9):before{content:"Actions"}
 td:before{font-size:12px;font-weight:700;color:#17384a}
 .row-actions{flex-wrap:wrap}.row-action{min-height:36px;padding:7px 9px}
 .form-screen>div:first-child{min-height:62px;padding:10px 12px}.form-screen>div:first-child h2{font-size:19px}
 .form-screen>section.panel{min-height:calc(100dvh - 62px);padding:14px}
 .form-screen .form-grid{grid-template-columns:1fr;gap:2px}.form-screen .span2{grid-column:auto}
 .form-screen .field label{font-size:14px}.form-screen .field input,.form-screen .field select,.form-screen .field textarea{font-size:14px;min-height:42px}
 .form-screen .actions{flex-wrap:wrap}.form-screen .actions .btn{flex:1 1 130px}
}
@media print{html,body{background:#fff!important}.top,.nav,.btn,.form-screen{display:none!important}.wrap{padding:0}.panel{box-shadow:none;border:0}}

/* QuickBill-style Supplier Creation window with Basic, Mailing and Bank tabs. */
body.supplier-entry-active{overflow:hidden!important}
body.supplier-entry-active .form-screen{
 position:fixed!important;inset:88px var(--bk-qb-rail,194px) 28px 0!important;
 z-index:6100!important;display:block!important;width:auto!important;height:auto!important;min-height:0!important;
 overflow:hidden!important;padding:8px!important;background:#898989!important;
}
body.supplier-entry-active .supplier-window{
 position:absolute!important;left:8px;top:8px;
 display:flex!important;flex-direction:column!important;width:635px;height:650px;
 min-width:520px!important;min-height:420px!important;
 max-width:calc(100% - 16px)!important;max-height:calc(100% - 16px)!important;
 margin:0!important;overflow:hidden!important;resize:none!important;
 background:#c1dcf8!important;border:1px solid #547fa6!important;
 box-shadow:2px 4px 12px #1115!important;border-radius:2px!important;color:#111!important;
}
.supplier-window .su-titlebar{cursor:move!important;touch-action:none;user-select:none}
.supplier-window .su-titlebar a{cursor:pointer!important;touch-action:manipulation}
.supplier-window .su-resize-handle{position:absolute;z-index:8;touch-action:none;user-select:none}
.supplier-window .su-resize-handle{background:#477eaa20}
.supplier-window .su-resize-n,.supplier-window .su-resize-s{left:12px;right:12px;height:8px;cursor:ns-resize}
.supplier-window .su-resize-n{top:0}.supplier-window .su-resize-s{bottom:0}
.supplier-window .su-resize-e,.supplier-window .su-resize-w{top:12px;bottom:12px;width:8px;cursor:ew-resize}
.supplier-window .su-resize-e{right:0}.supplier-window .su-resize-w{left:0}
.supplier-window .su-resize-ne,.supplier-window .su-resize-nw,
.supplier-window .su-resize-se,.supplier-window .su-resize-sw{width:15px;height:15px;background:#477eaa50}
.supplier-window .su-resize-ne{top:0;right:0;cursor:nesw-resize}
.supplier-window .su-resize-nw{top:0;left:0;cursor:nwse-resize}
.supplier-window .su-resize-se{right:0;bottom:0;cursor:nwse-resize}
.supplier-window .su-resize-sw{left:0;bottom:0;cursor:nesw-resize}
.supplier-window.is-moving{box-shadow:3px 7px 18px #1116!important}
.supplier-window.is-resizing{user-select:none!important}
.supplier-window .su-titlebar{
 height:40px;min-height:40px;display:flex;align-items:center;justify-content:space-between;
 padding:0 10px;background:linear-gradient(180deg,#7db9ec 0%,#3c8ed1 50%,#1768b1 100%);
 border-bottom:1px solid #145b9a;color:#fff;font:700 16px Tahoma,Arial,sans-serif;
}
.supplier-window .su-titlebar>div{display:flex;align-items:center;gap:12px;min-width:0}
.supplier-window .su-titlebar small{font:11px Tahoma,Arial,sans-serif;opacity:.95;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.supplier-window .su-titlebar a{display:flex;align-items:center;justify-content:center;width:25px;height:25px;color:#fff;text-decoration:none}
.supplier-window .su-titlebar a:hover{background:#b43b35;border:1px solid #fff8}
.supplier-window .su-form{display:flex;flex:1;min-height:0;flex-direction:column;margin:0;padding:0}
.supplier-window .su-message{padding:5px 9px;margin:5px 7px 0;border:1px solid #8eaac0;font:11px Tahoma,Arial,sans-serif}
.supplier-window .su-message.error{background:#fff0ed;color:#8b241e;border-color:#d89f99}
.supplier-window .su-message.success{background:#e5f4e7;color:#215d30;border-color:#8cb99a}
.supplier-window .su-workspace{display:grid;grid-template-columns:minmax(0,1fr) 96px;gap:5px;flex:1;min-height:0;padding:5px 5px 0}
.supplier-window .su-main{display:flex;flex-direction:column;min-width:0;min-height:0;border:1px solid #8daecf;background:#c7dffc}
.supplier-window .su-tabs{height:33px;min-height:33px;display:flex;align-items:stretch;gap:2px;padding:3px 4px 0;background:#d7e9fb;border-bottom:1px solid #91b1d0}
.supplier-window .su-tab{min-width:0;padding:5px 10px;border:1px solid transparent;border-bottom:0;background:transparent;color:#183d5c;font:11px Tahoma,Arial,sans-serif;white-space:nowrap}
.supplier-window .su-tab.is-active{background:#f3f8ff;border-color:#91b1d0;color:#102e4b;font-weight:700}
.supplier-window .su-pages{flex:1;min-height:0;overflow:auto;padding:8px;background:#c4dcfa}
.supplier-window .su-page[hidden]{display:none!important}
.supplier-window .su-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px 10px}
.supplier-window .su-span2{grid-column:1/-1}
.supplier-window .su-field{min-width:0;margin:0;display:flex;flex-direction:column;gap:3px}
.supplier-window .su-field>label{display:block;margin:0;color:#163756;font:11px Tahoma,Arial,sans-serif}
.supplier-window .su-field input:not([type=checkbox]),.supplier-window .su-field select{
 width:100%;min-width:0;height:25px;min-height:25px;padding:3px 6px;border:1px solid #83a6c9;
 border-radius:1px;background:#fff;color:#111;font:12px Tahoma,Arial,sans-serif;box-shadow:inset 0 1px 2px #00000012;
}
.supplier-window .su-field input:focus,.supplier-window .su-field select:focus{outline:1px solid #1f6da8;outline-offset:0}
.supplier-window .su-inline{display:flex;align-items:center;gap:6px;min-width:0}
.supplier-window .su-inline>input{flex:1 1 auto;width:10px}
.supplier-window .su-inline>span{font:10px Tahoma,Arial,sans-serif;white-space:nowrap;color:#294762}
.supplier-window .su-balance>input{max-width:145px}
.supplier-window .su-balance>select{width:46px;flex:0 0 46px}
.supplier-window .su-check{display:inline-flex;align-items:center;gap:4px;margin:0;color:#142f4a;font:11px Tahoma,Arial,sans-serif;white-space:nowrap}
.supplier-window .su-check input{width:13px;height:13px;margin:0;accent-color:#286ea9}
.supplier-window .su-check-row{display:flex;align-items:center;gap:10px;flex-wrap:wrap;min-height:26px}
.supplier-window .su-wrap-checks{gap:8px 12px}
.supplier-window .su-mini-field{display:inline-flex;align-items:center;gap:4px;color:#173a5b;font:11px Tahoma,Arial,sans-serif;white-space:nowrap}
.supplier-window .su-mini-field input{width:62px;height:23px;min-height:23px;padding:2px 4px;border:1px solid #83a6c9;background:#fff;font:11px Tahoma,Arial,sans-serif}
.supplier-window .su-group{margin:6px 0 0;padding:7px 8px 8px;border:1px solid #8daecf;min-width:0}
.supplier-window .su-group legend{padding:0 5px;color:#173e61;font:700 11px Tahoma,Arial,sans-serif}
.supplier-window .su-group .su-grid{gap:6px 10px}
.supplier-window .su-side-actions{display:flex;flex-direction:column;gap:4px;padding:0 0 4px}
.supplier-window .su-side-actions button{
 position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;
 width:100%;height:58px;min-height:58px;padding:4px 2px;border:1px solid #8ba9c4;border-radius:2px;
 background:linear-gradient(#f7fbff,#d5e6f7);color:#133e65;font:10px Tahoma,Arial,sans-serif;
}
.supplier-window .su-side-actions button i{font-size:22px;line-height:1;color:#1665a5!important}
.supplier-window .su-side-actions button small{position:absolute;top:2px;left:4px;color:#9b2929;font:700 9px Tahoma,Arial,sans-serif}
.supplier-window .su-side-actions button:hover:not(:disabled){background:linear-gradient(#fff,#b9d8f3);border-color:#4c87b8}
.supplier-window .su-side-actions button:disabled{opacity:.55;cursor:not-allowed}
.supplier-modal-backdrop{position:fixed;inset:0;z-index:12500;background:#0005}.supplier-modal{position:fixed;z-index:12501;top:105px;left:35px;width:645px;height:440px;max-width:calc(100vw - 20px);background:#c6dcf8;border:1px solid #668fb5;box-shadow:2px 4px 10px #0005;font:12px Tahoma,Arial,sans-serif}.supplier-modal[hidden],.supplier-modal-backdrop[hidden]{display:none!important}.supplier-modal-title{height:40px;display:flex;align-items:center;justify-content:space-between;padding:0 7px;background:linear-gradient(#87c4f0,#176eb6);color:#fff;font-size:17px;font-weight:700}.supplier-modal-title button{border:0;background:transparent;color:#fff;font-size:22px;cursor:pointer}.supplier-modal-body{padding:12px 13px}.supplier-selection-search{height:28px;width:100%;margin-bottom:2px;padding:2px 5px;border:1px solid #91afd0;font:12px Tahoma,Arial,sans-serif}.supplier-selection-grid{height:340px;overflow:auto;background:#fff;border:1px solid #9ab3d0}.supplier-selection-grid table{width:100%;min-width:0;border-collapse:collapse;font:12px Tahoma,Arial,sans-serif}.supplier-selection-grid th{height:29px;position:sticky;top:0;background:#d4e5f8;border:1px solid #9db5d0;font-weight:400}.supplier-selection-grid td{height:25px;padding:3px 7px;border:1px solid #e0e8ef}.supplier-selection-grid tbody tr{cursor:pointer}.supplier-selection-grid tbody tr:hover{background:#fff1c8}.supplier-selection-empty{padding:20px;text-align:center;color:#667}.supplier-settings-modal{height:auto;min-height:300px}.supplier-settings-box{min-height:190px;padding:6px 8px;background:#fff;border:1px solid #94aed0}.supplier-settings-box h3{margin:0 -3px 10px;padding:7px 5px;background:#666;color:#fff;font-size:17px;font-weight:400}.supplier-settings-box label{display:flex;align-items:center;justify-content:space-between;max-width:360px;padding:5px 24px;font-size:12px}.supplier-settings-box input{width:14px;height:14px}.supplier-modal-actions{height:70px;display:flex;justify-content:flex-end;align-items:center;gap:8px;padding:6px 12px;border-top:1px solid #9bb7d6}.supplier-modal-actions button{width:90px;height:60px;border:1px solid #8da9c9;background:linear-gradient(#eff6ff,#c8dcf4);font:11px Tahoma,Arial,sans-serif;color:#173f60;cursor:pointer}.supplier-modal-actions i{display:block;font-size:25px;color:#236da7}
@media(max-width:820px){.supplier-modal{top:8px;left:8px;width:calc(100vw - 16px);height:calc(100dvh - 16px);max-width:none;overflow:auto}.supplier-selection-grid{height:calc(100dvh - 165px)}.supplier-settings-modal{height:auto;min-height:250px}}
.supplier-window .su-bottom-actions{
 height:72px;min-height:72px;display:flex;justify-content:flex-end;align-items:center;gap:6px;
 margin:5px 5px 0;padding:5px 8px;border-top:1px solid #85a8c9;background:#c4dcfa;
}
.supplier-window .su-bottom-actions button,.supplier-window .su-bottom-actions a{
 position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;
 min-width:88px;height:60px;padding:4px;border:1px solid #8ba9c4;border-radius:2px;
 background:linear-gradient(#f8fbff,#d8e9f8);color:#153b5e;text-decoration:none;
 font:10px Tahoma,Arial,sans-serif;cursor:pointer;
}
.supplier-window .su-bottom-actions button:hover,.supplier-window .su-bottom-actions a:hover{background:linear-gradient(#fff,#bddaf1);border-color:#4c87b8}
.supplier-window .su-bottom-actions i{font-size:21px;line-height:1;color:#155f9c!important}
.supplier-window .su-bottom-actions small{position:absolute;top:2px;left:4px;color:#a22c2c;font:700 9px Tahoma,Arial,sans-serif}
@media(max-width:820px){
 body.supplier-entry-active .form-screen{inset:0!important;z-index:10000!important;padding:0!important;background:#898989!important}
 body.supplier-entry-active .supplier-window{position:relative!important;left:auto!important;top:auto!important;width:100%!important;height:100dvh!important;max-height:100dvh!important;min-width:0!important;min-height:0!important;border:0!important}
 .supplier-window .su-resize-handle{display:none!important}
 .supplier-window .su-titlebar{height:48px;min-height:48px;padding:0 12px}
 .supplier-window .su-workspace{grid-template-columns:minmax(0,1fr);grid-template-rows:minmax(0,1fr) auto;gap:4px;padding:4px}
 .supplier-window .su-side-actions{flex-direction:row;overflow-x:auto;padding:0 0 2px}
 .supplier-window .su-side-actions button{flex:0 0 72px;height:54px;min-height:54px}
 .supplier-window .su-pages{padding:10px}
 .supplier-window .su-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
 .supplier-window .su-field>label{font-size:12px}
 .supplier-window .su-field input:not([type=checkbox]),.supplier-window .su-field select{height:38px;min-height:38px;font-size:14px;padding:6px 8px}
 .supplier-window .su-check{font-size:12px}
 .supplier-window .su-bottom-actions{height:66px;min-height:66px;gap:5px;margin:0;padding:4px}
 .supplier-window .su-bottom-actions button,.supplier-window .su-bottom-actions a{flex:1;min-width:0;height:56px}
}
@media(max-width:440px){
 .supplier-window .su-grid{grid-template-columns:1fr}
 .supplier-window .su-span2{grid-column:auto}
 .supplier-window .su-tabs{gap:0;padding-left:2px}
 .supplier-window .su-tab{padding:5px 7px;font-size:10px}
 .supplier-window .su-inline{flex-wrap:wrap}
 .supplier-window .su-balance>input{max-width:none}
 .supplier-window .su-wrap-checks{align-items:flex-start;flex-direction:column}
}
</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=3">
</head><body class="<?=$show?'supplier-entry-active':''?>"><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><a class="right" href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></header><?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap"><div class="head"><div><h1>Supplier Master</h1></div><a class="btn primary" href="/suppliers.php?add=1&business_id=<?=$businessId?>&branch_id=<?=$branchId?>"><i class="bi bi-plus-lg"></i> Add Supplier</a></div><section class="panel" style="margin-bottom:15px"><form method="get" id="supplierScope" style="display:grid;grid-template-columns:repeat(2,minmax(220px,320px));gap:14px;align-items:end"><div class="field" style="margin:0"><label>Business</label><select name="business_id" id="scopeBusiness" style="width:100%;padding:11px;border:1px solid #dce4dd;border-radius:5px"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div><div class="field" style="margin:0"><label>Branch</label><select name="branch_id" id="scopeBranch" style="width:100%;padding:11px;border:1px solid #dce4dd;border-radius:5px"><?php foreach($branches as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$branchId?'selected':'')?>><?=bk_e($b['branch_name'])?></option><?php endforeach;?></select></div></form></section>
<?php if($notice):?><div class="alert"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="alert err"><?=bk_e($error)?></div><?php endif;?>
<section class="panel"><?php if(!$rows):?><div class="empty">No suppliers yet. Add your first supplier.</div><?php else:?><div class="tablewrap"><table><thead><tr><th>Supplier Name</th><th>Contact Person</th><th>Phone</th><th>Email</th><th>GSTIN</th><th>Address</th><th>State</th><th>Opening Balance</th><th>Actions</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><strong><?=bk_e($r['supplier_name'])?></strong></td><td><?=bk_e($r['contact_person']?:'—')?></td><td><?=bk_e($r['phone']?:'—')?></td><td><?=bk_e($r['email']?:'—')?></td><td><?=bk_e($r['gstin']?:'—')?></td><td><?=bk_e($r['address']?:'—')?></td><td><?=bk_e($r['state']?:'—')?></td><td>₹<?=number_format((float)$r['opening_balance'],2)?></td><td style="white-space:nowrap"><div class="row-actions"><a class="row-action edit-action" href="/suppliers.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>&edit=<?=(int)$r['id']?>"><i class="bi bi-pencil"></i> Edit</a><form method="post" onsubmit="return confirm('Delete this supplier? Suppliers with purchase history cannot be deleted.')"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="branch_id" value="<?=$branchId?>"><button class="row-action delete-action" type="submit"><i class="bi bi-trash"></i> Delete</button></form></div></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section></main>
<?php if($show):?>
<div class="form-screen">
 <section class="supplier-window" role="dialog" aria-label="Supplier Creation">
  <div class="su-titlebar">
   <div><strong>Supplier Creation</strong><small><?=bk_e($business['business_name'])?> · <?=bk_e($branch['branch_name'])?></small></div>
   <a href="/suppliers.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>" aria-label="Close supplier form" title="Close"><i class="bi bi-x-lg"></i></a>
  </div>
  <form method="post" id="supplierForm" class="su-form" enctype="multipart/form-data">
   <input type="hidden" name="business_id" value="<?=$businessId?>">
   <input type="hidden" name="branch_id" value="<?=$branchId?>">
   <input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>">
   <input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>">
   <?php if($error):?><div class="su-message error"><?=bk_e($error)?></div><?php endif;?>
   <?php if(isset($_GET['saved'])):?><div class="su-message success">Supplier saved successfully.</div><?php endif;?>
   <div class="su-workspace">
    <div class="su-main">
     <div class="su-tabs" role="tablist" aria-label="Supplier details">
      <button type="button" class="su-tab is-active" role="tab" aria-selected="true" aria-controls="supplier-basic" data-supplier-tab="basic">Basic Info</button>
      <button type="button" class="su-tab" role="tab" aria-selected="false" aria-controls="supplier-mailing" data-supplier-tab="mailing">Mailing Details</button>
      <button type="button" class="su-tab" role="tab" aria-selected="false" aria-controls="supplier-bank" data-supplier-tab="bank">Bank Details</button>
      <button type="button" class="su-tab" role="tab" aria-selected="false" aria-controls="supplier-shipping" data-supplier-tab="shipping" id="supplierShippingTab" <?=$hasShipping?'':'hidden'?>>Shipping Address</button>
     </div>
     <div class="su-pages">
      <section class="su-page" id="supplier-basic" data-supplier-panel="basic" role="tabpanel">
       <div class="su-grid">
        <div class="su-field su-span2"><label for="supplierName">Name</label><input id="supplierName" name="supplier_name" required maxlength="180" autocomplete="organization" value="<?=bk_e($bkSupplierValue('supplier_name'))?>"></div>
        <div class="su-field su-span2"><label for="supplierMobile">Mobile Number</label><div class="su-inline"><input id="supplierMobile" name="phone" maxlength="25" inputmode="tel" value="<?=bk_e($bkSupplierValue('phone'))?>"><label class="su-check"><input type="checkbox" name="send_sms" value="1" <?=$bkSupplierChecked('send_sms')?'checked':''?>> Send SMS</label></div></div>
        <div class="su-field su-span2"><label for="supplierShortName">Short Name</label><input id="supplierShortName" name="short_name" maxlength="80" value="<?=bk_e($bkSupplierValue('short_name'))?>"></div>
        <div class="su-field su-span2"><label for="supplierGroupUnder">Group Under</label><select id="supplierGroupUnder" disabled><option value="Sundry Creditors" selected>Sundry Creditors</option></select><input type="hidden" name="group_under" value="Sundry Creditors"></div>
        <div class="su-field su-span2"><label for="supplierGroup">Supplier Group</label><select id="supplierGroup" name="supplier_group"><option value=""></option><?php foreach($bkSupplierGroups as $supplierGroupOption):?><option value="<?=bk_e($supplierGroupOption)?>" <?=($bkSupplierValue('supplier_group')===$supplierGroupOption?'selected':'')?>><?=bk_e($supplierGroupOption)?></option><?php endforeach;?></select></div>
        <div class="su-field su-span2"><label>Opening Balance</label><div class="su-inline su-balance"><input type="number" min="0" step="0.01" name="opening_balance" value="<?=bk_e($bkSupplierValue('opening_balance','0'))?>"><select name="opening_balance_type" aria-label="Opening balance type"><option value="Cr" <?=($bkSupplierValue('opening_balance_type','Cr')==='Cr'?'selected':'')?>>Cr</option><option value="Dr" <?=($bkSupplierValue('opening_balance_type','Cr')==='Dr'?'selected':'')?>>Dr</option></select><span>as on <?=$bkOpeningBalanceDateLabel?></span></div></div>
        <div class="su-field su-span2"><label for="transactionPrice">Transaction Price</label><select id="transactionPrice" name="transaction_price"><option value=""></option><?php foreach(['Cost Price','Retail Price','Last Sold Price'] as $priceOption):?><option value="<?=bk_e($priceOption)?>" <?=($bkSupplierValue('transaction_price')===$priceOption?'selected':'')?>><?=bk_e($priceOption)?></option><?php endforeach;?></select></div>
        <div class="su-field su-span2"><div class="su-check-row">
         <label class="su-check"><input type="checkbox" name="credit_allowed" value="1" <?=$bkSupplierChecked('credit_allowed',true)?'checked':''?>> Credit Allowed</label>
         <label class="su-mini-field">Credit Days <input type="number" min="0" max="3650" name="credit_days" value="<?=bk_e($bkSupplierValue('credit_days','0'))?>"></label>
         <label class="su-mini-field">Credit Limit <input type="number" min="0" step="0.01" name="credit_limit" value="<?=bk_e($bkSupplierValue('credit_limit','0'))?>"></label>
        </div></div>
        <div class="su-field su-span2"><div class="su-check-row su-wrap-checks">
         <label class="su-check"><input type="checkbox" name="maintain_bill_references" value="1" <?=$bkSupplierChecked('maintain_bill_references',true)?'checked':''?>> Maintain Bill Reference(s)</label>
         <label class="su-check"><input type="checkbox" name="allow_stock_transfers" value="1" <?=$bkSupplierChecked('allow_stock_transfers')?'checked':''?>> Allow Stock Transfers</label>
         <label class="su-check"><input type="checkbox" name="allow_sales" value="1" <?=$bkSupplierChecked('allow_sales')?'checked':''?>> Allow Sales</label>
        </div></div>
       </div>
       <fieldset class="su-group">
        <legend>Tax Registration Details</legend>
        <div class="su-grid">
         <div class="su-field"><label for="supplierPan">PAN</label><input id="supplierPan" name="pan" maxlength="10" autocapitalize="characters" value="<?=bk_e($bkSupplierValue('pan'))?>"></div>
         <div class="su-field"><label for="dealerType">Dealer Type</label><select id="dealerType" name="dealer_type"><option value="">Select Dealer Type</option><?php foreach(['Regular','Composition','Unregistered','Consumer','SEZ Customer'] as $dealerOption):?><option value="<?=bk_e($dealerOption)?>" <?=($bkSupplierValue('dealer_type')===$dealerOption?'selected':'')?>><?=bk_e($dealerOption)?></option><?php endforeach;?></select></div>
         <div class="su-field"><label for="supplierState">State</label><select id="supplierState" name="state"><option value="">Select State / UT</option><?php foreach($indianStates as $stateOption):?><option value="<?=bk_e($stateOption)?>" <?=($bkSupplierValue('state')===$stateOption?'selected':'')?>><?=bk_e($stateOption)?></option><?php endforeach;?></select></div>
         <div class="su-field"><label for="placeOfSupply">Place of Supply</label><select id="placeOfSupply" name="place_of_supply"><option value="">Select Place of Supply</option><?php foreach($indianStates as $stateOption):?><option value="<?=bk_e($stateOption)?>" <?=($bkSupplierValue('place_of_supply',$bkSupplierValue('state'))===$stateOption?'selected':'')?>><?=bk_e($stateOption)?></option><?php endforeach;?></select></div>
         <div class="su-field"><label for="supplierGstin">GSTIN</label><input id="supplierGstin" name="gstin" maxlength="15" autocapitalize="characters" value="<?=bk_e($bkSupplierValue('gstin'))?>"></div>
         <div class="su-field"><label for="effectiveDate">Effective Date</label><input id="effectiveDate" type="date" name="effective_date" value="<?=bk_e($bkSupplierValue('effective_date',date('Y-m-d')) )?>"></div>
         <div class="su-field"><label for="supplierTin">TIN No.</label><input id="supplierTin" name="tin_no" maxlength="30" value="<?=bk_e($bkSupplierValue('tin_no'))?>"></div>
         <div class="su-field"><label for="partyType">Party Type</label><select id="partyType" name="party_type"><option value=""></option><option value="Transporter" <?=($bkSupplierValue('party_type')==='Transporter'?'selected':'')?>>Transporter</option></select></div>
         <div class="su-field su-span2"><label class="su-check"><input type="checkbox" name="tcs_applicable" value="1" <?=$bkSupplierChecked('tcs_applicable')?'checked':''?>> Tax Collected at Source (TCS) Applicable</label></div>
        </div>
       </fieldset>
      </section>
      <section class="su-page" id="supplier-mailing" data-supplier-panel="mailing" role="tabpanel" hidden>
       <div class="su-grid">
        <div class="su-field su-span2"><label for="mailName">Name</label><input id="mailName" name="mail_name" maxlength="180" value="<?=bk_e($bkSupplierValue('mail_name',$editing['contact_person']??$bkSupplierValue('supplier_name')))?>"></div>
        <div class="su-field su-span2"><label for="mailAddress1">Address</label><input id="mailAddress1" name="mail_address1" maxlength="255" value="<?=bk_e($bkSupplierValue('mail_address1',$editing['address']??''))?>"></div>
        <div class="su-field su-span2"><label for="mailAddress2">Address Line 2</label><input id="mailAddress2" name="mail_address2" maxlength="255" value="<?=bk_e($bkSupplierValue('mail_address2'))?>"></div>
        <div class="su-field su-span2"><label for="mailAddress3">Address Line 3</label><input id="mailAddress3" name="mail_address3" maxlength="255" value="<?=bk_e($bkSupplierValue('mail_address3'))?>"></div>
        <div class="su-field su-span2"><label for="mailAddress4">Address Line 4</label><input id="mailAddress4" name="mail_address4" maxlength="255" value="<?=bk_e($bkSupplierValue('mail_address4'))?>"></div>
        <div class="su-field"><label for="supplierArea">Area</label><input id="supplierArea" name="area" maxlength="120" value="<?=bk_e($bkSupplierValue('area'))?>"></div>
        <div class="su-field"><label for="supplierPin">Pin</label><input id="supplierPin" name="pin_code" maxlength="6" inputmode="numeric" value="<?=bk_e($bkSupplierValue('pin_code'))?>"></div>
        <div class="su-field"><label for="supplierCountry">Country</label><select id="supplierCountry" name="country"><option value="India" <?=($bkSupplierValue('country','India')==='India'?'selected':'')?>>India</option><option value="Other" <?=($bkSupplierValue('country')==='Other'?'selected':'')?>>Other</option></select></div>
        <div class="su-field"><label for="mailState">State</label><select id="mailState" name="mail_state"><option value="">Select State / UT</option><?php foreach($indianStates as $stateOption):?><option value="<?=bk_e($stateOption)?>" <?=($bkSupplierValue('mail_state',$bkSupplierValue('state'))===$stateOption?'selected':'')?>><?=bk_e($stateOption)?></option><?php endforeach;?></select></div>
        <div class="su-field"><label for="supplierCity">City</label><select id="supplierCity" name="city"><option value=""></option><?php foreach($bkCityOptions as $cityOption):?><option value="<?=bk_e($cityOption)?>" <?=($bkSupplierValue('city')===$cityOption?'selected':'')?>><?=bk_e($cityOption)?></option><?php endforeach;?></select></div>
        <div class="su-field"><label for="mailPhone">Phone</label><input id="mailPhone" name="mail_phone" maxlength="25" inputmode="tel" value="<?=bk_e($bkSupplierValue('mail_phone'))?>"></div>
        <div class="su-field"><label for="mailMobile">Mobile</label><input id="mailMobile" name="mail_mobile" maxlength="25" inputmode="tel" value="<?=bk_e($bkSupplierValue('mail_mobile',$bkSupplierValue('phone')))?>"></div>
        <div class="su-field su-span2"><label for="supplierEmail">Email</label><input id="supplierEmail" type="email" name="email" maxlength="190" value="<?=bk_e($bkSupplierValue('email'))?>"></div>
       </div>
      </section>
      <section class="su-page" id="supplier-bank" data-supplier-panel="bank" role="tabpanel" hidden>
       <div class="su-grid">
        <div class="su-field"><label for="bankName">Bank Name</label><input id="bankName" name="bank_name" maxlength="120" value="<?=bk_e($bkSupplierValue('bank_name'))?>"></div>
        <div class="su-field"><label for="bankBranch">Branch Name</label><input id="bankBranch" name="bank_branch" maxlength="120" value="<?=bk_e($bkSupplierValue('bank_branch'))?>"></div>
        <div class="su-field"><label for="bankIfsc">IFSC Code</label><input id="bankIfsc" name="bank_ifsc" maxlength="11" autocapitalize="characters" value="<?=bk_e($bkSupplierValue('bank_ifsc'))?>"></div>
        <div class="su-field"><label for="bankAccountName">Account Name</label><input id="bankAccountName" name="bank_account_name" maxlength="180" value="<?=bk_e($bkSupplierValue('bank_account_name'))?>"></div>
        <div class="su-field"><label for="bankAccountNo">Account No.</label><input id="bankAccountNo" name="bank_account_no" maxlength="40" value="<?=bk_e($bkSupplierValue('bank_account_no'))?>"></div>
        <div class="su-field"><label for="bankAccountType">Account Type</label><select id="bankAccountType" name="bank_account_type"><option value="">Select Account Type</option><?php foreach(['Current','Savings','Cash Credit','Overdraft','Other'] as $accountOption):?><option value="<?=bk_e($accountOption)?>" <?=($bkSupplierValue('bank_account_type')===$accountOption?'selected':'')?>><?=bk_e($accountOption)?></option><?php endforeach;?></select></div>
       </div>
      </section>
      <section class="su-page" id="supplier-shipping" data-supplier-panel="shipping" role="tabpanel" hidden>
       <div class="su-grid">
        <div class="su-field su-span2"><label for="shippingName">Name</label><input id="shippingName" name="shipping_name" maxlength="180" value="<?=bk_e((string)($_POST['shipping_name']??($shippingData['name']??'')))?>"></div>
        <div class="su-field su-span2"><label for="shippingAddress1">Address</label><input id="shippingAddress1" name="shipping_address1" maxlength="255" value="<?=bk_e((string)($_POST['shipping_address1']??($shippingData['address1']??'')))?>"></div>
        <div class="su-field su-span2"><label>Address Line 2</label><input name="shipping_address2" maxlength="255" value="<?=bk_e((string)($_POST['shipping_address2']??($shippingData['address2']??'')))?>"></div>
        <div class="su-field su-span2"><label>Address Line 3</label><input name="shipping_address3" maxlength="255" value="<?=bk_e((string)($_POST['shipping_address3']??($shippingData['address3']??'')))?>"></div>
        <div class="su-field su-span2"><label>Address Line 4</label><input name="shipping_address4" maxlength="255" value="<?=bk_e((string)($_POST['shipping_address4']??($shippingData['address4']??'')))?>"></div>
        <div class="su-field"><label for="shippingArea">Area</label><input id="shippingArea" name="shipping_area" maxlength="120" value="<?=bk_e((string)($_POST['shipping_area']??($shippingData['area']??'')))?>"></div>
        <div class="su-field"><label for="shippingPin">Pin</label><input id="shippingPin" name="shipping_pin" maxlength="6" value="<?=bk_e((string)($_POST['shipping_pin']??($shippingData['pin']??'')))?>"></div>
        <div class="su-field"><label for="shippingCountry">Country</label><select id="shippingCountry" name="shipping_country"><option value="India" <?=((string)($_POST['shipping_country']??($shippingData['country']??'India'))==='India'?'selected':'')?>>India</option><option value="Other" <?=((string)($_POST['shipping_country']??($shippingData['country']??''))==='Other'?'selected':'')?>>Other</option></select></div>
        <div class="su-field"><label for="shippingState">State</label><select id="shippingState" name="shipping_state"><option value=""></option><?php foreach($indianStates as $stateOption):?><option value="<?=bk_e($stateOption)?>" <?=((string)($_POST['shipping_state']??($shippingData['state']??''))===$stateOption?'selected':'')?>><?=bk_e($stateOption)?></option><?php endforeach;?></select></div>
        <div class="su-field"><label for="shippingCity">City</label><select id="shippingCity" name="shipping_city"><option value=""></option><?php foreach($bkCityOptions as $cityOption):?><option value="<?=bk_e($cityOption)?>" <?=((string)($_POST['shipping_city']??($shippingData['city']??''))===$cityOption?'selected':'')?>><?=bk_e($cityOption)?></option><?php endforeach;?></select></div>
        <div class="su-field"><label>Phone / Mobile</label><div class="su-inline"><input name="shipping_phone" aria-label="Shipping Phone" value="<?=bk_e((string)($_POST['shipping_phone']??($shippingData['phone']??'')))?>"><input name="shipping_mobile" aria-label="Shipping Mobile" value="<?=bk_e((string)($_POST['shipping_mobile']??($shippingData['mobile']??'')))?>"></div></div>
        <div class="su-field"><label for="shippingEmail">Email</label><input id="shippingEmail" type="email" name="shipping_email" value="<?=bk_e((string)($_POST['shipping_email']??($shippingData['email']??'')))?>"></div>
       </div>
      </section>
     </div>
    </div>
    <aside class="su-side-actions" aria-label="Supplier actions">
     <button type="button" id="supplierSettings"><i class="bi bi-tools"></i><span>Settings</span><small>F12</small></button>
     <button type="button" id="supplierEditFocus" title="Edit Supplier"><i class="bi bi-pencil-fill"></i><span>Edit</span><small>F2</small></button>
     <button type="button" id="supplierAddAddress"><i class="bi bi-plus-circle-fill"></i><span>Add Address</span></button>
     <button type="button" id="supplierAttach"><i class="bi bi-paperclip"></i><span>Attach</span></button><input type="file" id="supplierAttachment" name="supplier_attachment" accept=".pdf,.jpg,.jpeg,.png,.webp" hidden>
    </aside>
   </div>
   <div class="su-bottom-actions">
    <button type="submit" class="su-action-save" id="supplierSaveStay" name="save_mode" value="stay"><small>F10</small><i class="bi bi-floppy-fill"></i><span>Save</span></button>
    <button type="submit" class="su-action-save" name="save_mode" value="close"><i class="bi bi-floppy"></i><i class="bi bi-box-arrow-right"></i><span>Save and Close</span></button>
    <button type="reset" class="su-action-clear"><i class="bi bi-x-lg"></i><span>Clear</span></button>
    <a class="su-action-exit" href="/suppliers.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><i class="bi bi-door-open-fill"></i><span>Exit</span></a>
   </div>
  </form>
  <div class="su-resize-handle su-resize-n" data-resize="n" aria-hidden="true"></div>
  <div class="su-resize-handle su-resize-s" data-resize="s" aria-hidden="true"></div>
  <div class="su-resize-handle su-resize-e" data-resize="e" aria-hidden="true"></div>
  <div class="su-resize-handle su-resize-w" data-resize="w" aria-hidden="true"></div>
  <div class="su-resize-handle su-resize-ne" data-resize="ne" aria-hidden="true"></div>
  <div class="su-resize-handle su-resize-nw" data-resize="nw" aria-hidden="true"></div>
  <div class="su-resize-handle su-resize-se" data-resize="se" aria-hidden="true"></div>
  <div class="su-resize-handle su-resize-sw" data-resize="sw" aria-hidden="true"></div>
 </section>
</div><?php endif;?>
<div class="supplier-modal-backdrop" id="supplierSelectionBackdrop" hidden></div>
<section class="supplier-modal" id="supplierSelection" aria-label="Supplier Selection" hidden>
 <div class="supplier-modal-title"><span>Supplier Selection</span><button type="button" data-supplier-modal-close="selection">×</button></div>
 <div class="supplier-modal-body"><input type="search" id="supplierSelectionSearch" class="supplier-selection-search" autocomplete="off" aria-label="Search Supplier"><div class="supplier-selection-grid"><table><thead><tr><th>Name</th><th>Mobile No</th><th>GST No</th><th>Short Name</th></tr></thead><tbody id="supplierSelectionRows">
  <?php foreach($rows as $row):?><tr data-search="<?=bk_e(strtolower((string)$row['supplier_name'].' '.(string)$row['phone'].' '.(string)$row['gstin'].' '.(string)$row['short_name']))?>" data-href="/suppliers.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>&amp;edit=<?=(int)$row['id']?>"><td><?=bk_e($row['supplier_name'])?></td><td><?=bk_e((string)$row['phone'])?></td><td><?=bk_e((string)$row['gstin'])?></td><td><?=bk_e((string)$row['short_name'])?></td></tr><?php endforeach;?>
 </tbody></table><?php if(!$rows):?><div class="supplier-selection-empty">No suppliers found.</div><?php endif;?></div></div>
</section>
<div class="supplier-modal-backdrop" id="supplierSettingsBackdrop" hidden></div>
<section class="supplier-modal supplier-settings-modal" id="supplierSettingsDialog" aria-label="System Configuration" hidden>
 <div class="supplier-modal-title"><span>System Configuration</span><button type="button" data-supplier-modal-close="settings">×</button></div>
 <form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="branch_id" value="<?=$branchId?>">
  <div class="supplier-modal-body"><div class="supplier-settings-box"><h3>Supplier</h3><label><span>Items Link Applicable</span><input type="checkbox" name="items_link_applicable" value="1" <?=!empty($supplierSettings['items_link_applicable'])?'checked':''?>></label></div></div>
  <div class="supplier-modal-actions"><button type="submit" name="save_supplier_settings" value="1"><i class="bi bi-floppy-fill"></i>Save [F10]</button><button type="button" data-supplier-modal-close="settings"><i class="bi bi-door-open-fill"></i>Exit</button></div>
 </form>
</section>
<script>
(function(){
 const form=document.getElementById('supplierForm');
 const selection=document.getElementById('supplierSelection'),selectionBackdrop=document.getElementById('supplierSelectionBackdrop');
 const settings=document.getElementById('supplierSettingsDialog'),settingsBackdrop=document.getElementById('supplierSettingsBackdrop');
 const search=document.getElementById('supplierSelectionSearch'),selectionRows=[...document.querySelectorAll('#supplierSelectionRows tr')];
 function openModal(which){if(which==='settings'){settings.hidden=false;settingsBackdrop.hidden=false;}else{selection.hidden=false;selectionBackdrop.hidden=false;search?.focus();}}
 function closeModal(which){if(which==='settings'){settings.hidden=true;settingsBackdrop.hidden=true;}else{selection.hidden=true;selectionBackdrop.hidden=true;}}
 document.querySelectorAll('[data-supplier-modal-close]').forEach(button=>button.addEventListener('click',()=>closeModal(button.dataset.supplierModalClose)));
 search?.addEventListener('input',()=>{const q=search.value.toLowerCase();selectionRows.forEach(row=>row.hidden=!row.dataset.search.includes(q));});
 selectionRows.forEach(row=>row.addEventListener('click',()=>{selectionRows.forEach(item=>item.style.background='');row.style.background='#ffe5a0';}));
 selectionRows.forEach(row=>row.addEventListener('dblclick',()=>location.href=row.dataset.href));
 if(<?=json_encode(isset($_GET['select']))?>)openModal('selection');if(<?=json_encode(isset($_GET['settings']))?>)openModal('settings');
 if(!form)return;
 const tabs=Array.from(form.querySelectorAll('[data-supplier-tab]'));
 const panels=Array.from(form.querySelectorAll('[data-supplier-panel]'));
 function openTab(key){
  tabs.forEach(tab=>{const active=tab.dataset.supplierTab===key;tab.classList.toggle('is-active',active);tab.setAttribute('aria-selected',active?'true':'false');});
  panels.forEach(panel=>{panel.hidden=panel.dataset.supplierPanel!==key;});
 }
 tabs.forEach(tab=>tab.addEventListener('click',()=>openTab(tab.dataset.supplierTab)));
 const addAddress=document.getElementById('supplierAddAddress');
 if(addAddress)addAddress.addEventListener('click',()=>{const shippingTab=document.getElementById('supplierShippingTab');if(shippingTab)shippingTab.hidden=false;openTab('shipping');form.querySelector('#shippingName')?.focus();});
 const editFocus=document.getElementById('supplierEditFocus');
 if(editFocus)editFocus.addEventListener('click',()=>openModal('selection'));
 const settingsButton=document.getElementById('supplierSettings');if(settingsButton)settingsButton.addEventListener('click',()=>openModal('settings'));
 const attachButton=document.getElementById('supplierAttach'),attachInput=document.getElementById('supplierAttachment'),nameInput=document.getElementById('supplierName');
 if(attachButton&&attachInput)attachButton.addEventListener('click',()=>{if(!nameInput.value.trim()){alert('Name Cannot be blank');nameInput.focus();return;}attachInput.click();});
 if(attachInput)attachInput.addEventListener('change',()=>{if(attachInput.files&&attachInput.files[0])attachButton.querySelector('span').textContent=attachInput.files[0].name;});
 const clearButton=form.querySelector('button[type="reset"]');
 if(clearButton)clearButton.addEventListener('click',()=>{window.setTimeout(()=>{openTab('basic');form.querySelector('#supplierName')?.focus();},0);});
 const saveButton=document.getElementById('supplierSaveStay');
 document.addEventListener('keydown',function(event){
  if(event.altKey||event.ctrlKey||event.metaKey)return;
  if(event.key==='F10'){event.preventDefault();if(!settings.hidden){settings.querySelector('button[name=save_supplier_settings]')?.click();}else form.requestSubmit(saveButton);}
  else if(event.key==='F2'){event.preventDefault();openModal('selection');}
  else if(event.key==='F12'){event.preventDefault();openModal('settings');}
  else if(event.key==='Escape'){if(!settings.hidden)closeModal('settings');else if(!selection.hidden)closeModal('selection');}
  else if(event.key==='Enter'&&selection&&!selection.hidden&&event.target===search){const visible=selectionRows.filter(row=>!row.hidden);if(visible.length)location.href=visible[0].dataset.href;}
 });
 const state=document.getElementById('supplierState'),place=document.getElementById('placeOfSupply');
 if(state&&place)state.addEventListener('change',()=>{if(!place.value)place.value=state.value;});

 // Desktop window manager: drag from title bar and resize from all eight edges.
 const win=form.closest('.supplier-window'),surface=win?.parentElement,title=win?.querySelector('.su-titlebar');
 const desktop=()=>window.matchMedia('(min-width:821px)').matches;
 if(win&&surface&&title&&desktop()){
  const clamp=(v,min,max)=>Math.max(min,Math.min(max,v));
  title.addEventListener('pointerdown',function(event){
   if(!desktop()||event.button!==0||event.target.closest('a,button,input,select,textarea'))return;
   const rect=win.getBoundingClientRect(),area=surface.getBoundingClientRect();
   const origin={x:event.clientX,y:event.clientY,left:win.offsetLeft,top:win.offsetTop};
   title.setPointerCapture(event.pointerId);win.classList.add('is-moving');
   const move=e=>{
    const maxLeft=Math.max(0,area.width-win.offsetWidth),maxTop=Math.max(0,area.height-win.offsetHeight);
    win.style.left=clamp(origin.left+e.clientX-origin.x,0,maxLeft)+'px';
    win.style.top=clamp(origin.top+e.clientY-origin.y,0,maxTop)+'px';
   };
   const stop=()=>{win.classList.remove('is-moving');title.removeEventListener('pointermove',move);title.removeEventListener('pointerup',stop);title.removeEventListener('pointercancel',stop);};
   title.addEventListener('pointermove',move);title.addEventListener('pointerup',stop);title.addEventListener('pointercancel',stop);
   event.preventDefault();
  });
  win.querySelectorAll('[data-resize]').forEach(handle=>{
   handle.addEventListener('pointerdown',function(event){
    if(!desktop()||event.button!==0)return;
    const rect=win.getBoundingClientRect(),area=surface.getBoundingClientRect(),direction=handle.dataset.resize;
    const origin={x:event.clientX,y:event.clientY,left:win.offsetLeft,top:win.offsetTop,width:win.offsetWidth,height:win.offsetHeight};
    handle.setPointerCapture(event.pointerId);win.classList.add('is-resizing');
    const move=e=>{
     const dx=e.clientX-origin.x,dy=e.clientY-origin.y;
     let left=origin.left,top=origin.top,width=origin.width,height=origin.height;
     if(direction.includes('e'))width=origin.width+dx;
     if(direction.includes('s'))height=origin.height+dy;
     if(direction.includes('w')){width=origin.width-dx;left=origin.left+dx;}
     if(direction.includes('n')){height=origin.height-dy;top=origin.top+dy;}
     const minWidth=520,minHeight=420;
     width=Math.max(minWidth,width);height=Math.max(minHeight,height);
     if(direction.includes('w'))left=origin.left+origin.width-width;
     if(direction.includes('n'))top=origin.top+origin.height-height;
     width=Math.min(width,area.width-Math.max(0,left));height=Math.min(height,area.height-Math.max(0,top));
     left=clamp(left,0,Math.max(0,area.width-width));top=clamp(top,0,Math.max(0,area.height-height));
     win.style.left=left+'px';win.style.top=top+'px';win.style.width=width+'px';win.style.height=height+'px';
    };
    const stop=()=>{win.classList.remove('is-resizing');handle.removeEventListener('pointermove',move);handle.removeEventListener('pointerup',stop);handle.removeEventListener('pointercancel',stop);};
    handle.addEventListener('pointermove',move);handle.addEventListener('pointerup',stop);handle.addEventListener('pointercancel',stop);
    event.preventDefault();event.stopPropagation();
   });
  });
 }
})();
</script>
<script>(function(){const b=document.getElementById("supplierBusiness"),br=document.getElementById("supplierBranch"),bh=document.getElementById("supplierBusinessId"),rh=document.getElementById("supplierBranchId");if(b&&br){b.addEventListener("change",function(){const u=new URL(window.location.href);u.searchParams.set("add","1");u.searchParams.set("business_id",this.value);u.searchParams.delete("branch_id");window.location.href=u.toString();});br.addEventListener("change",function(){if(rh)rh.value=this.value;});if(bh)bh.value=b.value;if(rh)rh.value=br.value;}const sb=document.getElementById("scopeBusiness"),sr=document.getElementById("scopeBranch"),sf=document.getElementById("supplierScope");if(sb&&sf)sb.addEventListener("change",function(){const u=new URL(window.location.href);u.searchParams.set("business_id",this.value);u.searchParams.delete("branch_id");u.searchParams.delete("add");u.searchParams.delete("edit");window.location.href=u.toString();});if(sr&&sf)sr.addEventListener("change",function(){sf.submit();});})();</script><script src="/includes/analytics.js" defer></script>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
  <script src="/assets/js/mobile-cards.js?v=1" defer></script>
</body></html>