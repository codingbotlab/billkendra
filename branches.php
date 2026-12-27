<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();
require_once __DIR__.'/includes/subscriptions.php';bk_subscription_schema($db);

/* Add-only migration keeps existing branch records and their legacy links intact. */
$defs=[
'short_name'=>"VARCHAR(80) DEFAULT NULL",'send_sms'=>"TINYINT(1) NOT NULL DEFAULT 0",
'group_under'=>"VARCHAR(100) NOT NULL DEFAULT 'Branch / Divisions'",'customer_group'=>"VARCHAR(120) DEFAULT NULL",
'opening_balance'=>"DECIMAL(14,2) NOT NULL DEFAULT 0",'opening_balance_type'=>"VARCHAR(2) NOT NULL DEFAULT 'Dr'",
'transaction_restrictions'=>"TINYINT(1) NOT NULL DEFAULT 0",'transfer_in_from_this_location'=>"TINYINT(1) NOT NULL DEFAULT 1",
'transfer_out_to_this_location'=>"TINYINT(1) NOT NULL DEFAULT 1",'pan'=>"VARCHAR(10) DEFAULT NULL",
'dealer_type'=>"VARCHAR(60) DEFAULT NULL",'place_of_supply'=>"VARCHAR(100) DEFAULT NULL",'effective_date'=>"DATE DEFAULT NULL",
'tin_no'=>"VARCHAR(30) DEFAULT NULL",'tcs_applicable'=>"TINYINT(1) NOT NULL DEFAULT 0",
'mail_name'=>"VARCHAR(180) DEFAULT NULL",'mail_address1'=>"VARCHAR(255) DEFAULT NULL",'mail_address2'=>"VARCHAR(255) DEFAULT NULL",
'mail_address3'=>"VARCHAR(255) DEFAULT NULL",'area'=>"VARCHAR(120) DEFAULT NULL",'pin_code'=>"VARCHAR(12) DEFAULT NULL",
'country'=>"VARCHAR(80) NOT NULL DEFAULT 'India'",'mail_state'=>"VARCHAR(100) DEFAULT NULL",'city'=>"VARCHAR(120) DEFAULT NULL",
'mail_phone'=>"VARCHAR(25) DEFAULT NULL",'mail_mobile'=>"VARCHAR(25) DEFAULT NULL",'bank_name'=>"VARCHAR(120) DEFAULT NULL",
'bank_branch'=>"VARCHAR(120) DEFAULT NULL",'bank_ies_code'=>"VARCHAR(25) DEFAULT NULL",
'bank_account_name'=>"VARCHAR(180) DEFAULT NULL",'bank_account_no'=>"VARCHAR(50) DEFAULT NULL",
'bank_account_type'=>"VARCHAR(40) DEFAULT NULL",'attachment_path'=>"VARCHAR(255) DEFAULT NULL"
];
$existing=[];$colResult=$db->query('SHOW COLUMNS FROM bk_branches');
if(!$colResult){http_response_code(500);exit('Branch/Store fields could not be checked.');}
while($col=$colResult->fetch_assoc())$existing[(string)$col['Field']]=true;
$adds=[];foreach($defs as $col=>$definition)if(!isset($existing[$col]))$adds[]='ADD COLUMN '.$col.' '.$definition;
if($adds&&!$db->query('ALTER TABLE bk_branches '.implode(', ',$adds))&&(int)$db->errno!==1060){http_response_code(500);exit('Branch/Store form upgrade failed.');}

$db->query("CREATE TABLE IF NOT EXISTS bk_branch_settings(
 user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,
 items_link_applicable TINYINT(1) NOT NULL DEFAULT 0,
 updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,business_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY id');
$q->bind_param('i',$uid);$q->execute();$rs=$q->get_result();while($r=$rs->fetch_assoc())$businesses[]=$r;$q->close();
if(!$businesses)bk_redirect('/onboarding.php');
$owned=[];foreach($businesses as $b)$owned[(int)$b['id']]=(string)$b['business_name'];
$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);
if(!isset($owned[$businessId]))$businessId=(int)$businesses[0]['id'];
$_SESSION['bk_business_id']=$businessId;$businessName=$owned[$businessId];

$states=['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry'];
$error=isset($_GET['attachment_error'])?'Branch/Store saved, but its attachment could not be stored.':'';
$notice=isset($_GET['saved'])?'Branch/Store saved successfully.':(isset($_GET['saved_settings'])?'Branch settings saved.':(isset($_GET['deleted'])?'Branch/Store deleted successfully.':''));
$editId=(int)($_GET['edit']??0);$editing=null;
if($editId>0){
 $q=$db->prepare('SELECT * FROM bk_branches WHERE id=? AND user_id=? AND business_id=? LIMIT 1');
 $q->bind_param('iii',$editId,$uid,$businessId);$q->execute();$editing=$q->get_result()->fetch_assoc();$q->close();
 if(!$editing){$editId=0;$error='Branch/Store record not found in this business.';}
}
$settings=['items_link_applicable'=>0];
$q=$db->prepare('SELECT items_link_applicable FROM bk_branch_settings WHERE user_id=? AND business_id=?');
if($q){$q->bind_param('ii',$uid,$businessId);$q->execute();$r=$q->get_result()->fetch_assoc();$q->close();if($r)$settings=array_merge($settings,$r);}

