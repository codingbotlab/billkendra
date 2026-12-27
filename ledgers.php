<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();
$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');
$q->bind_param('i',$uid);$q->execute();$rs=$q->get_result();while($r=$rs->fetch_assoc())$businesses[]=$r;$q->close();
if(!$businesses)bk_redirect('/businesses.php?add=1');
$owned=[];foreach($businesses as $b)$owned[(int)$b['id']]=(string)$b['business_name'];
$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);
if(!isset($owned[$businessId]))$businessId=(int)$businesses[0]['id'];
$_SESSION['bk_business_id']=$businessId;$businessName=$owned[$businessId];

/* Keep existing generic Ledger catalogue rows; extend the same table additively. */
$db->query("CREATE TABLE IF NOT EXISTS bk_master_catalogues(
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,
 business_id BIGINT UNSIGNED NOT NULL,master_type VARCHAR(30) NOT NULL,name VARCHAR(180) NOT NULL,
 code VARCHAR(80) NOT NULL DEFAULT '',value_text VARCHAR(255) DEFAULT NULL,rate DECIMAL(8,3) NOT NULL DEFAULT 0,
 decimal_places TINYINT UNSIGNED NOT NULL DEFAULT 2,prefix VARCHAR(30) DEFAULT NULL,suffix VARCHAR(30) DEFAULT NULL,
 next_number BIGINT UNSIGNED NOT NULL DEFAULT 1,is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT NULL,
 UNIQUE KEY uq_bk_master_scope(user_id,business_id,master_type,code),
 KEY idx_bk_master_name(user_id,business_id,master_type,name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$defs=[
'short_name'=>"VARCHAR(80) DEFAULT NULL",'group_under'=>"VARCHAR(120) DEFAULT NULL",
'opening_balance'=>"DECIMAL(14,2) NOT NULL DEFAULT 0",'opening_balance_type'=>"VARCHAR(2) NOT NULL DEFAULT 'Dr'",
'as_on_date'=>"DATE DEFAULT NULL",'pan'=>"VARCHAR(10) DEFAULT NULL",'dealer_type'=>"VARCHAR(60) DEFAULT NULL",
'state'=>"VARCHAR(100) DEFAULT NULL",'place_of_supply'=>"VARCHAR(100) DEFAULT NULL",'gstin'=>"VARCHAR(15) DEFAULT NULL",
'effective_date'=>"DATE DEFAULT NULL",'tin_no'=>"VARCHAR(30) DEFAULT NULL",'tcs_applicable'=>"TINYINT(1) NOT NULL DEFAULT 0",
'mail_name'=>"VARCHAR(180) DEFAULT NULL",'phone'=>"VARCHAR(30) DEFAULT NULL",'mobile'=>"VARCHAR(30) DEFAULT NULL",
'address1'=>"VARCHAR(255) DEFAULT NULL",'address2'=>"VARCHAR(255) DEFAULT NULL",'address3'=>"VARCHAR(255) DEFAULT NULL",
'area'=>"VARCHAR(120) DEFAULT NULL",'pin_code'=>"VARCHAR(12) DEFAULT NULL",'country'=>"VARCHAR(80) NOT NULL DEFAULT 'India'",
'mail_state'=>"VARCHAR(100) DEFAULT NULL",'city'=>"VARCHAR(120) DEFAULT NULL",'landmark'=>"VARCHAR(180) DEFAULT NULL",
'email'=>"VARCHAR(190) DEFAULT NULL",'bank_name'=>"VARCHAR(120) DEFAULT NULL",'bank_branch_code'=>"VARCHAR(40) DEFAULT NULL",
'bank_ifsc'=>"VARCHAR(20) DEFAULT NULL",'bank_account_name'=>"VARCHAR(180) DEFAULT NULL",
'bank_account_no'=>"VARCHAR(50) DEFAULT NULL",'bank_account_type'=>"VARCHAR(40) DEFAULT NULL",
'attachment_path'=>"VARCHAR(255) DEFAULT NULL"
];
$existing=[];$cr=$db->query('SHOW COLUMNS FROM bk_master_catalogues');
if(!$cr){http_response_code(500);exit('Ledger fields could not be checked.');}
while($c=$cr->fetch_assoc())$existing[(string)$c['Field']]=true;
$adds=[];foreach($defs as $column=>$definition)if(!isset($existing[$column]))$adds[]='ADD COLUMN '.$column.' '.$definition;
if($adds&&!$db->query('ALTER TABLE bk_master_catalogues '.implode(', ',$adds))&&(int)$db->errno!==1060){http_response_code(500);exit('Ledger form upgrade failed.');}
$db->query("UPDATE bk_master_catalogues SET short_name=code WHERE master_type='ledger' AND (short_name IS NULL OR TRIM(short_name)='') AND code<>''");

$groupOptions=['Bank Accounts','Cash-in-hand','Capital Account','Current Assets','Fixed Assets','Investments','Loans (Liability)',
'Current Liabilities','Duties & Taxes','Direct Expenses','Indirect Expenses','Direct Incomes','Indirect Incomes',
'Purchase Accounts','Sales Accounts','Sundry Debtors','Sundry Creditors','Stock-in-hand','Branch / Divisions',
'Suspense A/c','Misc. Expenses (ASSETS)'];
$gq=$db->prepare("SELECT name FROM bk_master_catalogues WHERE user_id=? AND business_id=? AND master_type='group' AND is_active=1 ORDER BY name");
if($gq){$gq->bind_param('ii',$uid,$businessId);$gq->execute();$gr=$gq->get_result();while($g=$gr->fetch_assoc())if(!in_array((string)$g['name'],$groupOptions,true))$groupOptions[]=(string)$g['name'];$gq->close();}
$groupOptions=array_values(array_unique($groupOptions));sort($groupOptions,SORT_NATURAL|SORT_FLAG_CASE);
$states=['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry'];
$error=isset($_GET['attachment_error'])?'Ledger saved, but its attachment could not be stored.':'';
$notice=isset($_GET['saved'])?'Ledger saved successfully.':'';
$editId=(int)($_GET['edit']??0);$editing=null;
if($editId>0){$q=$db->prepare("SELECT * FROM bk_master_catalogues WHERE id=? AND user_id=? AND business_id=? AND master_type='ledger' LIMIT 1");$q->bind_param('iii',$editId,$uid,$businessId);$q->execute();$editing=$q->get_result()->fetch_assoc();$q->close();if(!$editing){$editId=0;$error='Ledger record not found in this business.';}}

if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $id=(int)($_POST['id']??0);$name=trim((string)($_POST['name']??''));$short=trim((string)($_POST['short_name']??''));$group=trim((string)($_POST['group_under']??''));
 $opening=max(0,(float)($_POST['opening_balance']??0));$drcr=((string)($_POST['opening_balance_type']??'Dr'))==='Cr'?'Cr':'Dr';
 $pan=strtoupper(trim((string)($_POST['pan']??'')));$dealer=trim((string)($_POST['dealer_type']??''));$state=trim((string)($_POST['state']??''));$place=trim((string)($_POST['place_of_supply']??''));
 $gstin=strtoupper(trim((string)($_POST['gstin']??'')));$effective=trim((string)($_POST['effective_date']??date('Y-m-d')));$tin=trim((string)($_POST['tin_no']??''));$tcs=isset($_POST['tcs_applicable'])?1:0;
 $mailName=trim((string)($_POST['mail_name']??''));$phone=trim((string)($_POST['phone']??''));$mobile=trim((string)($_POST['mobile']??''));
 $address1=trim((string)($_POST['address1']??''));$address2=trim((string)($_POST['address2']??''));$address3=trim((string)($_POST['address3']??''));
 $area=trim((string)($_POST['area']??''));$pin=trim((string)($_POST['pin_code']??''));$country=trim((string)($_POST['country']??'India'));if($country==='')$country='India';
 $mailState=trim((string)($_POST['mail_state']??''));$city=trim((string)($_POST['city']??''));$landmark=trim((string)($_POST['landmark']??''));$email=trim((string)($_POST['email']??''));
 $bankName=trim((string)($_POST['bank_name']??''));$bankBranch=trim((string)($_POST['bank_branch_code']??''));$bankIfsc=strtoupper(trim((string)($_POST['bank_ifsc']??'')));
 $bankAccountName=trim((string)($_POST['bank_account_name']??''));$bankAccountNo=trim((string)($_POST['bank_account_no']??''));$bankAccountType=trim((string)($_POST['bank_account_type']??''));
 $attachmentPath=(string)($editing['attachment_path']??'');$uploadTemp='';$uploadExt='';
 if(isset($_FILES['ledger_attachment'])&&(int)($_FILES['ledger_attachment']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
  if((int)$_FILES['ledger_attachment']['error']!==UPLOAD_ERR_OK)$error='Ledger attachment upload failed.';
  elseif((int)$_FILES['ledger_attachment']['size']>5*1024*1024)$error='Attachment must be 5 MB or smaller.';
  else{$uploadTemp=(string)$_FILES['ledger_attachment']['tmp_name'];$finfo=new finfo(FILEINFO_MIME_TYPE);$mime=(string)$finfo->file($uploadTemp);$uploadExt=match($mime){'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp',default=>''};if($uploadExt==='')$error='Attach a PDF, JPG, PNG or WebP file.';}
 }
 if($error===''){
  if($name==='')$error='Ledger Name is required.';
  elseif($group===''||!in_array($group,$groupOptions,true))$error='Select a valid Group Under.';
  elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))$error='Enter a valid email address.';
  elseif($gstin!==''&&!preg_match('/^[0-9A-Z]{15}$/',$gstin))$error='GSTIN must contain 15 letters/numbers.';
  elseif($pan!==''&&!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/',$pan))$error='Enter a valid PAN number.';
  elseif($pin!==''&&!preg_match('/^[0-9]{6}$/',$pin))$error='PIN code must contain 6 digits.';
  elseif($effective!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$effective)||strtotime($effective)===false||date('Y-m-d',strtotime($effective))!==$effective))$error='Select a valid effective date.';
  elseif(!in_array($dealer,['','Regular','Composition','Unregistered','Consumer','SEZ Customer'],true))$error='Select a valid Dealer Type.';
  elseif(!in_array($bankAccountType,['','Savings Account','Current Account'],true))$error='Select a valid Account Type.';
  elseif($id>0){$q=$db->prepare("SELECT id FROM bk_master_catalogues WHERE id=? AND user_id=? AND business_id=? AND master_type='ledger' LIMIT 1");$q->bind_param('iii',$id,$uid,$businessId);$q->execute();$ok=(bool)$q->get_result()->fetch_assoc();$q->close();if(!$ok)$error='Ledger record is not available in this business.';}
  if($error===''&&$id===0&&$short!==''){$q=$db->prepare("SELECT id FROM bk_master_catalogues WHERE user_id=? AND business_id=? AND master_type='ledger' AND LOWER(TRIM(short_name))=LOWER(TRIM(?)) LIMIT 1");if($q){$q->bind_param('iis',$uid,$businessId,$short);$q->execute();$dup=(bool)$q->get_result()->fetch_assoc();$q->close();if($dup)$error='This Short Name already exists.';}}
  if($error===''){$q=$db->prepare("SELECT id FROM bk_master_catalogues WHERE user_id=? AND business_id=? AND master_type='ledger' AND LOWER(TRIM(name))=LOWER(TRIM(?)) AND id<>? LIMIT 1");if($q){$q->bind_param('iisi',$uid,$businessId,$name,$id);$q->execute();$dup=(bool)$q->get_result()->fetch_assoc();$q->close();if($dup)$error='This Ledger Name already exists.';}}
 }
 if($error===''){
  $code=(string)($editing['code']??'');
  if($id===0||$code===''){$code=$short!==''?strtoupper(preg_replace('/[^A-Z0-9_-]/i','',$short)):'';if($code==='')$code='LG-'.strtoupper(bin2hex(random_bytes(5)));}
  $data=['name'=>$name,'code'=>$code,'short_name'=>$short,'group_under'=>$group,'opening_balance'=>(string)$opening,'opening_balance_type'=>$drcr,'as_on_date'=>date('Y-m-d',strtotime((int)date('n')<4?((int)date('Y')-1).'-04-01':date('Y').'-04-01')),
   'pan'=>$pan,'dealer_type'=>$dealer,'state'=>$state,'place_of_supply'=>$place,'gstin'=>$gstin,'effective_date'=>$effective!==''?$effective:null,'tin_no'=>$tin,'tcs_applicable'=>$tcs,
   'mail_name'=>$mailName,'phone'=>$phone,'mobile'=>$mobile,'address1'=>$address1,'address2'=>$address2,'address3'=>$address3,'area'=>$area,'pin_code'=>$pin,'country'=>$country,
   'mail_state'=>$mailState,'city'=>$city,'landmark'=>$landmark,'email'=>$email,'bank_name'=>$bankName,'bank_branch_code'=>$bankBranch,'bank_ifsc'=>$bankIfsc,
   'bank_account_name'=>$bankAccountName,'bank_account_no'=>$bankAccountNo,'bank_account_type'=>$bankAccountType,'attachment_path'=>$attachmentPath];
  $types=['name'=>'s','code'=>'s','short_name'=>'s','group_under'=>'s','opening_balance'=>'d','opening_balance_type'=>'s','as_on_date'=>'s',
   'pan'=>'s','dealer_type'=>'s','state'=>'s','place_of_supply'=>'s','gstin'=>'s','effective_date'=>'s','tin_no'=>'s','tcs_applicable'=>'i',
   'mail_name'=>'s','phone'=>'s','mobile'=>'s','address1'=>'s','address2'=>'s','address3'=>'s','area'=>'s','pin_code'=>'s','country'=>'s','mail_state'=>'s',
   'city'=>'s','landmark'=>'s','email'=>'s','bank_name'=>'s','bank_branch_code'=>'s','bank_ifsc'=>'s','bank_account_name'=>'s','bank_account_no'=>'s','bank_account_type'=>'s','attachment_path'=>'s'];
  $fields=array_keys($data);$ts=implode('',array_map(static fn($f)=>$types[$f],$fields));$savedId=0;
  if($id>0){$set=implode(',',array_map(static fn($f)=>$f.'=?',$fields));$q=$db->prepare("UPDATE bk_master_catalogues SET ".$set.",updated_at=NOW() WHERE id=? AND user_id=? AND business_id=? AND master_type='ledger'");
   if(!$q)$error='Ledger update could not be prepared: '.$db->error;else{$vals=array_merge([$ts.'iii'],array_values($data),[$id,$uid,$businessId]);$refs=[];foreach($vals as $k=>&$v)$refs[$k]=&$v;unset($v);call_user_func_array([$q,'bind_param'],$refs);if(!$q->execute())$error='Ledger update failed: '.$q->error;else$savedId=$id;$q->close();}
  }else{$columns=array_merge(['user_id','business_id','master_type'],$fields);$q=$db->prepare('INSERT INTO bk_master_catalogues ('.implode(',',$columns).') VALUES ('.implode(',',array_fill(0,count($columns),'?')).')');
   if(!$q)$error='Ledger save could not be prepared: '.$db->error;else{$vals=array_merge(['iiis'.$ts],[$uid,$businessId,'ledger'],array_values($data));$refs=[];foreach($vals as $k=>&$v)$refs[$k]=&$v;unset($v);call_user_func_array([$q,'bind_param'],$refs);if(!$q->execute())$error='Ledger save failed: '.$q->error;else$savedId=(int)$q->insert_id;$q->close();}
  }
  $attachProblem=false;
  if($error===''&&$savedId>0&&$uploadTemp!==''&&$uploadExt!==''){$dir=__DIR__.'/uploads/ledgers/'.$uid;if(!is_dir($dir)&&!@mkdir($dir,0755,true)&&!is_dir($dir))$attachProblem=true;else{$file=bin2hex(random_bytes(12)).'.'.$uploadExt;if(!move_uploaded_file($uploadTemp,$dir.'/'.$file))$attachProblem=true;else{$path='/uploads/ledgers/'.$uid.'/'.$file;$q=$db->prepare("UPDATE bk_master_catalogues SET attachment_path=? WHERE id=? AND user_id=? AND business_id=? AND master_type='ledger'");if($q){$q->bind_param('siii',$path,$savedId,$uid,$businessId);$q->execute();$q->close();}}}}
  if($error===''&&$savedId>0){$url='/ledgers.php?business_id='.$businessId.'&saved=1'.($attachProblem?'&attachment_error=1':'');if((string)($_POST['save_mode']??'close')==='stay')$url.=$id>0?'&edit='.$savedId:'&add=1';bk_redirect($url);}
 }
}