if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['save_branch_settings'])){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $items=isset($_POST['items_link_applicable'])?1:0;
 $q=$db->prepare('INSERT INTO bk_branch_settings(user_id,business_id,items_link_applicable) VALUES(?,?,?) ON DUPLICATE KEY UPDATE items_link_applicable=VALUES(items_link_applicable)');
 if(!$q)$error='Branch settings could not be saved.';
 else{$q->bind_param('iii',$uid,$businessId,$items);if($q->execute()){$q->close();bk_redirect('/branches.php?add=1&business_id='.$businessId.'&saved_settings=1');}$error='Branch settings could not be saved.';$q->close();}
}
if($_SERVER['REQUEST_METHOD']==='POST'&&!isset($_POST['save_branch_settings'])){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $action=(string)($_POST['action']??'save');
 if($action==='delete'){
  $deleteId=(int)($_POST['id']??0);$targetBusiness=(int)($_POST['business_id']??0);
  if(!isset($owned[$targetBusiness]))$error='Invalid business.';
  else{
   $linked=0;
   foreach(['bk_customers','bk_credit_customers','bk_suppliers','bk_purchases','bk_sales','bk_expenses','bk_staff'] as $table){
    $check=$db->prepare("SELECT COUNT(*) AS n FROM {$table} WHERE branch_id=? AND user_id=? AND business_id=?");
    if($check){$check->bind_param('iii',$deleteId,$uid,$targetBusiness);$check->execute();$linked+=(int)($check->get_result()->fetch_assoc()['n']??0);$check->close();}
   }
   if($linked)$error='Branch has linked suppliers, transactions, expenses or staff. Move or remove linked records first.';
   else{$q=$db->prepare('DELETE FROM bk_branches WHERE id=? AND user_id=? AND business_id=?');$q->bind_param('iii',$deleteId,$uid,$targetBusiness);if($q->execute()&&$q->affected_rows){$q->close();bk_redirect('/branches.php?business_id='.$targetBusiness.'&deleted=1');}$error='Branch/Store could not be deleted.';$q->close();}
  }
 }else{
  $id=(int)($_POST['id']??0);$targetBusiness=(int)($_POST['business_id']??0);
  $name=trim((string)($_POST['branch_name']??''));$mobile=trim((string)($_POST['mobile_number']??''));$short=trim((string)($_POST['short_name']??''));
  $customerGroup=trim((string)($_POST['customer_group']??''));$opening=max(0,(float)($_POST['opening_balance']??0));
  $balanceType=((string)($_POST['opening_balance_type']??'Dr'))==='Cr'?'Cr':'Dr';
  $restrictions=isset($_POST['transaction_restrictions'])?1:0;
  $transferIn=$restrictions?(isset($_POST['transfer_in_from_this_location'])?1:0):1;
  $transferOut=$restrictions?(isset($_POST['transfer_out_to_this_location'])?1:0):1;
  $pan=strtoupper(trim((string)($_POST['pan']??'')));$dealer=trim((string)($_POST['dealer_type']??''));
  $state=trim((string)($_POST['state']??''));$place=trim((string)($_POST['place_of_supply']??''));
  $gstin=strtoupper(trim((string)($_POST['gstin']??'')));$effective=trim((string)($_POST['effective_date']??date('Y-m-d')));
  $tin=trim((string)($_POST['tin_no']??''));$tcs=isset($_POST['tcs_applicable'])?1:0;
  $mailName=trim((string)($_POST['mail_name']??''));if($mailName==='')$mailName=$name;
  $addr1=trim((string)($_POST['mail_address1']??''));$addr2=trim((string)($_POST['mail_address2']??''));$addr3=trim((string)($_POST['mail_address3']??''));
  $area=trim((string)($_POST['area']??''));$pin=trim((string)($_POST['pin_code']??''));$country=trim((string)($_POST['country']??'India'));if($country==='')$country='India';
  $mailState=trim((string)($_POST['mail_state']??''));$city=trim((string)($_POST['city']??''));
  $mailPhone=trim((string)($_POST['mail_phone']??''));$mailMobile=trim((string)($_POST['mail_mobile']??''));$email=trim((string)($_POST['email']??''));
  $bank=trim((string)($_POST['bank_name']??''));$bankBranch=trim((string)($_POST['bank_branch']??''));
  $ies=strtoupper(trim((string)($_POST['bank_ies_code']??'')));$accountName=trim((string)($_POST['bank_account_name']??''));
  $accountNo=trim((string)($_POST['bank_account_no']??''));$accountType=trim((string)($_POST['bank_account_type']??''));
  $address=implode(', ',array_values(array_filter([$addr1,$addr2,$addr3],static fn($v)=>$v!=='')));
  $attachmentPath=(string)($editing['attachment_path']??'');$uploadTemp='';$uploadExt='';
  if(isset($_FILES['branch_attachment'])&&(int)($_FILES['branch_attachment']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
   if((int)$_FILES['branch_attachment']['error']!==UPLOAD_ERR_OK)$error='Branch attachment upload failed.';
   elseif((int)$_FILES['branch_attachment']['size']>5*1024*1024)$error='Attachment must be 5 MB or smaller.';
   else{$uploadTemp=(string)$_FILES['branch_attachment']['tmp_name'];$finfo=new finfo(FILEINFO_MIME_TYPE);$mime=(string)$finfo->file($uploadTemp);$uploadExt=match($mime){'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp',default=>''};if($uploadExt==='')$error='Attach a PDF, JPG, PNG or WebP file.';}
  }
  if($error===''){
   if(!isset($owned[$targetBusiness]))$error='Please select a valid business.';
   elseif($name==='')$error='Name is required.';
   elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))$error='Enter a valid email address.';
   elseif($gstin!==''&&!preg_match('/^[0-9A-Z]{15}$/',$gstin))$error='GSTIN must contain 15 letters/numbers.';
   elseif($pan!==''&&!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/',$pan))$error='Enter a valid PAN number.';
   elseif($pin!==''&&!preg_match('/^[0-9]{6}$/',$pin))$error='PIN code must contain 6 digits.';
   elseif($effective!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$effective)||strtotime($effective)===false||date('Y-m-d',strtotime($effective))!==$effective))$error='Select a valid effective date.';
   elseif(!in_array($dealer,['','Regular','Composition','Unregistered','Consumer','SEZ Customer'],true))$error='Select a valid Dealer Type.';
   elseif(!in_array($accountType,['','Savings Account','Current Account'],true))$error='Select a valid Account Type.';
   elseif($id>0){$q=$db->prepare('SELECT id FROM bk_branches WHERE id=? AND user_id=? AND business_id=? LIMIT 1');$q->bind_param('iii',$id,$uid,$targetBusiness);$q->execute();$exists=(bool)$q->get_result()->fetch_assoc();$q->close();if(!$exists)$error='Branch/Store record is not available in this business.';}
   if($error===''&&$id===0&&!bk_subscription_limit_status($db,$uid,'branches')['allowed'])$error='Your current plan has reached its branch limit. Upgrade your plan to add another branch.';
   if($error===''){$q=$db->prepare('SELECT id FROM bk_branches WHERE user_id=? AND business_id=? AND LOWER(TRIM(branch_name))=LOWER(TRIM(?)) AND id<>? LIMIT 1');if($q){$q->bind_param('iisi',$uid,$targetBusiness,$name,$id);$q->execute();$dupe=(bool)$q->get_result()->fetch_assoc();$q->close();if($dupe)$error='A Branch/Store with this Name already exists in the selected business.';}}
  }
  if($error===''){
   $data=[
    'branch_name'=>$name,'phone'=>$mobile,'email'=>$email,'gstin'=>$gstin,'address'=>$address,'state'=>$state,
    'short_name'=>$short,'send_sms'=>0,'group_under'=>'Branch / Divisions','customer_group'=>$customerGroup,
    'opening_balance'=>(string)$opening,'opening_balance_type'=>$balanceType,'transaction_restrictions'=>$restrictions,
    'transfer_in_from_this_location'=>$transferIn,'transfer_out_to_this_location'=>$transferOut,
    'pan'=>$pan,'dealer_type'=>$dealer,'place_of_supply'=>$place,'effective_date'=>$effective!==''?$effective:null,
    'tin_no'=>$tin,'tcs_applicable'=>$tcs,'mail_name'=>$mailName,'mail_address1'=>$addr1,'mail_address2'=>$addr2,
    'mail_address3'=>$addr3,'area'=>$area,'pin_code'=>$pin,'country'=>$country,'mail_state'=>$mailState,
    'city'=>$city,'mail_phone'=>$mailPhone,'mail_mobile'=>$mailMobile,'bank_name'=>$bank,'bank_branch'=>$bankBranch,
    'bank_ies_code'=>$ies,'bank_account_name'=>$accountName,'bank_account_no'=>$accountNo,
    'bank_account_type'=>$accountType,'attachment_path'=>$attachmentPath
   ];
   $types=['branch_name'=>'s','phone'=>'s','email'=>'s','gstin'=>'s','address'=>'s','state'=>'s','short_name'=>'s','send_sms'=>'i','group_under'=>'s','customer_group'=>'s','opening_balance'=>'d','opening_balance_type'=>'s','transaction_restrictions'=>'i','transfer_in_from_this_location'=>'i','transfer_out_to_this_location'=>'i','pan'=>'s','dealer_type'=>'s','place_of_supply'=>'s','effective_date'=>'s','tin_no'=>'s','tcs_applicable'=>'i','mail_name'=>'s','mail_address1'=>'s','mail_address2'=>'s','mail_address3'=>'s','area'=>'s','pin_code'=>'s','country'=>'s','mail_state'=>'s','city'=>'s','mail_phone'=>'s','mail_mobile'=>'s','bank_name'=>'s','bank_branch'=>'s','bank_ies_code'=>'s','bank_account_name'=>'s','bank_account_no'=>'s','bank_account_type'=>'s','attachment_path'=>'s'];
   $fields=array_keys($data);$fieldTypes=implode('',array_map(static fn($field)=>$types[$field],$fields));$savedId=0;
   if($id>0){
    $set=implode(',',array_map(static fn($field)=>$field.'=?',$fields));
    $q=$db->prepare('UPDATE bk_branches SET '.$set.',updated_at=NOW() WHERE id=? AND user_id=? AND business_id=?');
    if(!$q)$error='Branch/Store update could not be prepared: '.$db->error;
    else{$values=array_merge([$fieldTypes.'iii'],array_values($data),[$id,$uid,$targetBusiness]);$refs=[];foreach($values as $i=>&$v)$refs[$i]=&$v;unset($v);call_user_func_array([$q,'bind_param'],$refs);if(!$q->execute())$error='Branch/Store update failed: '.$q->error;else$savedId=$id;$q->close();}
   }else{
    $cols=array_merge(['user_id','business_id'],$fields);
    $q=$db->prepare('INSERT INTO bk_branches ('.implode(',',$cols).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).')');
    if(!$q)$error='Branch/Store save could not be prepared: '.$db->error;
    else{$values=array_merge(['ii'.$fieldTypes],[$uid,$targetBusiness],array_values($data));$refs=[];foreach($values as $i=>&$v)$refs[$i]=&$v;unset($v);call_user_func_array([$q,'bind_param'],$refs);if(!$q->execute())$error='Branch/Store save failed: '.$q->error;else$savedId=(int)$q->insert_id;$q->close();}
   }
   $attachmentIssue=false;
   if($error===''&&$savedId>0&&$uploadTemp!==''&&$uploadExt!==''){
    $dir=__DIR__.'/uploads/branches/'.$uid;
    if(!is_dir($dir)&&!@mkdir($dir,0755,true)&&!is_dir($dir))$attachmentIssue=true;
    else{$file=bin2hex(random_bytes(12)).'.'.$uploadExt;if(!move_uploaded_file($uploadTemp,$dir.'/'.$file))$attachmentIssue=true;else{$path='/uploads/branches/'.$uid.'/'.$file;$q=$db->prepare('UPDATE bk_branches SET attachment_path=? WHERE id=? AND user_id=? AND business_id=?');if($q){$q->bind_param('siii',$path,$savedId,$uid,$targetBusiness);$q->execute();$q->close();}}}
   }
   if($error===''&&$savedId>0){
    $_SESSION['bk_business_id']=$targetBusiness;$mode=(string)($_POST['save_mode']??'close');
    $target='/branches.php?business_id='.$targetBusiness.'&saved=1'.($attachmentIssue?'&attachment_error=1':'');
    if($mode==='stay')$target.=$id>0?'&edit='.$savedId:'&add=1';
    bk_redirect($target);
   }
  }
 }
}

$show=isset($_GET['add'])||$editId>0||($error!==''&&(string)($_POST['action']??'save')!=='delete');
if(!$editing&&$_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['business_id'])&&isset($owned[(int)$_POST['business_id']]))$businessId=(int)$_POST['business_id'];
$q=$db->prepare('SELECT * FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY id');
$q->bind_param('ii',$uid,$businessId);$q->execute();$rs=$q->get_result();$branches=[];while($r=$rs->fetch_assoc())$branches[]=$r;$q->close();

$customerGroups=[];
$checkColumn=$db->query("SHOW COLUMNS FROM bk_customers LIKE 'customer_group'");
if($checkColumn&&$checkColumn->num_rows>0){
 $q=$db->prepare("SELECT DISTINCT customer_group FROM bk_customers WHERE user_id=? AND business_id=? AND COALESCE(TRIM(customer_group),'')<>'' ORDER BY customer_group");
 if($q){$q->bind_param('ii',$uid,$businessId);$q->execute();$rs=$q->get_result();while($r=$rs->fetch_assoc())$customerGroups[]=(string)$r['customer_group'];$q->close();}
}
$q=$db->prepare("SELECT DISTINCT customer_group FROM bk_branches WHERE user_id=? AND business_id=? AND COALESCE(TRIM(customer_group),'')<>'' ORDER BY customer_group");
if($q){$q->bind_param('ii',$uid,$businessId);$q->execute();$rs=$q->get_result();while($r=$rs->fetch_assoc())$customerGroups[]=(string)$r['customer_group'];$q->close();}
$customerGroups=array_values(array_unique(array_filter($customerGroups,static fn($v)=>$v!=='')));sort($customerGroups,SORT_NATURAL|SORT_FLAG_CASE);

$cities=[];
foreach(['bk_customers','bk_suppliers','bk_branches'] as $table){
 $checkColumn=$db->query("SHOW COLUMNS FROM {$table} LIKE 'city'");
 if(!$checkColumn||$checkColumn->num_rows<1)continue;
 $q=$db->prepare("SELECT DISTINCT city FROM {$table} WHERE user_id=? AND business_id=? AND COALESCE(TRIM(city),'')<>'' ORDER BY city");
 if($q){$q->bind_param('ii',$uid,$businessId);$q->execute();$rs=$q->get_result();while($r=$rs->fetch_assoc())$cities[]=(string)$r['city'];$q->close();}
}
$selectedCity=(string)($_POST['city']??($editing['city']??''));if($selectedCity!=='')$cities[]=$selectedCity;
$cities=array_values(array_unique(array_filter($cities,static fn($v)=>$v!=='')));sort($cities,SORT_NATURAL|SORT_FLAG_CASE);