$show=isset($_GET['add'])||$editId>0||($error!==''&&$_SERVER['REQUEST_METHOD']==='POST');
$q=$db->prepare("SELECT * FROM bk_master_catalogues WHERE user_id=? AND business_id=? AND master_type='ledger' ORDER BY name,id");
$q->bind_param('ii',$uid,$businessId);$q->execute();$rs=$q->get_result();$rows=[];while($r=$rs->fetch_assoc())$rows[]=$r;$q->close();
$cities=[];foreach(['bk_customers','bk_suppliers','bk_branches'] as $table){$q=$db->prepare("SELECT DISTINCT city FROM ".$table." WHERE user_id=? AND business_id=? AND COALESCE(TRIM(city),'')<>'' ORDER BY city");if($q){$q->bind_param('ii',$uid,$businessId);$q->execute();$rs=$q->get_result();while($r=$rs->fetch_assoc())$cities[]=(string)$r['city'];$q->close();}}
$chosen=(string)($_POST['city']??($editing['city']??''));if($chosen!=='')$cities[]=$chosen;$cities=array_values(array_unique($cities));sort($cities,SORT_NATURAL|SORT_FLAG_CASE);
$value=static function(string $k,$fallback='')use($editing):string{if(array_key_exists($k,$_POST))return(string)($_POST[$k]??'');if($editing!==null&&array_key_exists($k,$editing))return(string)($editing[$k]??'');return(string)$fallback;};
$checked=static function(string $k)use($editing):bool{if(array_key_exists($k,$_POST))return isset($_POST[$k]);return $editing!==null?(int)($editing[$k]??0)===1:false;};
$fiscalYear=(int)date('n')<4?(int)date('Y')-1:(int)date('Y');$asOn='01/04/'.$fiscalYear;
$showSelection=isset($_GET['select']);$activeTab=(string)($_POST['active_tab']??$_GET['tab']??'basic');if(!in_array($activeTab,['basic','mailing','bank'],true))$activeTab='basic';
?>
<!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php';?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Ledger | BillKendra</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"><link rel="stylesheet" href="/assets/css/responsive.css?v=3">
<style>
*{box-sizing:border-box}html,body{min-height:100%;margin:0;background:#dceef7;color:#111;font:12px Tahoma,"Segoe UI",Arial,sans-serif}body{display:flex;flex-direction:column}
.top{height:58px;flex:0 0 58px;display:flex;align-items:center;padding:0 22px;background:#cfe7f4;border-bottom:1px solid #9fc5da}.logo{font-size:19px;font-weight:800;color:#111;text-decoration:none}.logo b{color:#176b4b}.right{margin-left:auto}.right a{color:#111;text-decoration:none}
.wrap{flex:1 0 auto;width:100%;padding:18px 20px;background:#dceef7}.head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px 15px;margin-bottom:14px;background:linear-gradient(#fafdff,#d8ebf6);border:1px solid #9fc5da}.head h1{margin:0;color:#102b3b;font:700 23px Tahoma,Arial}.scope{display:flex;align-items:center;gap:9px;flex-wrap:wrap}.scope label{font-weight:700}.scope select{min-width:220px;height:34px;padding:4px 8px;border:1px solid #8fb6ca;background:#fff;font:12px Tahoma,Arial}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:35px;padding:7px 12px;border:1px solid #8fb9d1;background:linear-gradient(#f8fbff,#d8e9f8);color:#153b5e;font:700 12px Tahoma,Arial;text-decoration:none;cursor:pointer}.notice,.error{padding:9px 12px;margin:0 0 10px;border:1px solid #9fc5da;background:#eaf5fb;color:#17384a}.error{border-color:#d99a92;background:#fff0ee;color:#8a2921}
.panel{width:100%;padding:12px;background:#f7fbfe;border:1px solid #9fc5da}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:720px}th,td{text-align:left;padding:9px;border-bottom:1px solid #d8e8f1;font-size:12px}th{background:#dceef7;color:#17384a}td strong{font-size:12px}.row-action{display:inline-flex;align-items:center;gap:5px;min-height:30px;padding:5px 8px;border:1px solid #a8c7d9;background:#eaf5fb;color:#111;font:700 11px Tahoma,Arial;text-decoration:none;cursor:pointer}.empty{text-align:center;padding:34px;color:#536a78}
.form-screen{display:none}body.ledger-entry-active{overflow:hidden!important}body.ledger-entry-active .form-screen{position:fixed;inset:88px var(--bk-qb-rail,194px) 28px 0!important;z-index:80!important;display:block!important;overflow:hidden!important;padding:8px!important;background:#898989!important}
.ledger-window{position:absolute;left:8px;top:8px;display:flex;flex-direction:column;width:545px;height:570px;min-width:520px;min-height:480px;max-width:calc(100% - 16px);max-height:calc(100% - 16px);overflow:hidden;background:#c1dcf8;border:1px solid #547fa6;box-shadow:2px 4px 12px #1115}
.lg-titlebar{cursor:move;touch-action:none;user-select:none;height:40px;min-height:40px;display:flex;align-items:center;justify-content:space-between;padding:0 9px;background:linear-gradient(#7db9ec,#3c8ed1 50%,#1768b1);border-bottom:1px solid #145b9a;color:#fff;font:700 16px Tahoma,Arial;cursor:move;user-select:none;touch-action:none}.lg-titlebar a{display:flex;align-items:center;justify-content:center;width:25px;height:25px;color:#fff;text-decoration:none}
.lg-form{display:flex;flex:1;min-height:0;flex-direction:column;margin:0}.lg-workspace{display:grid;grid-template-columns:minmax(0,1fr) 82px;gap:5px;flex:1;min-height:0;padding:5px}.lg-main{display:flex;flex-direction:column;min-width:0;min-height:0;border:1px solid #8daecf;background:#c7dffc}
.lg-tabs{height:32px;min-height:32px;display:flex;gap:2px;padding:3px 4px 0;background:#d7e9fb;border-bottom:1px solid #91b1d0}.lg-tab{padding:5px 9px;border:1px solid transparent;border-bottom:0;background:transparent;color:#183d5c;font:11px Tahoma,Arial;white-space:nowrap;cursor:pointer}.lg-tab.is-active{background:#f3f8ff;border-color:#91b1d0;font-weight:700}
.lg-pages{flex:1;min-height:0;overflow:auto;padding:7px;background:#c4dcfa}.lg-page[hidden]{display:none!important}.lg-row{display:grid;grid-template-columns:92px minmax(0,1fr);align-items:center;gap:5px;margin:4px 2px}
.lg-row>label,.lg-grid>label,.lg-mailgrid>label,.lg-bankgrid>label{color:#173753;font:11px Tahoma,Arial}
.lg-row input:not([type=checkbox]),.lg-row select,.lg-grid input:not([type=checkbox]),.lg-grid select,.lg-mailgrid input:not([type=checkbox]),.lg-mailgrid select,.lg-bankgrid input,.lg-bankgrid select{width:100%;min-width:0;height:23px;min-height:23px;padding:2px 5px;border:1px solid #83a6c9;background:#fff;color:#111;font:12px Tahoma,Arial}
.lg-inline{display:flex;align-items:center;gap:6px;min-width:0}.lg-inline>input{flex:1;width:10px}.lg-inline .lg-number{max-width:105px}.lg-inline .lg-drcr{width:42px;flex:0 0 42px}
.lg-group{margin:7px 0 0;padding:6px 7px 7px;border:1px solid #8daecf;min-width:0}.lg-group legend{padding:0 4px;color:#173e61;font:700 11px Tahoma,Arial}.lg-grid{display:grid;grid-template-columns:56px minmax(0,1fr) 78px minmax(0,1fr);align-items:center;gap:5px 6px}
.lg-mailgrid{display:grid;grid-template-columns:65px minmax(0,1fr) 32px 90px;align-items:center;gap:6px 5px}.lg-mailgrid .lg-spanall{grid-column:2/5}.lg-mailgrid .lg-phonepair{display:flex;gap:5px;grid-column:2/5}.lg-mailgrid .lg-phonepair input{flex:1;min-width:0}
.lg-bankgrid{display:grid;grid-template-columns:90px minmax(0,1fr);gap:8px 7px;align-items:center}
.lg-side-actions{display:flex;flex-direction:column;gap:4px;padding-bottom:4px}.lg-side-actions button{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;width:100%;height:58px;min-height:58px;padding:4px 2px;border:1px solid #8ba9c4;background:linear-gradient(#f7fbff,#d5e6f7);color:#133e65;font:10px Tahoma,Arial;cursor:pointer}
.lg-side-actions button i{font-size:22px;line-height:1;color:#1665a5!important}.lg-side-actions button small{position:absolute;top:2px;left:4px;color:#9b2929;font:700 9px Tahoma,Arial}
.lg-bottom-actions{height:67px;min-height:67px;display:flex;justify-content:flex-end;align-items:center;gap:5px;margin:0 5px;padding:4px 7px;border-top:1px solid #85a8c9;background:#c4dcfa}.lg-bottom-actions button,.lg-bottom-actions a{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;min-width:76px;height:58px;padding:4px;border:1px solid #8ba9c4;background:linear-gradient(#f8fbff,#d8e9f8);color:#153b5e;text-decoration:none;font:10px Tahoma,Arial;cursor:pointer}.lg-bottom-actions i{font-size:21px;line-height:1;color:#155f9c!important}.lg-bottom-actions small{position:absolute;top:2px;left:4px;color:#a22c2c;font:700 9px Tahoma,Arial}
.ledger-modal-backdrop{position:fixed;inset:0;z-index:12500;background:#0005}.ledger-modal{position:fixed;z-index:12501;top:105px;left:35px;width:430px;height:405px;max-width:calc(100vw - 20px);background:#c6dcf8;border:1px solid #668fb5;box-shadow:2px 4px 10px #0005;font:12px Tahoma,Arial}.ledger-modal[hidden],.ledger-modal-backdrop[hidden]{display:none!important}
.ledger-modal-title{height:40px;display:flex;align-items:center;justify-content:space-between;padding:0 7px;background:linear-gradient(#87c4f0,#176eb6);color:#fff;font-size:17px;font-weight:700}.ledger-modal-title button{border:0;background:transparent;color:#fff;font-size:20px;cursor:pointer}.ledger-modal-body{padding:12px 13px}
.ledger-select-search{height:28px;width:100%;margin-bottom:2px;padding:2px 5px;border:1px solid #91afd0;font:12px Tahoma,Arial}.ledger-select-grid{height:320px;overflow:auto;background:#fff;border:1px solid #9ab3d0}.ledger-select-grid table{width:100%;min-width:0;border-collapse:collapse;font:12px Tahoma,Arial}
.ledger-select-grid th{height:27px;position:sticky;top:0;background:#d4e5f8;border:1px solid #9db5d0;font-weight:400}.ledger-select-grid td{height:25px;padding:3px 7px;border:1px solid #e0e8ef}.ledger-select-grid tbody tr{cursor:pointer}.ledger-select-grid tbody tr:hover{background:#fff1c8}
.lg-message{padding:5px 8px;margin:4px 5px 0;border:1px solid #8eaac0;font:11px Tahoma,Arial}.lg-message.error{background:#fff0ed;color:#8b241e;border-color:#d89f99}
@media(max-width:820px){body.ledger-entry-active .form-screen{inset:0!important;z-index:10000!important;padding:0!important;background:#898989!important}.ledger-window{position:relative!important;left:auto!important;top:auto!important;width:100%!important;height:100dvh!important;max-height:100dvh!important;min-width:0!important;min-height:0!important;border:0!important}.lg-titlebar{height:48px;min-height:48px;padding:0 12px}.lg-workspace{grid-template-columns:minmax(0,1fr);grid-template-rows:minmax(0,1fr) auto;gap:4px;padding:4px}.lg-side-actions{flex-direction:row;overflow-x:auto;padding:0 0 2px}.lg-side-actions button{flex:0 0 72px;height:54px;min-height:54px}.lg-pages{padding:9px}
.lg-row input:not([type=checkbox]),.lg-row select,.lg-grid input:not([type=checkbox]),.lg-grid select,.lg-mailgrid input:not([type=checkbox]),.lg-mailgrid select,.lg-bankgrid input,.lg-bankgrid select{height:38px;min-height:38px;font-size:14px;padding:6px 8px}
.lg-grid{grid-template-columns:70px minmax(0,1fr)}.lg-mailgrid{grid-template-columns:65px minmax(0,1fr)}.lg-mailgrid .lg-spanall,.lg-mailgrid .lg-phonepair{grid-column:2}.lg-bankgrid{grid-template-columns:90px minmax(0,1fr)}
.lg-bottom-actions{height:66px;min-height:66px;gap:4px;margin:0;padding:3px}.lg-bottom-actions button,.lg-bottom-actions a{flex:1;min-width:0;height:57px}
.ledger-modal{top:8px;left:8px;width:calc(100vw - 16px);height:calc(100dvh - 16px);max-width:none;overflow:auto}.ledger-select-grid{height:calc(100dvh - 145px)}}
@media(max-width:440px){.lg-row{grid-template-columns:1fr}.lg-grid,.lg-mailgrid{grid-template-columns:1fr}.lg-mailgrid .lg-spanall,.lg-mailgrid .lg-phonepair{grid-column:1}.lg-tabs{gap:0;padding-left:2px}.lg-tab{padding:5px 7px;font-size:10px}.lg-inline{flex-wrap:wrap}}
@media print{.form-screen,.ledger-modal,.ledger-modal-backdrop{display:none!important}}
</style></head><body class="<?=$show?'ledger-entry-active':''?>">
<header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></span></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap">
 <div class="head"><h1>Ledger Master</h1><div class="scope"><form method="get"><label for="ledgerBusiness">Business</label><select id="ledgerBusiness" name="business_id" onchange="this.form.submit()"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></form><span><?=count($rows)?> Ledgers</span><a class="btn" href="/ledgers.php?add=1&amp;business_id=<?=$businessId?>"><i class="bi bi-plus-lg"></i>Create Ledger</a></div></div>
 <?php if($notice!==''):?><div class="notice"><?=bk_e($notice)?></div><?php endif;?><?php if($error!==''&&!$show):?><div class="error"><?=bk_e($error)?></div><?php endif;?>
 <section class="panel"><?php if(!$rows):?><div class="empty">No Ledger records found. Use Create Ledger to add the first one.</div><?php else:?><div class="tablewrap"><table><thead><tr><th>Ledger Name</th><th>Short Name</th><th>Group Under</th><th>Opening Balance</th><th>Actions</th></tr></thead><tbody>
 <?php foreach($rows as $row):?><tr><td><strong><?=bk_e($row['name'])?></strong></td><td><?=bk_e((string)($row['short_name']??''))?></td><td><?=bk_e((string)($row['group_under']??''))?></td><td><?=bk_e((string)($row['opening_balance_type']??'Dr'))?> <?=number_format((float)($row['opening_balance']??0),2)?></td><td><a class="row-action" href="/ledgers.php?business_id=<?=$businessId?>&amp;edit=<?=(int)$row['id']?>"><i class="bi bi-pencil"></i>Edit</a></td></tr><?php endforeach;?>
 </tbody></table></div><?php endif;?></section>
</main>

<?php if($show):?><div class="form-screen"><section class="ledger-window" id="ledgerWindow" role="dialog" aria-label="Ledger Creation">
 <div class="lg-titlebar" id="ledgerWindowTitle"><strong>Ledger Creation</strong><a href="/ledgers.php?business_id=<?=$businessId?>" aria-label="Exit" title="Exit"><i class="bi bi-x-lg"></i></a></div>
 <form method="post" id="ledgerForm" class="lg-form" enctype="multipart/form-data" autocomplete="off">
  <input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>"><input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="active_tab" id="ledgerActiveTab" value="<?=bk_e($activeTab)?>">
  <?php if($error!==''):?><div class="lg-message error"><?=bk_e($error)?></div><?php endif;?>
  <div class="lg-workspace"><div class="lg-main">
   <div class="lg-tabs" role="tablist"><button type="button" class="lg-tab is-active" data-tab="basic">Basic Info</button><button type="button" class="lg-tab" data-tab="mailing">Mailing Details</button><button type="button" class="lg-tab" data-tab="bank">Bank Details</button></div>
   <div class="lg-pages">
    <section class="lg-page" data-page="basic">
     <div class="lg-row"><label for="ledgerName">Ledger Name</label><input id="ledgerName" name="name" maxlength="180" required value="<?=bk_e($value('name'))?>"></div>
     <div class="lg-row"><label for="ledgerShortName">Short Name</label><input id="ledgerShortName" name="short_name" maxlength="80" placeholder="Short Name" value="<?=bk_e($value('short_name'))?>"></div>
     <div class="lg-row"><label for="ledgerGroup">Group Under</label><select id="ledgerGroup" name="group_under" required><option value=""></option><?php foreach($groupOptions as $group):?><option value="<?=bk_e($group)?>" <?=$value('group_under')===$group?'selected':''?>><?=bk_e($group)?></option><?php endforeach;?></select></div>
     <div class="lg-row"><label for="ledgerOpening">Opening Balance</label><div class="lg-inline"><input class="lg-number" type="number" min="0" step="0.01" id="ledgerOpening" name="opening_balance" value="<?=bk_e($value('opening_balance','0.00'))?>"><select class="lg-drcr" name="opening_balance_type"><option value="Dr" <?=$value('opening_balance_type','Dr')==='Dr'?'selected':''?>>Dr</option><option value="Cr" <?=$value('opening_balance_type','Dr')==='Cr'?'selected':''?>>Cr</option></select><span>(as on <?=bk_e($asOn)?>)</span></div></div>
     <fieldset class="lg-group"><legend>Tax Registration Details</legend><div class="lg-grid">
      <label for="ledgerPan">PAN</label><input id="ledgerPan" name="pan" maxlength="10" value="<?=bk_e($value('pan'))?>">
      <label for="ledgerDealer">Dealer Type</label><select id="ledgerDealer" name="dealer_type"><option value=""></option><?php foreach(['Regular','Composition','Unregistered','Consumer','SEZ Customer'] as $option):?><option value="<?=bk_e($option)?>" <?=$value('dealer_type')===$option?'selected':''?>><?=bk_e($option)?></option><?php endforeach;?></select>
      <label for="ledgerState">State</label><select id="ledgerState" name="state"><option value=""></option><?php foreach($states as $option):?><option value="<?=bk_e($option)?>" <?=$value('state')===$option?'selected':''?>><?=bk_e($option)?></option><?php endforeach;?></select>
      <label for="ledgerPlace">Place of Supply</label><select id="ledgerPlace" name="place_of_supply"><option value=""></option><?php foreach($states as $option):?><option value="<?=bk_e($option)?>" <?=$value('place_of_supply')===$option?'selected':''?>><?=bk_e($option)?></option><?php endforeach;?></select>
      <label for="ledgerGstin">GSTIN</label><input id="ledgerGstin" name="gstin" maxlength="15" value="<?=bk_e($value('gstin'))?>">
      <label for="ledgerEffective">Effective Date</label><input id="ledgerEffective" type="date" name="effective_date" value="<?=bk_e($value('effective_date',date('Y-m-d')))?>">
      <label for="ledgerTin">TIN No.</label><input id="ledgerTin" name="tin_no" maxlength="30" value="<?=bk_e($value('tin_no'))?>">
      <span></span><label class="lg-check"><input type="checkbox" name="tcs_applicable" value="1" <?=$checked('tcs_applicable')?'checked':''?>>Tax Collected at Source (TCS) Applicable</label>
     </div></fieldset>
    </section>
    <section class="lg-page" data-page="mailing" hidden><div class="lg-mailgrid">
     <label for="ledgerMailName">Name</label><input id="ledgerMailName" name="mail_name" value="<?=bk_e($value('mail_name',$editing['name']??''))?>">
     <label>Address</label><input class="lg-spanall" name="address1" value="<?=bk_e($value('address1'))?>">
     <span></span><input class="lg-spanall" name="address2" value="<?=bk_e($value('address2'))?>">
     <span></span><input class="lg-spanall" name="address3" value="<?=bk_e($value('address3'))?>">
     <label for="ledgerArea">Area</label><input id="ledgerArea" name="area" value="<?=bk_e($value('area'))?>">
     <label for="ledgerPin">Pin</label><input id="ledgerPin" name="pin_code" maxlength="6" value="<?=bk_e($value('pin_code'))?>">
     <label for="ledgerCountry">Country</label><select id="ledgerCountry" name="country"><option value="India" <?=$value('country','India')==='India'?'selected':''?>>India</option><option value="Other" <?=$value('country')==='Other'?'selected':''?>>Other</option></select>
     <label for="ledgerMailState">State</label><select id="ledgerMailState" name="mail_state"><option value=""></option><?php foreach($states as $option):?><option value="<?=bk_e($option)?>" <?=$value('mail_state',$value('state'))===$option?'selected':''?>><?=bk_e($option)?></option><?php endforeach;?></select>
     <label for="ledgerCity">City</label><select id="ledgerCity" name="city"><option value=""></option><?php foreach($cities as $option):?><option value="<?=bk_e($option)?>" <?=$value('city')===$option?'selected':''?>><?=bk_e($option)?></option><?php endforeach;?></select>
     <label>Phone/Mobile</label><div class="lg-phonepair"><input name="phone" aria-label="Phone" value="<?=bk_e($value('phone'))?>"><input name="mobile" aria-label="Mobile" value="<?=bk_e($value('mobile'))?>"></div>
     <label for="ledgerLandmark">Landmark</label><input id="ledgerLandmark" class="lg-spanall" name="landmark" value="<?=bk_e($value('landmark'))?>">
     <label for="ledgerEmail">Email</label><input id="ledgerEmail" type="email" class="lg-spanall" name="email" value="<?=bk_e($value('email'))?>">
    </div></section>
    <section class="lg-page" data-page="bank" hidden><div class="lg-bankgrid">
     <label for="ledgerBank">Bank Name</label><input id="ledgerBank" name="bank_name" value="<?=bk_e($value('bank_name'))?>">
     <label for="ledgerBranchCode">Branch Code</label><input id="ledgerBranchCode" name="bank_branch_code" value="<?=bk_e($value('bank_branch_code'))?>">
     <label for="ledgerIFSC">IFSC Code</label><input id="ledgerIFSC" name="bank_ifsc" maxlength="11" value="<?=bk_e($value('bank_ifsc'))?>">
     <label for="ledgerAccountName">Account Name</label><input id="ledgerAccountName" name="bank_account_name" value="<?=bk_e($value('bank_account_name'))?>">
     <label for="ledgerAccountNo">Account No.</label><input id="ledgerAccountNo" name="bank_account_no" value="<?=bk_e($value('bank_account_no'))?>">
     <label for="ledgerAccountType">Account Type</label><select id="ledgerAccountType" name="bank_account_type"><option value=""></option><option value="Savings Account" <?=$value('bank_account_type')==='Savings Account'?'selected':''?>>Savings Account</option><option value="Current Account" <?=$value('bank_account_type')==='Current Account'?'selected':''?>>Current Account</option></select>
    </div></section>
   </div>
  </div>
  <aside class="lg-side-actions"><button type="button" id="ledgerEdit"><small>F2</small><i class="bi bi-pencil-fill"></i><span>Edit</span></button><button type="button" id="ledgerAttach"><i class="bi bi-paperclip"></i><span>Attach</span></button><input type="file" id="ledgerAttachment" name="ledger_attachment" accept=".pdf,.jpg,.jpeg,.png,.webp" hidden></aside>
  </div>
  <div class="lg-bottom-actions"><button type="submit" name="save_mode" value="stay" id="ledgerSave"><small>F10</small><i class="bi bi-floppy-fill"></i><span>Save</span></button><button type="submit" name="save_mode" value="close"><i class="bi bi-floppy"></i><i class="bi bi-box-arrow-right"></i><span>Save and Close</span></button><button type="button" id="ledgerClear"><i class="bi bi-scissors"></i><span>Clear</span></button><a href="/ledgers.php?business_id=<?=$businessId?>"><i class="bi bi-door-open-fill"></i><span>Exit</span></a></div>
 </form>
</section></div><?php endif;?>

<div class="ledger-modal-backdrop" id="ledgerSelectionBackdrop" <?=($showSelection?'':'hidden')?>></div>
<section class="ledger-modal" id="ledgerSelection" aria-label="Ledger Selection" <?=($showSelection?'':'hidden')?>>
 <div class="ledger-modal-title"><span>Ledger Selection</span><button type="button" data-ledger-close>×</button></div>
 <div class="ledger-modal-body"><input type="search" id="ledgerSelectionSearch" class="ledger-select-search" aria-label="Search Ledger" autocomplete="off"><div class="ledger-select-grid"><table><thead><tr><th>Ledger Name</th><th>Group Under</th></tr></thead><tbody id="ledgerSelectionRows">
 <?php foreach($rows as $row):?><tr data-search="<?=bk_e(strtolower((string)$row['name'].' '.(string)($row['group_under']??'')))?>" data-href="/ledgers.php?business_id=<?=$businessId?>&amp;edit=<?=(int)$row['id']?>"><td><?=bk_e($row['name'])?></td><td><?=bk_e((string)($row['group_under']??''))?></td></tr><?php endforeach;?>
 </tbody></table><?php if(!$rows):?><div class="empty">No Ledger records found.</div><?php endif;?></div></div>
</section>

<script>
(function(){
 const form=document.getElementById('ledgerForm'),selection=document.getElementById('ledgerSelection'),backdrop=document.getElementById('ledgerSelectionBackdrop'),search=document.getElementById('ledgerSelectionSearch'),rows=[...document.querySelectorAll('#ledgerSelectionRows tr')];
 function openSelection(){selection.hidden=false;backdrop.hidden=false;search?.focus();}
 function closeSelection(){selection.hidden=true;backdrop.hidden=true;}
 document.querySelector('[data-ledger-close]')?.addEventListener('click',closeSelection);
 if(<?=json_encode($showSelection)?>)openSelection();
 search?.addEventListener('input',()=>{const term=search.value.toLowerCase();rows.forEach(row=>row.hidden=!row.dataset.search.includes(term));});
 rows.forEach(row=>row.addEventListener('click',()=>{rows.forEach(item=>item.style.background='');row.style.background='#ffe5a0';}));
 rows.forEach(row=>row.addEventListener('dblclick',()=>location.href=row.dataset.href));

 // Desktop MDI window drag and resize (QuickBill-style).
 const win=document.getElementById('ledgerWindow'),title=document.getElementById('ledgerWindowTitle');
 if(win&&title&&window.matchMedia('(min-width:821px)').matches){
  let mode='',sx=0,sy=0,left=0,top=0,width=0,height=0;
  title.addEventListener('pointerdown',e=>{
   if(e.target.closest('a,button,input,select'))return;
   const r=win.getBoundingClientRect(),parent=win.parentElement.getBoundingClientRect();mode='move';sx=e.clientX;sy=e.clientY;left=r.left-parent.left;top=r.top-parent.top;
   title.setPointerCapture(e.pointerId);e.preventDefault();
  });
  title.addEventListener('pointermove',e=>{
   if(mode!=='move')return;
   const parent=win.parentElement.getBoundingClientRect();
   const maxLeft=Math.max(0,parent.width-win.offsetWidth),maxTop=Math.max(0,parent.height-win.offsetHeight);
   win.style.left=Math.max(0,Math.min(maxLeft,left+e.clientX-sx))+'px';
   win.style.top=Math.max(0,Math.min(maxTop,top+e.clientY-sy))+'px';
  });
  title.addEventListener('pointerup',()=>{mode='';});
  title.addEventListener('pointercancel',()=>{mode='';});
  ['n','s','e','w','ne','nw','se','sw'].forEach(dir=>{
   const h=document.createElement('div');h.className='lg-resize '+dir;h.setAttribute('aria-hidden','true');win.appendChild(h);
   Object.assign(h.style,{position:'absolute',zIndex:'20',background:'transparent',touchAction:'none'});
   if(dir.includes('n'))Object.assign(h.style,{top:'0',height:'9px'});
   if(dir.includes('s'))Object.assign(h.style,{bottom:'0',height:'9px'});
   if(dir.includes('e'))Object.assign(h.style,{right:'0',width:'9px'});
   if(dir.includes('w'))Object.assign(h.style,{left:'0',width:'9px'});
   if(dir==='n'||dir==='s')Object.assign(h.style,{left:'12px',right:'12px',cursor:'ns-resize'});
   if(dir==='e'||dir==='w')Object.assign(h.style,{top:'12px',bottom:'12px',cursor:'ew-resize'});
   if(dir.length===2)Object.assign(h.style,{width:'14px',height:'14px',cursor:dir==='ne'||dir==='sw'?'nesw-resize':'nwse-resize'});
   if(dir==='ne')Object.assign(h.style,{top:'0',right:'0'});
   if(dir==='nw')Object.assign(h.style,{top:'0',left:'0'});
   if(dir==='se')Object.assign(h.style,{bottom:'0',right:'0'});
   if(dir==='sw')Object.assign(h.style,{bottom:'0',left:'0'});
   h.addEventListener('pointerdown',e=>{
    const r=win.getBoundingClientRect();mode=dir;sx=e.clientX;sy=e.clientY;left=r.left;top=r.top;width=r.width;height=r.height;
    h.setPointerCapture(e.pointerId);e.preventDefault();e.stopPropagation();
   });
   h.addEventListener('pointermove',e=>{
    if(mode!==dir)return;
    const dx=e.clientX-sx,dy=e.clientY-sy,parent=win.parentElement.getBoundingClientRect();
    let nw=width,nh=height,nl=left,nt=top;
    if(dir.includes('e'))nw=Math.min(parent.right-left,Math.max(520,width+dx));
    if(dir.includes('s'))nh=Math.min(parent.bottom-top,Math.max(480,height+dy));
    if(dir.includes('w')){nw=Math.min(width+left-parent.left,Math.max(520,width-dx));nl=left+(width-nw);}
    if(dir.includes('n')){nh=Math.min(height+top-parent.top,Math.max(480,height-dy));nt=top+(height-nh);}
    win.style.width=nw+'px';win.style.height=nh+'px';win.style.left=(nl-parent.left)+'px';win.style.top=(nt-parent.top)+'px';
   });
   h.addEventListener('pointerup',()=>{mode='';});
   h.addEventListener('pointercancel',()=>{mode='';});
  });
 }
 if(!form)return;
 const tabs=[...form.querySelectorAll('[data-tab]')],pages=[...form.querySelectorAll('[data-page]')],active=document.getElementById('ledgerActiveTab');
 function showTab(name){tabs.forEach(tab=>{const yes=tab.dataset.tab===name;tab.classList.toggle('is-active',yes);tab.setAttribute('aria-selected',yes?'true':'false');});pages.forEach(page=>page.hidden=page.dataset.page!==name);if(active)active.value=name;}
 showTab(<?=json_encode($activeTab)?>);tabs.forEach(tab=>tab.addEventListener('click',()=>showTab(tab.dataset.tab)));
 document.getElementById('ledgerEdit')?.addEventListener('click',openSelection);
 const attachment=document.getElementById('ledgerAttachment'),attachButton=document.getElementById('ledgerAttach'),nameInput=document.getElementById('ledgerName');
 attachButton?.addEventListener('click',()=>{if(!nameInput?.value.trim()){alert('Ledger Name Cannot be blank');nameInput?.focus();return;}attachment?.click();});
 attachment?.addEventListener('change',()=>{if(attachment.files?.[0])attachButton.querySelector('span').textContent=attachment.files[0].name;});
 document.getElementById('ledgerClear')?.addEventListener('click',()=>{
  form.querySelectorAll('input:not([type=hidden]):not([type=checkbox]),textarea').forEach(input=>input.value='');form.querySelectorAll('input[type=checkbox]').forEach(box=>box.checked=false);
  form.querySelector('[name=id]').value='0';form.querySelector('[name=opening_balance]').value='0.00';form.querySelector('[name=opening_balance_type]').value='Dr';form.querySelector('[name=country]').value='India';form.querySelector('[name=effective_date]').value=<?=json_encode(date('Y-m-d'))?>;
  if(attachment)attachment.value='';attachButton.querySelector('span').textContent='Attach';showTab('basic');
 });
 document.addEventListener('keydown',event=>{if(event.altKey||event.ctrlKey||event.metaKey)return;if(event.key==='F10'){event.preventDefault();form.requestSubmit(document.getElementById('ledgerSave'));}else if(event.key==='F2'){event.preventDefault();openSelection();}else if(event.key==='Escape'&&selection&&!selection.hidden){closeSelection();}else if(event.key==='Enter'&&selection&&!selection.hidden&&event.target===search){const visible=rows.filter(row=>!row.hidden);if(visible.length)location.href=visible[0].dataset.href;}});
})();
</script>
<script src="/includes/analytics.js" defer></script><script src="/assets/js/mobile-nav.js?v=1" defer></script><script src="/assets/js/mobile-cards.js?v=1" defer></script>
</body></html>