$value=static function(string $key,$fallback='')use($editing):string{
 if(array_key_exists($key,$_POST))return (string)($_POST[$key]??'');
 if($editing!==null&&array_key_exists($key,$editing))return (string)($editing[$key]??'');
 return (string)$fallback;
};
$checked=static function(string $key,bool $default=false)use($editing):bool{
 if(array_key_exists($key,$_POST))return isset($_POST[$key]);
 return $editing!==null?(int)($editing[$key]??0)===1:$default;
};
$openingYear=(int)date('n')<4?(int)date('Y')-1:(int)date('Y');
$asOnDate='01/04/'.$openingYear;
$mobileValue=$value('mobile_number',$editing['phone']??'');
$emailValue=$value('email',$editing['email']??'');
$legacyAddress=$editing['address']??'';
$stateValue=$value('state',$editing['state']??'');
$showSelection=isset($_GET['select']);$showSettings=isset($_GET['settings']);
$activeTab=(string)($_POST['active_tab']??$_GET['tab']??'basic');
if(!in_array($activeTab,['basic','mailing','bank'],true))$activeTab='basic';
$transferInDefault=$_SERVER['REQUEST_METHOD']==='POST'?(isset($_POST['transaction_restrictions'])?isset($_POST['transfer_in_from_this_location']):true):($editing===null?true:(int)($editing['transfer_in_from_this_location']??1)===1);
$transferOutDefault=$_SERVER['REQUEST_METHOD']==='POST'?(isset($_POST['transaction_restrictions'])?isset($_POST['transfer_out_to_this_location']):true):($editing===null?true:(int)($editing['transfer_out_to_this_location']??1)===1);
?>
<!doctype html><html lang="en"><head>
<?php require_once __DIR__.'/includes/theme-runtime.php'; ?>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Branch/Store | BillKendra</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="/assets/css/responsive.css?v=3">
<style>
*{box-sizing:border-box}html,body{min-height:100%;margin:0;background:#dceef7;color:#111;font:12px Tahoma,"Segoe UI",Arial,sans-serif}body{display:flex;flex-direction:column}
.top{height:58px;flex:0 0 58px;display:flex;align-items:center;padding:0 22px;background:#cfe7f4;border-bottom:1px solid #9fc5da}.logo{font-size:19px;font-weight:800;color:#111;text-decoration:none}.logo b{color:#176b4b}.right{margin-left:auto}.right a{color:#111;text-decoration:none}
.wrap{flex:1 0 auto;width:100%;padding:18px 20px;background:#dceef7}.head{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:12px 15px;margin-bottom:14px;background:linear-gradient(#fafdff,#d8ebf6);border:1px solid #9fc5da}
.head h1{margin:0;color:#102b3b;font:700 23px Tahoma,Arial,sans-serif}.scope{display:flex;align-items:center;gap:9px;flex-wrap:wrap}.scope label{font-weight:700;color:#17384a}.scope select{min-width:230px;height:34px;padding:4px 8px;border:1px solid #8fb6ca;background:#fff;font:12px Tahoma,Arial,sans-serif}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:35px;padding:7px 12px;border:1px solid #8fb9d1;background:linear-gradient(#f8fbff,#d8e9f8);color:#153b5e;font:700 12px Tahoma,Arial,sans-serif;text-decoration:none;cursor:pointer}
.notice,.error{padding:9px 12px;margin:0 0 10px;border:1px solid #9fc5da;background:#eaf5fb;color:#17384a}.error{border-color:#d99a92;background:#fff0ee;color:#8a2921}
.panel{width:100%;padding:12px;background:#f7fbfe;border:1px solid #9fc5da}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:800px}th,td{text-align:left;padding:9px;border-bottom:1px solid #d8e8f1;font-size:12px}th{background:#dceef7;color:#17384a}td strong{font-size:12px}.row-actions{display:flex;gap:6px}.row-actions form{margin:0}.row-action{display:inline-flex;align-items:center;gap:5px;min-height:30px;padding:5px 8px;border:1px solid #a8c7d9;background:#eaf5fb;color:#111;font:700 11px Tahoma,Arial;text-decoration:none;cursor:pointer}.row-action.delete{background:#fff1ef;border-color:#e6b8b2;color:#8a2d25}.empty{text-align:center;padding:35px;color:#536a78}
.form-screen{display:none}body.branch-entry-active{overflow:hidden!important}
body.branch-entry-active .form-screen{position:fixed;inset:88px var(--bk-qb-rail,194px) 28px 0!important;z-index:6100!important;display:block!important;overflow:hidden!important;padding:8px!important;background:#898989!important}
.branch-window{position:absolute;left:8px;top:8px;display:flex;flex-direction:column;width:545px;height:570px;min-width:520px;min-height:480px;max-width:calc(100% - 16px);max-height:calc(100% - 16px);overflow:hidden;background:#c1dcf8;border:1px solid #547fa6;box-shadow:2px 4px 12px #1115}
.br-titlebar{height:40px;min-height:40px;display:flex;align-items:center;justify-content:space-between;padding:0 9px;background:linear-gradient(#7db9ec,#3c8ed1 50%,#1768b1);border-bottom:1px solid #145b9a;color:#fff;font:700 16px Tahoma,Arial;cursor:move;user-select:none;touch-action:none}.br-titlebar a{display:flex;align-items:center;justify-content:center;width:25px;height:25px;color:#fff;text-decoration:none}.br-titlebar a:hover{background:#b43b35}
.br-form{display:flex;flex:1;min-height:0;flex-direction:column;margin:0}.br-workspace{display:grid;grid-template-columns:minmax(0,1fr) 82px;gap:5px;flex:1;min-height:0;padding:5px}
.br-main{display:flex;flex-direction:column;min-width:0;min-height:0;border:1px solid #8daecf;background:#c7dffc}.br-tabs{height:32px;min-height:32px;display:flex;gap:2px;padding:3px 4px 0;background:#d7e9fb;border-bottom:1px solid #91b1d0}
.br-tab{padding:5px 9px;border:1px solid transparent;border-bottom:0;background:transparent;color:#183d5c;font:11px Tahoma,Arial;white-space:nowrap;cursor:pointer}.br-tab.is-active{background:#f3f8ff;border-color:#91b1d0;font-weight:700}
.br-pages{flex:1;min-height:0;overflow:auto;padding:7px;background:#c4dcfa}.br-page[hidden]{display:none!important}
.br-row{display:grid;grid-template-columns:92px minmax(0,1fr);align-items:center;gap:5px;margin:4px 2px}.br-row>label,.br-grid>label,.br-mailgrid>label,.br-bankgrid>label{color:#173753;font:11px Tahoma,Arial}
.br-row input:not([type=checkbox]),.br-row select,.br-grid input:not([type=checkbox]),.br-grid select,.br-mailgrid input:not([type=checkbox]),.br-mailgrid select,.br-bankgrid input,.br-bankgrid select{width:100%;min-width:0;height:23px;min-height:23px;padding:2px 5px;border:1px solid #83a6c9;background:#fff;color:#111;font:12px Tahoma,Arial}
.br-row select:disabled{background:#edf1f6;color:#555}.br-inline{display:flex;align-items:center;gap:6px;min-width:0}.br-inline>input{flex:1;width:10px}.br-inline .br-number{max-width:105px}.br-inline .br-crdr{width:42px;flex:0 0 42px}
.br-check{display:inline-flex;align-items:center;gap:4px;margin:0;color:#142f4a;font:11px Tahoma,Arial;white-space:nowrap}.br-check input{width:13px;height:13px;margin:0;accent-color:#286ea9}.br-check input:disabled{opacity:.65}
.br-transfer{display:flex;align-items:center;gap:18px;flex-wrap:wrap;margin:7px 2px 7px 96px}
.br-group{margin:7px 0 0;padding:6px 7px 7px;border:1px solid #8daecf;min-width:0}.br-group legend{padding:0 4px;color:#173e61;font:700 11px Tahoma,Arial}
.br-grid{display:grid;grid-template-columns:56px minmax(0,1fr) 78px minmax(0,1fr);align-items:center;gap:5px 6px}.br-grid .br-full,.br-grid .br-tcs{grid-column:2/5}.br-grid .br-tcs{white-space:normal}
.br-mailgrid{display:grid;grid-template-columns:65px minmax(0,1fr) 32px 90px;align-items:center;gap:6px 5px}.br-mailgrid .br-spanall{grid-column:2/5}.br-mailgrid .br-phonepair{display:flex;gap:5px;grid-column:2/5}.br-mailgrid .br-phonepair input{flex:1;min-width:0}
.br-bankgrid{display:grid;grid-template-columns:90px minmax(0,1fr);gap:8px 7px;align-items:center}
.br-side-actions{display:flex;flex-direction:column;gap:4px;padding-bottom:4px}.br-side-actions button{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;width:100%;height:58px;min-height:58px;padding:4px 2px;border:1px solid #8ba9c4;background:linear-gradient(#f7fbff,#d5e6f7);color:#133e65;font:10px Tahoma,Arial;cursor:pointer}
.br-side-actions button i{font-size:22px;line-height:1;color:#1665a5!important}.br-side-actions button small{position:absolute;top:2px;left:4px;color:#9b2929;font:700 9px Tahoma,Arial}
.br-bottom-actions{height:67px;min-height:67px;display:flex;justify-content:flex-end;align-items:center;gap:5px;margin:0 5px;padding:4px 7px;border-top:1px solid #85a8c9;background:#c4dcfa}
.br-bottom-actions button,.br-bottom-actions a{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;min-width:76px;height:58px;padding:4px;border:1px solid #8ba9c4;background:linear-gradient(#f8fbff,#d8e9f8);color:#153b5e;text-decoration:none;font:10px Tahoma,Arial;cursor:pointer}
.br-bottom-actions i{font-size:21px;line-height:1;color:#155f9c!important}.br-bottom-actions small{position:absolute;top:2px;left:4px;color:#a22c2c;font:700 9px Tahoma,Arial}
.br-resize{position:absolute;z-index:8;touch-action:none;user-select:none;background:#477eaa20}.br-resize.n,.br-resize.s{left:12px;right:12px;height:8px;cursor:ns-resize}.br-resize.n{top:0}.br-resize.s{bottom:0}.br-resize.e,.br-resize.w{top:12px;bottom:12px;width:8px;cursor:ew-resize}.br-resize.e{right:0}.br-resize.w{left:0}.br-resize.ne,.br-resize.nw,.br-resize.se,.br-resize.sw{width:15px;height:15px;background:#477eaa50}.br-resize.ne{top:0;right:0;cursor:nesw-resize}.br-resize.nw{top:0;left:0;cursor:nwse-resize}.br-resize.se{right:0;bottom:0;cursor:nwse-resize}.br-resize.sw{left:0;bottom:0;cursor:nesw-resize}
.br-message{padding:5px 8px;margin:4px 5px 0;border:1px solid #8eaac0;font:11px Tahoma,Arial}.br-message.error{background:#fff0ed;color:#8b241e;border-color:#d89f99}.br-message.success{background:#e5f4e7;color:#215d30;border-color:#8cb99a}
.branch-modal-backdrop{position:fixed;inset:0;z-index:12500;background:#0005}.branch-modal{position:fixed;z-index:12501;top:105px;left:35px;width:420px;height:395px;max-width:calc(100vw - 20px);background:#c6dcf8;border:1px solid #668fb5;box-shadow:2px 4px 10px #0005;font:12px Tahoma,Arial}.branch-modal[hidden],.branch-modal-backdrop[hidden]{display:none!important}
.branch-modal-title{height:40px;display:flex;align-items:center;justify-content:space-between;padding:0 7px;background:linear-gradient(#87c4f0,#176eb6);color:#fff;font-size:17px;font-weight:700}.branch-modal-title button{border:0;background:transparent;color:#fff;font-size:20px;cursor:pointer}.branch-modal-body{padding:12px 13px}
.branch-select-search{height:28px;width:100%;margin-bottom:2px;padding:2px 5px;border:1px solid #91afd0;font:12px Tahoma,Arial}.branch-select-grid{height:310px;overflow:auto;background:#fff;border:1px solid #9ab3d0}.branch-select-grid table{width:100%;min-width:0;border-collapse:collapse;font:12px Tahoma,Arial}.branch-select-grid th{height:27px;position:sticky;top:0;background:#d4e5f8;border:1px solid #9db5d0;font-weight:400}.branch-select-grid td{height:25px;padding:3px 7px;border:1px solid #e0e8ef}.branch-select-grid tbody tr{cursor:pointer}.branch-select-grid tbody tr:hover{background:#fff1c8}.branch-select-empty{padding:20px;text-align:center;color:#667}
.branch-settings-modal{height:auto;min-height:310px}.branch-settings-search{display:flex;align-items:center;justify-content:flex-end;gap:8px;margin-bottom:8px}.branch-settings-search input{width:250px;height:25px}.branch-settings-box{min-height:190px;padding:6px 8px;background:#fff;border:1px solid #94aed0}.branch-settings-box h3{margin:0 -3px 10px;padding:7px 5px;background:#666;color:#fff;font-size:17px;font-weight:400}.branch-settings-line{display:flex;align-items:center;justify-content:space-between;max-width:370px;padding:5px 24px;font-size:12px}.branch-settings-line input{width:14px;height:14px}
.branch-modal-actions{height:70px;display:flex;justify-content:flex-end;align-items:center;gap:8px;padding:6px 12px;border-top:1px solid #9bb7d6}.branch-modal-actions button{width:90px;height:60px;border:1px solid #8da9c9;background:linear-gradient(#eff6ff,#c8dcf4);font:11px Tahoma,Arial;color:#173f60;cursor:pointer}.branch-modal-actions i{display:block;font-size:25px;color:#236da7}
@media(max-width:820px){
 body.branch-entry-active .form-screen{inset:0!important;z-index:10000!important;padding:0!important;background:#898989!important}.branch-window{position:relative!important;left:auto!important;top:auto!important;width:100%!important;height:100dvh!important;max-height:100dvh!important;min-width:0!important;min-height:0!important;border:0!important}.br-resize{display:none!important}
 .br-titlebar{height:48px;min-height:48px;padding:0 12px}.br-workspace{grid-template-columns:minmax(0,1fr);grid-template-rows:minmax(0,1fr) auto;gap:4px;padding:4px}.br-side-actions{flex-direction:row;overflow-x:auto;padding:0 0 2px}.br-side-actions button{flex:0 0 72px;height:54px;min-height:54px}.br-pages{padding:9px}
 .br-row input:not([type=checkbox]),.br-row select,.br-grid input:not([type=checkbox]),.br-grid select,.br-mailgrid input:not([type=checkbox]),.br-mailgrid select,.br-bankgrid input,.br-bankgrid select{height:38px;min-height:38px;font-size:14px;padding:6px 8px}
 .br-grid{grid-template-columns:70px minmax(0,1fr)}.br-grid .br-full,.br-grid .br-tcs{grid-column:2}.br-transfer{margin-left:0;flex-direction:column;align-items:flex-start;gap:8px}.br-mailgrid{grid-template-columns:65px minmax(0,1fr)}.br-mailgrid .br-spanall,.br-mailgrid .br-phonepair{grid-column:2}.br-bankgrid{grid-template-columns:90px minmax(0,1fr)}
 .br-bottom-actions{height:66px;min-height:66px;gap:4px;margin:0;padding:3px}.br-bottom-actions button,.br-bottom-actions a{flex:1;min-width:0;height:57px}
 .branch-modal{top:8px;left:8px;width:calc(100vw - 16px);height:calc(100dvh - 16px);max-width:none;overflow:auto}.branch-select-grid{height:calc(100dvh - 145px)}.branch-settings-modal{height:auto;min-height:250px}
}
@media(max-width:440px){.br-row{grid-template-columns:1fr}.br-grid,.br-mailgrid{grid-template-columns:1fr}.br-grid .br-full,.br-grid .br-tcs,.br-mailgrid .br-spanall,.br-mailgrid .br-phonepair{grid-column:1}.br-tabs{gap:0;padding-left:2px}.br-tab{padding:5px 7px;font-size:10px}.br-inline{flex-wrap:wrap}}
@media print{.form-screen,.branch-modal,.branch-modal-backdrop{display:none!important}}
</style></head>
<body class="<?=$show?'branch-entry-active':''?>">
<header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></span></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap">
 <div class="head"><h1>Branch/Store Master</h1><div class="scope"><form method="get" id="branchBusinessForm"><label for="branchBusiness">Business</label><select id="branchBusiness" name="business_id" onchange="this.form.submit()"><?php foreach($businesses as $business):?><option value="<?=(int)$business['id']?>" <?=((int)$business['id']===$businessId?'selected':'')?>><?=bk_e($business['business_name'])?></option><?php endforeach;?></select></form><span><?=count($branches)?> Branch/Store</span><a class="btn" href="/branches.php?add=1&amp;business_id=<?=$businessId?>"><i class="bi bi-plus-lg"></i>Add Branch/Store</a></div></div>
 <?php if($notice!==''):?><div class="notice"><?=bk_e($notice)?></div><?php endif;?>
 <?php if($error!==''&&!$show):?><div class="error"><?=bk_e($error)?></div><?php endif;?>
 <section class="panel"><?php if(!$branches):?><div class="empty">No Branch/Store records found. Use Add Branch/Store to create the first one.</div><?php else:?><div class="tablewrap"><table><thead><tr><th>Branch/Store Name</th><th>Short Name</th><th>Mobile Number</th><th>GSTIN</th><th>State</th><th>Opening Balance</th><th>Actions</th></tr></thead><tbody>
 <?php foreach($branches as $branch):?><tr><td><strong><?=bk_e($branch['branch_name'])?></strong></td><td><?=bk_e((string)($branch['short_name']??''))?></td><td><?=bk_e((string)($branch['phone']??''))?></td><td><?=bk_e((string)($branch['gstin']??''))?></td><td><?=bk_e((string)($branch['state']??''))?></td><td><?=bk_e((string)($branch['opening_balance_type']??'Dr'))?> <?=number_format((float)($branch['opening_balance']??0),2)?></td><td><div class="row-actions"><a class="row-action" href="/branches.php?business_id=<?=$businessId?>&amp;edit=<?=(int)$branch['id']?>"><i class="bi bi-pencil"></i>Edit</a><form method="post" onsubmit="return confirm('Delete this Branch/Store? Linked records will block deletion.');"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$branch['id']?>"><input type="hidden" name="business_id" value="<?=$businessId?>"><button type="submit" class="row-action delete"><i class="bi bi-trash3"></i>Delete</button></form></div></td></tr><?php endforeach;?>
 </tbody></table></div><?php endif;?></section>
</main>

<?php if($show):?>
<div class="form-screen"><section class="branch-window" id="branchWindow" role="dialog" aria-label="Branch/Store Creation">
 <div class="br-titlebar" id="branchWindowTitle"><strong>Branch/Store Creation</strong><a href="/branches.php?business_id=<?=$businessId?>" aria-label="Exit" title="Exit"><i class="bi bi-x-lg"></i></a></div>
 <form method="post" id="branchForm" class="br-form" enctype="multipart/form-data" autocomplete="off">
  <input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>"><input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="active_tab" id="branchActiveTab" value="<?=bk_e($activeTab)?>">
  <?php if($error!==''):?><div class="br-message error"><?=bk_e($error)?></div><?php endif;?><?php if($notice!==''):?><div class="br-message success"><?=bk_e($notice)?></div><?php endif;?>
  <div class="br-workspace"><div class="br-main">
   <div class="br-tabs" role="tablist"><button type="button" class="br-tab is-active" data-tab="basic">Basic Info</button><button type="button" class="br-tab" data-tab="mailing">Mailing Details</button><button type="button" class="br-tab" data-tab="bank">Bank Details</button></div>
   <div class="br-pages">
    <section class="br-page" data-page="basic">
     <div class="br-row"><label for="branchName">Name</label><input id="branchName" name="branch_name" maxlength="180" required value="<?=bk_e($value('branch_name'))?>"></div>
     <div class="br-row"><label for="branchMobile">Mobile Number</label><div class="br-inline"><input id="branchMobile" name="mobile_number" maxlength="25" inputmode="tel" value="<?=bk_e($mobileValue)?>"><label class="br-check"><input type="checkbox" disabled>Send SMS</label></div></div>
     <div class="br-row"><label for="branchShortName">Short Name</label><input id="branchShortName" name="short_name" maxlength="80" placeholder="Short Name" value="<?=bk_e($value('short_name'))?>"></div>
     <div class="br-row"><label for="branchGroupUnder">Group Under</label><select id="branchGroupUnder" disabled><option selected>Branch / Divisions</option></select></div><input type="hidden" name="group_under" value="Branch / Divisions">
     <div class="br-row"><label for="branchCustomerGroup">Customer Group</label><select id="branchCustomerGroup" name="customer_group"><option value=""></option><?php foreach($customerGroups as $group):?><option value="<?=bk_e($group)?>" <?=$value('customer_group')===$group?'selected':''?>><?=bk_e($group)?></option><?php endforeach;?></select></div>
     <div class="br-row"><label for="branchOpeningBalance">Opening Balance</label><div class="br-inline"><input class="br-number" type="number" min="0" step="0.01" id="branchOpeningBalance" name="opening_balance" value="<?=bk_e($value('opening_balance','0.00'))?>"><select class="br-crdr" name="opening_balance_type"><option value="Dr" <?=$value('opening_balance_type','Dr')==='Dr'?'selected':''?>>Dr</option><option value="Cr" <?=$value('opening_balance_type','Dr')==='Cr'?'selected':''?>>Cr</option></select><span>(as on <?=bk_e($asOnDate)?>)</span></div></div>
     <div class="br-row"><label></label><label class="br-check"><input type="checkbox" id="branchRestrictions" name="transaction_restrictions" value="1" <?=$checked('transaction_restrictions')?'checked':''?>>Tran. Restrictions.</label></div>
     <div class="br-transfer"><label class="br-check"><input type="checkbox" id="branchTransferIn" name="transfer_in_from_this_location" value="1" <?=$transferInDefault?'checked':''?> <?=!$checked('transaction_restrictions')?'disabled':''?>>Transfer In From This Location</label><label class="br-check"><input type="checkbox" id="branchTransferOut" name="transfer_out_to_this_location" value="1" <?=$transferOutDefault?'checked':''?> <?=!$checked('transaction_restrictions')?'disabled':''?>>Transfer Out To This Location</label></div>
     <fieldset class="br-group"><legend>Tax Registration Details</legend><div class="br-grid">
      <label for="branchPan">PAN</label><input id="branchPan" name="pan" maxlength="10" value="<?=bk_e($value('pan'))?>">
      <label for="branchDealer">Dealer Type</label><select id="branchDealer" name="dealer_type"><option value=""></option><?php foreach(['Regular','Composition','Unregistered','Consumer','SEZ Customer'] as $option):?><option value="<?=bk_e($option)?>" <?=$value('dealer_type')===$option?'selected':''?>><?=bk_e($option)?></option><?php endforeach;?></select>
      <label for="branchState">State</label><select id="branchState" name="state"><option value=""></option><?php foreach($states as $option):?><option value="<?=bk_e($option)?>" <?=$stateValue===$option?'selected':''?>><?=bk_e($option)?></option><?php endforeach;?></select>
      <label for="branchPlace">Place of Supply</label><select id="branchPlace" name="place_of_supply"><option value=""></option><?php foreach($states as $option):?><option value="<?=bk_e($option)?>" <?=$value('place_of_supply')===$option?'selected':''?>><?=bk_e($option)?></option><?php endforeach;?></select>
      <label for="branchGstin">GSTIN</label><input id="branchGstin" name="gstin" maxlength="15" value="<?=bk_e($value('gstin',$editing['gstin']??''))?>">
      <label for="branchEffective">Effective Date</label><input id="branchEffective" type="date" name="effective_date" value="<?=bk_e($value('effective_date',date('Y-m-d')))?>">
      <label for="branchTin">TIN No.</label><input id="branchTin" name="tin_no" maxlength="30" value="<?=bk_e($value('tin_no'))?>">
      <span></span><label class="br-check br-tcs"><input type="checkbox" name="tcs_applicable" value="1" <?=$checked('tcs_applicable')?'checked':''?>>Tax Collected at Source (TCS) Applicable</label>
     </div></fieldset>
    </section>

    <section class="br-page" data-page="mailing" hidden><div class="br-mailgrid">
     <label for="branchMailName">Name</label><input id="branchMailName" name="mail_name" value="<?=bk_e($value('mail_name',$editing['branch_name']??''))?>">
     <label>Address</label><input class="br-spanall" name="mail_address1" value="<?=bk_e($value('mail_address1',$editing['address']??''))?>">
     <span></span><input class="br-spanall" name="mail_address2" value="<?=bk_e($value('mail_address2'))?>">
     <span></span><input class="br-spanall" name="mail_address3" value="<?=bk_e($value('mail_address3'))?>">
     <label for="branchArea">Area</label><input id="branchArea" name="area" value="<?=bk_e($value('area'))?>">
     <label for="branchPin">Pin</label><input id="branchPin" name="pin_code" maxlength="6" value="<?=bk_e($value('pin_code'))?>">
     <label for="branchCountry">Country</label><select id="branchCountry" name="country"><option value="India" <?=$value('country','India')==='India'?'selected':''?>>India</option><option value="Other" <?=$value('country')==='Other'?'selected':''?>>Other</option></select>
     <label for="branchMailState">State</label><select id="branchMailState" name="mail_state"><option value=""></option><?php foreach($states as $option):?><option value="<?=bk_e($option)?>" <?=$value('mail_state',$stateValue)===$option?'selected':''?>><?=bk_e($option)?></option><?php endforeach;?></select>
     <label for="branchCity">City</label><select id="branchCity" name="city"><option value=""></option><?php foreach($cities as $option):?><option value="<?=bk_e($option)?>" <?=$value('city')===$option?'selected':''?>><?=bk_e($option)?></option><?php endforeach;?></select>
     <label>Phone/Mobile</label><div class="br-phonepair"><input name="mail_phone" aria-label="Mailing Phone" value="<?=bk_e($value('mail_phone'))?>"><input name="mail_mobile" aria-label="Mailing Mobile" value="<?=bk_e($value('mail_mobile',$mobileValue))?>"></div>
     <label for="branchEmail">Email</label><input id="branchEmail" type="email" class="br-spanall" name="email" value="<?=bk_e($emailValue)?>">
    </div></section>

    <section class="br-page" data-page="bank" hidden><div class="br-bankgrid">
     <label for="branchBankName">Bank Name</label><input id="branchBankName" name="bank_name" value="<?=bk_e($value('bank_name'))?>">
     <label for="branchBankBranch">Branch Name</label><input id="branchBankBranch" name="bank_branch" value="<?=bk_e($value('bank_branch'))?>">
     <label for="branchBankIes">IES Code</label><input id="branchBankIes" name="bank_ies_code" maxlength="25" value="<?=bk_e($value('bank_ies_code'))?>">
     <label for="branchAccountName">Account Name</label><input id="branchAccountName" name="bank_account_name" value="<?=bk_e($value('bank_account_name'))?>">
     <label for="branchAccountNo">Account No.</label><input id="branchAccountNo" name="bank_account_no" maxlength="50" value="<?=bk_e($value('bank_account_no'))?>">
     <label for="branchAccountType">Account Type</label><select id="branchAccountType" name="bank_account_type"><option value=""></option><option value="Savings Account" <?=$value('bank_account_type')==='Savings Account'?'selected':''?>>Savings Account</option><option value="Current Account" <?=$value('bank_account_type')==='Current Account'?'selected':''?>>Current Account</option></select>
    </div></section>
   </div>
  </div>
  <aside class="br-side-actions">
   <button type="button" id="branchSettings"><small>F12</small><i class="bi bi-tools"></i><span>Settings</span></button>
   <button type="button" id="branchEdit"><small>F2</small><i class="bi bi-pencil-fill"></i><span>Edit</span></button>
   <button type="button" id="branchAttach"><i class="bi bi-paperclip"></i><span>Attach</span></button>
   <input type="file" id="branchAttachment" name="branch_attachment" accept=".pdf,.jpg,.jpeg,.png,.webp" hidden>
  </aside>
 </div>
 <div class="br-bottom-actions">
  <button type="submit" name="save_mode" value="stay" id="branchSave"><small>F10</small><i class="bi bi-floppy-fill"></i><span>Save</span></button>
  <button type="submit" name="save_mode" value="close"><i class="bi bi-floppy"></i><i class="bi bi-box-arrow-right"></i><span>Save and Close</span></button>
  <button type="button" id="branchClear"><i class="bi bi-scissors"></i><span>Clear</span></button>
  <a href="/branches.php?business_id=<?=$businessId?>"><i class="bi bi-door-open-fill"></i><span>Exit</span></a>
 </div>
 </form>
 <?php foreach(['n','s','e','w','ne','nw','se','sw'] as $edge):?><div class="br-resize <?=$edge?>" data-resize="<?=$edge?>" aria-hidden="true"></div><?php endforeach;?>
</section></div>
<?php endif;?>

<div class="branch-modal-backdrop" id="branchSelectionBackdrop" <?=($showSelection?'':'hidden')?>></div>
<section class="branch-modal" id="branchSelection" aria-label="Branch/Store Selection" <?=($showSelection?'':'hidden')?>>
 <div class="branch-modal-title"><span>Branch/Store Selection</span><button type="button" data-branch-close="selection">×</button></div>
 <div class="branch-modal-body"><input type="search" id="branchSelectionSearch" class="branch-select-search" aria-label="Search Branch/Store" autocomplete="off">
  <div class="branch-select-grid"><table><thead><tr><th>Branch Name</th></tr></thead><tbody id="branchSelectionRows">
   <?php foreach($branches as $branch):?><tr data-search="<?=bk_e(strtolower((string)$branch['branch_name']))?>" data-href="/branches.php?business_id=<?=$businessId?>&amp;edit=<?=(int)$branch['id']?>"><td><?=bk_e($branch['branch_name'])?></td></tr><?php endforeach;?>
  </tbody></table><?php if(!$branches):?><div class="branch-select-empty">No Branch/Store records found.</div><?php endif;?></div>
 </div>
</section>

<div class="branch-modal-backdrop" id="branchSettingsBackdrop" hidden></div>
<section class="branch-modal branch-settings-modal" id="branchSettingsDialog" aria-label="System Configuration" hidden>
 <div class="branch-modal-title"><span>System Configuration</span><button type="button" data-branch-close="settings">×</button></div>
 <form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="business_id" value="<?=$businessId?>">
  <div class="branch-modal-body"><div class="branch-settings-search"><label for="branchSettingsSearch">Search</label><input type="search" id="branchSettingsSearch"></div>
   <div class="branch-settings-box"><h3>Branch</h3><label class="branch-settings-line"><span>Items Link Applicable</span><input type="checkbox" name="items_link_applicable" value="1" <?=!empty($settings['items_link_applicable'])?'checked':''?>></label></div>
  </div>
  <div class="branch-modal-actions"><button type="submit" name="save_branch_settings" value="1"><i class="bi bi-floppy-fill"></i>Save [F10]</button><button type="button" data-branch-close="settings"><i class="bi bi-door-open-fill"></i>Exit</button></div>
 </form>
</section>

<script>
(function(){
 const form=document.getElementById('branchForm');
 const selection=document.getElementById('branchSelection'),selectionBackdrop=document.getElementById('branchSelectionBackdrop');
 const settings=document.getElementById('branchSettingsDialog'),settingsBackdrop=document.getElementById('branchSettingsBackdrop');
 const search=document.getElementById('branchSelectionSearch'),rows=[...document.querySelectorAll('#branchSelectionRows tr')];
 function openModal(which){if(which==='settings'){settings.hidden=false;settingsBackdrop.hidden=false;}else{selection.hidden=false;selectionBackdrop.hidden=false;search?.focus();}}
 function closeModal(which){if(which==='settings'){settings.hidden=true;settingsBackdrop.hidden=true;}else{selection.hidden=true;selectionBackdrop.hidden=true;}}
 document.querySelectorAll('[data-branch-close]').forEach(button=>button.addEventListener('click',()=>closeModal(button.dataset.branchClose)));
 if(<?=json_encode($showSelection)?>)openModal('selection');if(<?=json_encode($showSettings)?>)openModal('settings');
 search?.addEventListener('input',()=>{const query=search.value.toLowerCase();rows.forEach(row=>row.hidden=!row.dataset.search.includes(query));});
 rows.forEach(row=>row.addEventListener('click',()=>{rows.forEach(item=>item.style.background='');row.style.background='#ffe5a0';}));
 rows.forEach(row=>row.addEventListener('dblclick',()=>location.href=row.dataset.href));
 if(!form)return;
 const tabs=[...form.querySelectorAll('[data-tab]')],pages=[...form.querySelectorAll('[data-page]')],activeTab=document.getElementById('branchActiveTab');
 function showTab(name){tabs.forEach(tab=>{const active=tab.dataset.tab===name;tab.classList.toggle('is-active',active);tab.setAttribute('aria-selected',active?'true':'false');});pages.forEach(page=>page.hidden=page.dataset.page!==name);if(activeTab)activeTab.value=name;}
 showTab(<?=json_encode($activeTab)?>);tabs.forEach(tab=>tab.addEventListener('click',()=>showTab(tab.dataset.tab)));
 const restrictions=document.getElementById('branchRestrictions'),transferIn=document.getElementById('branchTransferIn'),transferOut=document.getElementById('branchTransferOut');
 function syncTransfer(){const enabled=!!restrictions?.checked;if(transferIn)transferIn.disabled=!enabled;if(transferOut)transferOut.disabled=!enabled;}
 restrictions?.addEventListener('change',syncTransfer);syncTransfer();
 document.getElementById('branchSettings')?.addEventListener('click',()=>openModal('settings'));
 document.getElementById('branchEdit')?.addEventListener('click',()=>location.href='/branches.php?add=1&select=1&business_id=<?=$businessId?>');
 const attachment=document.getElementById('branchAttachment'),attachButton=document.getElementById('branchAttach'),nameInput=document.getElementById('branchName');
 attachButton?.addEventListener('click',()=>{if(!nameInput?.value.trim()){alert('Name Cannot be blank');nameInput?.focus();return;}attachment?.click();});
 attachment?.addEventListener('change',()=>{if(attachment.files?.[0])attachButton.querySelector('span').textContent=attachment.files[0].name;});
 document.getElementById('branchClear')?.addEventListener('click',()=>{
  form.querySelectorAll('input:not([type=hidden]):not([type=checkbox]),textarea').forEach(input=>input.value='');
  form.querySelectorAll('input[type=checkbox]').forEach(box=>{box.checked=box.id==='branchTransferIn'||box.id==='branchTransferOut';});
  form.querySelector('[name=id]').value='0';form.querySelector('[name=opening_balance]').value='0.00';
  form.querySelector('[name=opening_balance_type]').value='Dr';form.querySelector('[name=country]').value='India';
  form.querySelector('[name=effective_date]').value=<?=json_encode(date('Y-m-d'))?>;document.getElementById('branchGroupUnder').selectedIndex=0;
  if(attachment)attachment.value='';attachButton.querySelector('span').textContent='Attach';showTab('basic');syncTransfer();
 });
 document.addEventListener('keydown',event=>{
  if(event.altKey||event.ctrlKey||event.metaKey)return;
  if(event.key==='F10'){event.preventDefault();if(!settings.hidden)settings.querySelector('button[name=save_branch_settings]')?.click();else form.requestSubmit(document.getElementById('branchSave'));}
  else if(event.key==='F2'){event.preventDefault();openModal('selection');}
  else if(event.key==='F12'){event.preventDefault();openModal('settings');}
  else if(event.key==='Escape'){if(!settings.hidden)closeModal('settings');else if(!selection.hidden)closeModal('selection');}
  else if(event.key==='Enter'&&selection&&!selection.hidden&&event.target===search){const visible=rows.filter(row=>!row.hidden);if(visible.length)location.href=visible[0].dataset.href;}
 });
 const win=document.getElementById('branchWindow'),surface=win?.parentElement,title=win?.querySelector('.br-titlebar'),desktop=()=>window.matchMedia('(min-width:821px)').matches;
 if(win&&surface&&title&&desktop()){
  const clamp=(v,min,max)=>Math.max(min,Math.min(max,v));
  title.addEventListener('pointerdown',event=>{
   if(!desktop()||event.button!==0||event.target.closest('a,button,input,select,textarea'))return;
   const origin={x:event.clientX,y:event.clientY,left:win.offsetLeft,top:win.offsetTop};title.setPointerCapture(event.pointerId);
   const move=e=>{const maxLeft=Math.max(0,surface.clientWidth-win.offsetWidth),maxTop=Math.max(0,surface.clientHeight-win.offsetHeight);win.style.left=clamp(origin.left+e.clientX-origin.x,0,maxLeft)+'px';win.style.top=clamp(origin.top+e.clientY-origin.y,0,maxTop)+'px';};
   const stop=()=>{title.removeEventListener('pointermove',move);title.removeEventListener('pointerup',stop);title.removeEventListener('pointercancel',stop);};
   title.addEventListener('pointermove',move);title.addEventListener('pointerup',stop);title.addEventListener('pointercancel',stop);event.preventDefault();
  });
  win.querySelectorAll('[data-resize]').forEach(handle=>handle.addEventListener('pointerdown',event=>{
   if(!desktop()||event.button!==0)return;
   const dir=handle.dataset.resize,o={x:event.clientX,y:event.clientY,left:win.offsetLeft,top:win.offsetTop,width:win.offsetWidth,height:win.offsetHeight};handle.setPointerCapture(event.pointerId);
   const move=e=>{
    const dx=e.clientX-o.x,dy=e.clientY-o.y;let left=o.left,top=o.top,width=o.width,height=o.height;
    if(dir.includes('e'))width=o.width+dx;if(dir.includes('s'))height=o.height+dy;
    if(dir.includes('w')){width=o.width-dx;left=o.left+dx;}if(dir.includes('n')){height=o.height-dy;top=o.top+dy;}
    width=Math.max(520,width);height=Math.max(480,height);if(dir.includes('w'))left=o.left+o.width-width;if(dir.includes('n'))top=o.top+o.height-height;
    width=Math.min(width,surface.clientWidth-Math.max(0,left));height=Math.min(height,surface.clientHeight-Math.max(0,top));
    left=clamp(left,0,Math.max(0,surface.clientWidth-width));top=clamp(top,0,Math.max(0,surface.clientHeight-height));
    win.style.left=left+'px';win.style.top=top+'px';win.style.width=width+'px';win.style.height=height+'px';
   };
   const stop=()=>{handle.removeEventListener('pointermove',move);handle.removeEventListener('pointerup',stop);handle.removeEventListener('pointercancel',stop);};
   handle.addEventListener('pointermove',move);handle.addEventListener('pointerup',stop);handle.addEventListener('pointercancel',stop);event.preventDefault();event.stopPropagation();
  }));
 }
})();
</script>
<script src="/includes/analytics.js" defer></script>
<script src="/assets/js/mobile-nav.js?v=1" defer></script>
<script src="/assets/js/mobile-cards.js?v=1" defer></script>
</body></html>
