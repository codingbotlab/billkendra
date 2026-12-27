<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();

function bk_cc_stmt(mysqli $db,string $sql,string $types,array $values): bool {
    $stmt=$db->prepare($sql);if(!$stmt)return false;
    $args=[];$args[]=&$types;foreach($values as $k=>&$v)$args[]=&$v;
    $ok=call_user_func_array([$stmt,'bind_param'],$args)&&$stmt->execute();$stmt->close();return $ok;
}
function bk_cc_date($value): ?string {
    $value=trim((string)$value);if($value===''||$value==='0000-00-00')return null;
    $date=DateTime::createFromFormat('!Y-m-d',$value);
    return $date&&$date->format('Y-m-d')===$value?$value:null;
}

$db->query("CREATE TABLE IF NOT EXISTS bk_credit_customers (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(180) NOT NULL,mobile_number VARCHAR(25) DEFAULT NULL,send_sms TINYINT(1) NOT NULL DEFAULT 0,
 short_name VARCHAR(80) DEFAULT NULL,group_under VARCHAR(100) NOT NULL DEFAULT 'Sundry Debtors',customer_group VARCHAR(100) DEFAULT NULL,
 opening_balance DECIMAL(14,2) NOT NULL DEFAULT 0,balance_type VARCHAR(2) NOT NULL DEFAULT 'Dr',as_on_date DATE DEFAULT NULL,
 transaction_price VARCHAR(80) DEFAULT NULL,credit_billing TINYINT(1) NOT NULL DEFAULT 1,credit_days INT NOT NULL DEFAULT 0,
 credit_limit DECIMAL(14,2) NOT NULL DEFAULT 0,maintain_bill_references TINYINT(1) NOT NULL DEFAULT 1,
 allow_stock_transfers TINYINT(1) NOT NULL DEFAULT 0,allow_purchase TINYINT(1) NOT NULL DEFAULT 0,
 pan VARCHAR(10) DEFAULT NULL,dealer_type VARCHAR(50) DEFAULT NULL,tax_state VARCHAR(100) DEFAULT NULL,
 place_of_supply VARCHAR(100) DEFAULT NULL,gstin VARCHAR(15) DEFAULT NULL,effective_date DATE DEFAULT NULL,
 tin_no VARCHAR(30) DEFAULT NULL,tcs_applicable TINYINT(1) NOT NULL DEFAULT 0,
 mailing_name VARCHAR(180) DEFAULT NULL,mailing_address1 VARCHAR(255) DEFAULT NULL,mailing_address2 VARCHAR(255) DEFAULT NULL,
 mailing_address3 VARCHAR(255) DEFAULT NULL,mailing_area VARCHAR(120) DEFAULT NULL,mailing_pin VARCHAR(15) DEFAULT NULL,
 mailing_country VARCHAR(80) NOT NULL DEFAULT 'India',mailing_state VARCHAR(100) DEFAULT NULL,mailing_city VARCHAR(100) DEFAULT NULL,
 mailing_phone VARCHAR(25) DEFAULT NULL,mailing_mobile VARCHAR(25) DEFAULT NULL,mailing_email VARCHAR(190) DEFAULT NULL,
 bank_name VARCHAR(150) DEFAULT NULL,bank_branch_name VARCHAR(150) DEFAULT NULL,ifsc_code VARCHAR(20) DEFAULT NULL,
 account_name VARCHAR(150) DEFAULT NULL,account_no VARCHAR(50) DEFAULT NULL,account_type VARCHAR(40) DEFAULT NULL,
 additional_addresses LONGTEXT DEFAULT NULL,attachment_path VARCHAR(255) DEFAULT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT NULL,
 INDEX idx_credit_customer_scope(user_id,business_id,branch_id),
 INDEX idx_credit_customer_name(user_id,business_id,branch_id,name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$db->query("CREATE TABLE IF NOT EXISTS bk_customer_settings (
 user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 items_link_applicable TINYINT(1) NOT NULL DEFAULT 0,capture_image TINYINT(1) NOT NULL DEFAULT 0,
 alias_prefix VARCHAR(60) NOT NULL DEFAULT '',last_number INT NOT NULL DEFAULT 0,
 updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,business_id,branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');
$q->bind_param('i',$uid);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$businesses[]=$x;$q->close();
if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);
$owned=array_column($businesses,'business_name','id');if(!isset($owned[$businessId]))$businessId=(int)$businesses[0]['id'];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name');
$q->bind_param('ii',$uid,$businessId);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$branches[]=$x;$q->close();
$branchId=(int)($_REQUEST['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));
$branchNames=array_column($branches,'branch_name','id');if(!isset($branchNames[$branchId]))$branchId=(int)($branches[0]['id']??0);
$_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;

$settings=['items_link_applicable'=>0,'capture_image'=>0,'alias_prefix'=>'','last_number'=>0];
$q=$db->prepare('SELECT * FROM bk_customer_settings WHERE user_id=? AND business_id=? AND branch_id=?');
if($q){$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$found=$q->get_result()->fetch_assoc();$q->close();if($found)$settings=array_merge($settings,$found);}

$error='';$notice=isset($_GET['saved'])?'Credit Customer saved successfully.':(isset($_GET['saved_settings'])?'Customer settings saved.':'');
$editId=(int)($_GET['edit']??0);$editing=null;
if($editId>0){
    $q=$db->prepare('SELECT * FROM bk_credit_customers WHERE id=? AND user_id=? AND business_id=? AND branch_id=? LIMIT 1');
    $q->bind_param('iiii',$editId,$uid,$businessId,$branchId);$q->execute();$editing=$q->get_result()->fetch_assoc();$q->close();
    if(!$editing){$editId=0;$error='Credit Customer record not found in this business/branch.';}
}
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['save_credit_settings'])){
    if(!bk_verify_csrf()){http_response_code(419);exit('Session expired.');}
    $items=isset($_POST['items_link_applicable'])?1:0;$capture=isset($_POST['capture_image'])?1:0;
    $prefix=trim((string)($_POST['alias_prefix']??''));$last=max(0,(int)($_POST['last_number']??0));
    $ok=bk_cc_stmt($db,'INSERT INTO bk_customer_settings(user_id,business_id,branch_id,items_link_applicable,capture_image,alias_prefix,last_number)
      VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE items_link_applicable=VALUES(items_link_applicable),capture_image=VALUES(capture_image),alias_prefix=VALUES(alias_prefix),last_number=VALUES(last_number)',
      'iiiiisi',[$uid,$businessId,$branchId,$items,$capture,$prefix,$last]);
    if(!$ok)$error='Customer settings could not be saved: '.$db->error;
    else bk_redirect('/credit_customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&saved_settings=1');
}

if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['save_credit_customer'])){
    if(!bk_verify_csrf()){http_response_code(419);exit('Session expired.');}
    $id=(int)($_POST['id']??0);$name=trim((string)($_POST['name']??''));$mobile=trim((string)($_POST['mobile_number']??''));
    $short=trim((string)($_POST['short_name']??''));$sendSms=isset($_POST['send_sms'])?1:0;
    $group=trim((string)($_POST['customer_group']??''));$opening=max(0,(float)($_POST['opening_balance']??0));
    $balance=((string)($_POST['balance_type']??'Dr'))==='Cr'?'Cr':'Dr';$price=trim((string)($_POST['transaction_price']??''));
    $creditBilling=isset($_POST['credit_billing'])?1:0;$creditDays=max(0,(int)($_POST['credit_days']??0));
    $creditLimit=max(0,(float)($_POST['credit_limit']??0));$maintain=isset($_POST['maintain_bill_references'])?1:0;
    $stock=isset($_POST['allow_stock_transfers'])?1:0;$purchase=isset($_POST['allow_purchase'])?1:0;
    $pan=strtoupper(trim((string)($_POST['pan']??'')));$dealer=trim((string)($_POST['dealer_type']??''));
    $taxState=trim((string)($_POST['tax_state']??''));$place=trim((string)($_POST['place_of_supply']??''));
    $gstin=strtoupper(trim((string)($_POST['gstin']??'')));$effective=bk_cc_date($_POST['effective_date']??'');
    $tin=trim((string)($_POST['tin_no']??''));$tcs=isset($_POST['tcs_applicable'])?1:0;
    $mailName=trim((string)($_POST['mailing_name']??''));$addr1=trim((string)($_POST['mailing_address1']??''));
    $addr2=trim((string)($_POST['mailing_address2']??''));$addr3=trim((string)($_POST['mailing_address3']??''));
    $area=trim((string)($_POST['mailing_area']??''));$pin=trim((string)($_POST['mailing_pin']??''));
    $country=trim((string)($_POST['mailing_country']??'India'));if($country==='')$country='India';
    $mailState=trim((string)($_POST['mailing_state']??''));$city=trim((string)($_POST['mailing_city']??''));
    $mailPhone=trim((string)($_POST['mailing_phone']??''));$mailMobile=trim((string)($_POST['mailing_mobile']??''));
    $email=trim((string)($_POST['mailing_email']??''));
    $bank=trim((string)($_POST['bank_name']??''));$bankBranch=trim((string)($_POST['bank_branch_name']??''));
    $ifsc=strtoupper(trim((string)($_POST['ifsc_code']??'')));$accountName=trim((string)($_POST['account_name']??''));
    $accountNo=trim((string)($_POST['account_no']??''));$accountType=trim((string)($_POST['account_type']??''));
    $addressData=['name'=>trim((string)($_POST['additional_name']??'')),'address1'=>trim((string)($_POST['additional_address1']??'')),
      'address2'=>trim((string)($_POST['additional_address2']??'')),'address3'=>trim((string)($_POST['additional_address3']??'')),
      'area'=>trim((string)($_POST['additional_area']??'')),'pin'=>trim((string)($_POST['additional_pin']??'')),
      'country'=>trim((string)($_POST['additional_country']??'India')),'state'=>trim((string)($_POST['additional_state']??'')),
      'city'=>trim((string)($_POST['additional_city']??'')),'phone'=>trim((string)($_POST['additional_phone']??''))];
    $addressHasData=count(array_filter($addressData,static fn($v)=>$v!==''&&$v!=='India'))>0;
    $additionalJson=$addressHasData?json_encode([$addressData],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):'[]';
    $attachmentPath=(string)($editing['attachment_path']??'');
    if(isset($_FILES['credit_attachment'])&&(int)($_FILES['credit_attachment']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
      if((int)$_FILES['credit_attachment']['error']!==UPLOAD_ERR_OK)$error='Attachment upload failed.';
      elseif((int)$_FILES['credit_attachment']['size']>5*1024*1024)$error='Attachment must be 5 MB or smaller.';
      else{
        $tmp=(string)$_FILES['credit_attachment']['tmp_name'];$finfo=new finfo(FILEINFO_MIME_TYPE);$mime=(string)$finfo->file($tmp);
        $ext=match($mime){'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp',default=>''};
        if($ext==='')$error='Attach a PDF, JPG, PNG or WebP file.';
        else{$dir=__DIR__.'/uploads/credit-customers/'.$uid;
          if(!is_dir($dir)&&!@mkdir($dir,0755,true)&&!is_dir($dir))$error='Attachment folder could not be created.';
          else{$file=bin2hex(random_bytes(12)).'.'.$ext;if(!move_uploaded_file($tmp,$dir.'/'.$file))$error='Attachment could not be stored.';else$attachmentPath='/uploads/credit-customers/'.$uid.'/'.$file;}
        }
      }
    }
    if($error===''){
      if($name==='')$error='Name is required.';
      elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))$error='Enter a valid Email Id.';
      elseif($gstin!==''&&!preg_match('/^[0-9A-Z]{15}$/',$gstin))$error='GST No must contain 15 letters/numbers.';
      elseif($pan!==''&&!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/',$pan))$error='Enter a valid PAN number.';
    }
    if($error===''){
      $autoNumber=0;if($short===''&&trim((string)$settings['alias_prefix'])!==''){$autoNumber=(int)$settings['last_number']+1;$short=(string)$settings['alias_prefix'].$autoNumber;}
      $data=[
        'name'=>$name,'mobile_number'=>$mobile,'send_sms'=>(string)$sendSms,'short_name'=>$short,'group_under'=>'Sundry Debtors','customer_group'=>$group,
        'opening_balance'=>(string)$opening,'balance_type'=>$balance,'as_on_date'=>null,'transaction_price'=>$price,
        'credit_billing'=>(string)$creditBilling,'credit_days'=>(string)$creditDays,'credit_limit'=>(string)$creditLimit,
        'maintain_bill_references'=>(string)$maintain,'allow_stock_transfers'=>(string)$stock,'allow_purchase'=>(string)$purchase,
        'pan'=>$pan,'dealer_type'=>$dealer,'tax_state'=>$taxState,'place_of_supply'=>$place,'gstin'=>$gstin,'effective_date'=>$effective,
        'tin_no'=>$tin,'tcs_applicable'=>(string)$tcs,'mailing_name'=>$mailName,'mailing_address1'=>$addr1,'mailing_address2'=>$addr2,
        'mailing_address3'=>$addr3,'mailing_area'=>$area,'mailing_pin'=>$pin,'mailing_country'=>$country,'mailing_state'=>$mailState,
        'mailing_city'=>$city,'mailing_phone'=>$mailPhone,'mailing_mobile'=>$mailMobile,'mailing_email'=>$email,'bank_name'=>$bank,
        'bank_branch_name'=>$bankBranch,'ifsc_code'=>$ifsc,'account_name'=>$accountName,'account_no'=>$accountNo,
        'account_type'=>$accountType,'additional_addresses'=>$additionalJson,'attachment_path'=>$attachmentPath
      ];
      if($id>0){
        $own=$db->prepare('SELECT id FROM bk_credit_customers WHERE id=? AND user_id=? AND business_id=? AND branch_id=? LIMIT 1');
        $own->bind_param('iiii',$id,$uid,$businessId,$branchId);$own->execute();$exists=$own->get_result()->fetch_assoc();$own->close();
        if(!$exists)$error='Credit Customer record is not available in this business/branch.';
        else{$set=[];foreach(array_keys($data) as $column)$set[]=$column.'=?';
          $sql='UPDATE bk_credit_customers SET '.implode(',',$set).',updated_at=NOW() WHERE id=? AND user_id=? AND business_id=? AND branch_id=?';
          $values=array_values($data);array_push($values,$id,$uid,$businessId,$branchId);
          if(!bk_cc_stmt($db,$sql,str_repeat('s',count($data)).'iiii',$values))$error='Credit Customer update failed: '.$db->error;
        }
      }else{
        $dupe=$db->prepare("SELECT id FROM bk_credit_customers WHERE user_id=? AND business_id=? AND branch_id=? AND LOWER(TRIM(name))=LOWER(TRIM(?)) AND COALESCE(mobile_number,'')=COALESCE(?,'') LIMIT 1");
        $dupe->bind_param('iiiss',$uid,$businessId,$branchId,$name,$mobile);$dupe->execute();$found=$dupe->get_result()->fetch_assoc();$dupe->close();
        if($found)$error='This Credit Customer already exists. Use Edit (F2) to update it.';
        else{$columns=array_keys($data);$sql='INSERT INTO bk_credit_customers(user_id,business_id,branch_id,'.implode(',',$columns).') VALUES(?,?,?,'.implode(',',array_fill(0,count($columns),'?')).')';
          $values=[$uid,$businessId,$branchId];foreach(array_values($data) as $v)$values[]=$v;
          if(!bk_cc_stmt($db,$sql,'iii'.str_repeat('s',count($data)),$values))$error='Credit Customer could not be saved: '.$db->error;
        }
      }
      if($error===''&&$autoNumber>0)bk_cc_stmt($db,'UPDATE bk_customer_settings SET last_number=? WHERE user_id=? AND business_id=? AND branch_id=?','iiii',[$autoNumber,$uid,$businessId,$branchId]);
      if($error===''){
        if((string)($_POST['close_after_save']??'0')==='1')bk_redirect('/dashboard.php');
        bk_redirect('/credit_customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&saved=1');
      }
    }
}
$rows=[];$q=$db->prepare('SELECT id,name,mobile_number,gstin,short_name FROM bk_credit_customers WHERE user_id=? AND business_id=? AND branch_id=? ORDER BY name,mobile_number');
$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$rows[]=$x;$q->close();
$groups=[];$q=$db->prepare("SELECT DISTINCT customer_group FROM bk_credit_customers WHERE user_id=? AND business_id=? AND branch_id=? AND COALESCE(TRIM(customer_group),'')<>'' ORDER BY customer_group");
$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$rs=$q->get_result();while($x=$rs->fetch_assoc())$groups[]=(string)$x['customer_group'];$q->close();
$states=['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry'];
$fiscalStart=date('Y').(date('n')<4?'-04-01':'-04-01');
if((int)date('n')<4)$fiscalStart=((int)date('Y')-1).'-04-01';
$formData=$editing??[];
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['save_credit_customer']))$formData=array_merge($formData,$_POST);
$get=static fn(string $key,$default='')=>array_key_exists($key,$formData)?$formData[$key]:$default;
$checked=static function(string $key,int $default=0)use($get):string{return (int)$get($key,$default)===1?'checked':'';};
$activeTab=(string)($_POST['active_tab']??$_GET['tab']??'basic');
if(!in_array($activeTab,['basic','mailing','bank','additional'],true))$activeTab='basic';
$additionalData=[];$rawAddresses=$get('additional_addresses','[]');if(is_string($rawAddresses)){$decoded=json_decode($rawAddresses,true);if(is_array($decoded)&&isset($decoded[0])&&is_array($decoded[0]))$additionalData=$decoded[0];}
$attachmentPath=(string)$get('attachment_path','');
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Credit Customer | BillKendra</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
:root{--cc-font:Tahoma,"Segoe UI",Arial,sans-serif}
body{font-family:var(--cc-font);font-size:12px;background:#eef2f6;color:#172d40;margin:0}
header.top{height:48px;display:flex;align-items:center;padding:0 16px;background:#fff;border-bottom:1px solid #dfe7ed}
header.top .logo{font-weight:800;color:#155b83;text-decoration:none;font-size:17px}header.top .logo b{display:inline-grid;place-items:center;width:27px;height:27px;margin-right:5px;background:#d6ecf8;border-radius:6px}
.cc-form-screen{position:fixed;inset:88px var(--bk-qb-rail,194px) 28px 0;z-index:4900;overflow:hidden;padding:8px;background:#898989}
#bkCreditWindow{position:absolute;left:8px;top:8px;width:674px;height:610px;min-width:560px;min-height:550px;max-width:calc(100% - 16px);max-height:calc(100% - 16px);margin:0;overflow:hidden;background:#c6dcf8;border:1px solid #638fb9;box-shadow:2px 3px 9px #193a572b;display:flex;flex-direction:column}
.cc-title{height:39px;flex:0 0 39px;display:flex;align-items:center;justify-content:space-between;padding:0 7px;background:linear-gradient(#8dc8f3,#176eb7);color:#fff;font-size:17px;font-weight:700;cursor:move;touch-action:none;user-select:none}
.cc-title button{border:0;background:transparent;color:#fff;font-size:14px;cursor:pointer}
.cc-content{display:grid;grid-template-columns:minmax(0,1fr) 91px;min-height:0;flex:1;overflow:hidden}
.cc-left{padding:8px 5px 4px;min-width:0;min-height:0;display:flex;flex-direction:column}
.cc-main{border:1px solid #91afd0;background:#c8defb;padding:7px;height:372px;min-height:372px;overflow:auto}
.cc-row{display:grid;grid-template-columns:96px minmax(0,1fr) 94px minmax(0,1fr);align-items:center;gap:5px 4px;margin:4px 2px}
.cc-row.one{grid-template-columns:96px minmax(0,1fr)}
.cc-row.two{grid-template-columns:96px 158px 75px 1fr}.cc-row.mobile{grid-template-columns:96px minmax(0,1fr)}.cc-row.mobile>.cc-inline{grid-column:2}.cc-row.mobile .cc-inline input{width:158px}.cc-row.mobile .cc-checkline{margin-left:6px}
.cc-row label,.cc-grid label{font:12px var(--cc-font);color:#173753}
.cc-row input,.cc-row select,.cc-grid input,.cc-grid select{height:22px;min-width:0;width:100%;box-sizing:border-box;padding:1px 4px;border:1px solid #93b0d1;background:#fff;border-radius:0;font:12px var(--cc-font);color:#111}
.cc-row select:disabled{background:#edf1f6;color:#555}
.cc-inline{display:flex;align-items:center;gap:4px;min-width:0}
.cc-inline input{width:125px}.cc-inline select{width:39px}
.cc-checks{display:flex;flex-wrap:wrap;align-items:center;gap:12px;margin:7px 2px 6px}
.cc-checks label,.cc-checkline{display:inline-flex;align-items:center;gap:4px;font:12px var(--cc-font);white-space:nowrap}
.cc-checks input,.cc-checkline input{margin:0;width:13px;height:13px}
.cc-limit{display:grid;grid-template-columns:105px 67px 48px 66px minmax(50px,1fr);align-items:center;gap:5px;margin:6px 2px}
.cc-limit input{height:22px;width:100%;box-sizing:border-box;border:1px solid #93b0d1;padding:1px 4px;font:12px var(--cc-font)}
.cc-taxbox{border:1px solid #91afd0;padding:5px 7px 7px;margin-top:6px}
.cc-taxbox legend{padding:0 4px;color:#173753;font:12px var(--cc-font)}
.cc-taxgrid{display:grid;grid-template-columns:57px minmax(70px,1fr) 78px minmax(90px,1fr);align-items:center;gap:6px 5px}
.cc-taxgrid input,.cc-taxgrid select{height:22px;width:100%;box-sizing:border-box;padding:1px 4px;border:1px solid #93b0d1;background:#fff;font:12px var(--cc-font);min-width:0}
.cc-tabs{height:29px;display:flex;align-items:end;gap:2px;padding-left:7px;background:#c6dcf8}
.cc-tab{height:25px;padding:0 9px;border:1px solid #a1b9d7;border-bottom:0;background:linear-gradient(#d7e7fa,#c0d8f5);font:12px var(--cc-font);color:#173753;cursor:pointer}
.cc-tab.active{height:27px;background:#dceafb;border-color:#779fc8}
.cc-tab[hidden],.cc-page[hidden]{display:none}
.cc-page{height:372px;overflow:auto;border:1px solid #91afd0;background:#c8defb;padding:13px 12px;box-sizing:border-box}
.cc-formgrid{display:grid;grid-template-columns:88px minmax(0,1fr);gap:7px 7px;align-items:center}
.cc-formgrid input,.cc-formgrid select{height:23px;width:100%;min-width:0;box-sizing:border-box;padding:1px 5px;border:1px solid #93b0d1;background:#fff;font:12px var(--cc-font)}
.cc-addressgrid{display:grid;grid-template-columns:66px minmax(0,1fr) 36px 105px;gap:7px 5px;align-items:center}
.cc-addressgrid .wide{grid-column:2/5}
.cc-addressgrid input,.cc-addressgrid select{height:23px;width:100%;min-width:0;box-sizing:border-box;padding:1px 5px;border:1px solid #93b0d1;background:#fff;font:12px var(--cc-font)}
.cc-addressgrid .spanall{grid-column:2/5}
.cc-bankgrid{display:grid;grid-template-columns:95px minmax(0,1fr);gap:9px 7px;align-items:center}
.cc-bankgrid input,.cc-bankgrid select{height:24px;width:100%;min-width:0;box-sizing:border-box;padding:1px 5px;border:1px solid #93b0d1;background:#fff;font:12px var(--cc-font)}
.cc-bottom{height:66px;flex:0 0 66px;display:flex;align-items:center;justify-content:center;gap:5px;padding:4px;background:#c5dcf8;border:1px solid #9bb9db;margin-top:5px}
.cc-command{width:82px;height:57px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;padding:2px;border:1px solid #8da9c9;background:linear-gradient(#eff6ff,#c8dcf4);color:#102e4a;font:11px var(--cc-font);cursor:pointer;text-decoration:none}
.cc-command i{font-size:26px;line-height:27px;color:#1a5e9b}
.cc-command .hotkey{align-self:flex-start;height:9px;margin-left:2px;font-size:9px;color:#b00000}
.cc-tools{padding:7px 5px;display:flex;flex-direction:column;align-items:center;gap:5px;background:#c4dcfa;border-left:1px solid #8eacd0}
.cc-tool{width:80px;height:62px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;padding:2px;border:1px solid #8da9c9;background:linear-gradient(#edf5ff,#c7dbf4);color:#163d62;text-decoration:none;font:11px var(--cc-font);cursor:pointer}
.cc-tool i{font-size:27px;line-height:29px;color:#2872ac}.cc-tool .hotkey{align-self:flex-start;height:9px;margin-left:2px;color:#a00000;font-size:9px}
.cc-status{height:22px;flex:0 0 22px;padding:4px 7px;background:linear-gradient(#79b8e8,#287dbd);border-top:1px solid #4e8fbe;color:#fff;font-size:11px}
.cc-resize{position:absolute;z-index:10;touch-action:none;user-select:none;background:#477eaa20}
.cc-resize.n,.cc-resize.s{left:12px;right:12px;height:8px;cursor:ns-resize}
.cc-resize.n{top:0}.cc-resize.s{bottom:0}
.cc-resize.e,.cc-resize.w{top:12px;bottom:12px;width:8px;cursor:ew-resize}
.cc-resize.e{right:0}.cc-resize.w{left:0}
.cc-resize.ne,.cc-resize.nw,.cc-resize.se,.cc-resize.sw{width:15px;height:15px;background:#477eaa50}
.cc-resize.ne{top:0;right:0;cursor:nesw-resize}.cc-resize.nw{top:0;left:0;cursor:nwse-resize}
.cc-resize.se{right:0;bottom:0;cursor:nwse-resize}.cc-resize.sw{left:0;bottom:0;cursor:nesw-resize}
.cc-error,.cc-notice{margin:5px 8px 0;padding:5px 8px;font-size:12px}
.cc-error{border:1px solid #d99a92;background:#fff0ee;color:#8a2921}.cc-notice{border:1px solid #8bb9a1;background:#edf9f1;color:#205c34}
.cc-dialog-backdrop{position:fixed;inset:0;z-index:9600;background:#0005}
.cc-dialog{position:fixed;z-index:9601;top:100px;left:35px;width:640px;max-width:calc(100vw - 20px);background:#c6dcf8;border:1px solid #668fb5;box-shadow:2px 4px 10px #0005;font:13px var(--cc-font)}
.cc-dialog[hidden],.cc-dialog-backdrop[hidden]{display:none}
.cc-dialog-title{height:40px;display:flex;align-items:center;justify-content:space-between;padding:0 6px;background:linear-gradient(#87c4f0,#176eb6);color:#fff;font-size:17px;font-weight:700}
.cc-dialog-title button{border:0;background:transparent;color:#fff;font-size:18px;cursor:pointer}
.cc-dialog-body{padding:12px 14px 15px}
.cc-settings-search{display:flex;justify-content:flex-end;align-items:center;gap:8px;margin-bottom:8px}.cc-settings-search input{width:250px;height:25px}.cc-settings-box{min-height:310px;border:1px solid #94aed0;background:#fff;padding:5px 8px}
.cc-settings-box h3{margin:0 -3px 10px;padding:7px 5px;background:#666;color:#fff;font-size:17px;font-weight:400}
.cc-settings-line{display:grid;grid-template-columns:310px 1fr;align-items:center;gap:10px;margin:8px 0;font-size:12px}
.cc-settings-line input[type=text],.cc-settings-line input[type=number]{width:200px;height:27px}
.cc-dialog-actions{height:70px;display:flex;justify-content:flex-end;align-items:center;gap:8px;padding:6px 12px;border-top:1px solid #9bb7d6}
.cc-dialog-actions button{width:90px;height:60px;border:1px solid #8da9c9;background:linear-gradient(#eff6ff,#c8dcf4);font:11px var(--cc-font);color:#173f60;cursor:pointer}
.cc-dialog-actions i{display:block;font-size:26px;color:#236da7}
#bkCreditSelection{width:645px;height:440px}
#bkCreditSelection .cc-dialog-body{padding:13px}
.cc-select-search{height:28px;width:100%;margin-bottom:1px}
.cc-select-grid{height:340px;overflow:auto;background:#fff;border:1px solid #9ab3d0}
.cc-select-grid table{width:100%;border-collapse:collapse;font:12px var(--cc-font)}
.cc-select-grid th{height:29px;position:sticky;top:0;background:#d4e5f8;border:1px solid #9db5d0;font-weight:400}
.cc-select-grid td{height:25px;padding:3px 7px;border:1px solid #e0e8ef}
.cc-select-grid tbody tr{cursor:pointer}.cc-select-grid tbody tr:hover{background:#fff1c8}
.cc-empty{padding:20px;text-align:center;color:#667}
@media(max-width:820px){
 .cc-form-screen{position:relative;inset:auto;z-index:auto;overflow:visible;padding:0;background:transparent}
 #bkCreditWindow{position:relative;left:auto;top:auto;width:100vw;height:auto;max-width:none;min-width:0;min-height:100dvh;max-height:none;margin:0;border:0;box-shadow:none}
 .cc-content{grid-template-columns:minmax(0,1fr);grid-template-rows:auto auto;flex:none;min-height:0;overflow:visible}
 .cc-resize{display:none!important}
 .cc-main,.cc-page{height:auto;min-height:385px}
 .cc-tools{flex-direction:row;flex-wrap:wrap;justify-content:flex-start;border:0;border-top:1px solid #9bb7d6;padding:7px}
 .cc-row,.cc-row.two{grid-template-columns:95px minmax(0,1fr)}
 .cc-row.one{grid-template-columns:95px minmax(0,1fr)}
 .cc-limit{grid-template-columns:90px minmax(80px,1fr) 72px minmax(80px,1fr)}
 .cc-taxgrid{grid-template-columns:70px minmax(0,1fr)}
 .cc-addressgrid{grid-template-columns:62px minmax(0,1fr)}
 .cc-addressgrid .wide,.cc-addressgrid .spanall{grid-column:2}
 .cc-bankgrid{grid-template-columns:90px minmax(0,1fr)}
 .cc-bottom{margin-top:6px}.cc-dialog{top:8px;left:8px;width:calc(100vw - 16px);max-width:none;max-height:calc(100dvh - 16px);overflow:auto}
 #bkCreditSelection{height:calc(100dvh - 16px)}#bkCreditSelection .cc-select-grid{height:calc(100dvh - 165px)}
}
</style></head><body>
<header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<div class="cc-form-screen" id="ccFormScreen"><section id="bkCreditWindow" aria-label="Credit Customer Creation">
 <div class="cc-title" id="bkCreditTitle"><span>Credit Customer Creation</span><button type="button" title="Exit" onclick="location.href='/dashboard.php'"><i class="bi bi-x-lg"></i></button></div>
 <?php if($notice!==''):?><div class="cc-notice"><?=bk_e($notice)?></div><?php endif;?>
 <?php if($error!==''):?><div class="cc-error"><?=bk_e($error)?></div><?php endif;?>
 <form method="post" enctype="multipart/form-data" id="bkCreditForm" autocomplete="off">
  <input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>">
  <input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>">
  <input type="hidden" name="active_tab" id="ccActiveTab" value="<?=bk_e($activeTab)?>">
  <input type="hidden" name="close_after_save" id="ccCloseAfterSave" value="0">
  <div class="cc-content"><div class="cc-left">
   <div class="cc-tabs" role="tablist">
    <button type="button" class="cc-tab active" data-tab="basic">Basic Info</button>
    <button type="button" class="cc-tab" data-tab="mailing">Mailing Details</button>
    <button type="button" class="cc-tab" data-tab="bank">Bank Details</button>
    <button type="button" class="cc-tab" data-tab="additional" id="ccAdditionalTab" <?=$additionalData?'':'hidden'?>>Additional Address</button>
   </div>
   <div class="cc-main cc-page" data-page="basic">
    <div class="cc-row one"><label for="ccName">Name</label><input id="ccName" name="name" maxlength="180" required value="<?=bk_e($get('name'))?>"></div>
    <div class="cc-row mobile"><label for="ccMobile">Mobile Number</label><div class="cc-inline"><input id="ccMobile" name="mobile_number" maxlength="25" value="<?=bk_e($get('mobile_number'))?>"><label class="cc-checkline"><input type="checkbox" name="send_sms" value="1" <?=$checked('send_sms')?> >Send SMS</label></div><span></span><span></span></div>
    <div class="cc-row one"><label for="ccShort">Short Name</label><input id="ccShort" name="short_name" maxlength="80" placeholder="Short Name" value="<?=bk_e($get('short_name'))?>"></div>
    <div class="cc-row one"><label for="ccGroupUnder">Group Under</label><select id="ccGroupUnder" disabled><option selected>Sundry Debtors</option></select></div>
    <input type="hidden" name="group_under" value="Sundry Debtors">
    <div class="cc-row one"><label for="ccGroup">Customer Group</label><select id="ccGroup" name="customer_group"><option value=""></option><?php foreach($groups as $g):?><option value="<?=bk_e($g)?>" <?=$get('customer_group')===$g?'selected':''?>><?=bk_e($g)?></option><?php endforeach;?></select></div>
    <div class="cc-row two"><label for="ccOpening">Opening Balance</label><div class="cc-inline"><input type="number" min="0" step="0.01" id="ccOpening" name="opening_balance" value="<?=bk_e($get('opening_balance','0.00'))?>"><select name="balance_type" aria-label="Balance type"><option value="Dr" <?=$get('balance_type','Dr')==='Dr'?'selected':''?>>Dr</option><option value="Cr" <?=$get('balance_type','Dr')==='Cr'?'selected':''?>>Cr</option></select></div><span></span><span class="cc-as-on">(as on <?=bk_e(date('d/m/Y',strtotime($fiscalStart)))?>)</span></div>
    <div class="cc-row two"><label for="ccPrice">Transaction Price</label><select id="ccPrice" name="transaction_price"><option value=""></option><?php foreach(['Retail','Wholesale','MRP','Standard'] as $v):?><option value="<?=$v?>" <?=$get('transaction_price')===$v?'selected':''?>><?=$v?></option><?php endforeach;?></select><span></span><span></span></div>
    <div class="cc-limit"><label class="cc-checkline"><input type="checkbox" name="credit_billing" value="1" <?=$checked('credit_billing',1)?>>Credit Billing</label><label for="ccDays">Credit Days</label><input type="number" min="0" id="ccDays" name="credit_days" value="<?=bk_e($get('credit_days','0'))?>"><label for="ccLimit">Credit Limit</label><input type="number" min="0" step="0.01" id="ccLimit" name="credit_limit" value="<?=bk_e($get('credit_limit','0'))?>"></div>
    <div class="cc-checks">
     <label><input type="checkbox" name="maintain_bill_references" value="1" <?=$checked('maintain_bill_references',1)?>>Maintain Bill Reference(s)</label>
     <label><input type="checkbox" name="allow_stock_transfers" value="1" <?=$checked('allow_stock_transfers')?> >Allow Stock Transfers</label>
     <label><input type="checkbox" name="allow_purchase" value="1" <?=$checked('allow_purchase')?> >Allow Purchase</label>
    </div>
    <fieldset class="cc-taxbox"><legend>Tax Registration Details</legend><div class="cc-taxgrid">
     <label for="ccPan">PAN</label><input id="ccPan" name="pan" maxlength="10" value="<?=bk_e($get('pan'))?>">
     <label for="ccDealer">Dealer Type</label><select id="ccDealer" name="dealer_type"><option value=""></option><?php foreach(['Regular','Composition','Unregistered','Consumer','SEZ','Export'] as $v):?><option value="<?=$v?>" <?=$get('dealer_type')===$v?'selected':''?>><?=$v?></option><?php endforeach;?></select>
     <label for="ccState">State</label><select id="ccState" name="tax_state"><option value=""></option><?php foreach($states as $v):?><option value="<?=bk_e($v)?>" <?=$get('tax_state')===$v?'selected':''?>><?=bk_e($v)?></option><?php endforeach;?></select>
     <label for="ccSupply">Place of Supply</label><select id="ccSupply" name="place_of_supply"><option value=""></option><?php foreach($states as $v):?><option value="<?=bk_e($v)?>" <?=$get('place_of_supply')===$v?'selected':''?>><?=bk_e($v)?></option><?php endforeach;?></select>
     <label for="ccGstin">GSTIN</label><input id="ccGstin" name="gstin" maxlength="15" value="<?=bk_e($get('gstin'))?>">
     <label for="ccEffective">Effective Date</label><input type="date" id="ccEffective" name="effective_date" value="<?=bk_e($get('effective_date',date('Y-m-d')))?>">
     <label for="ccTin">TIN No.</label><input id="ccTin" name="tin_no" value="<?=bk_e($get('tin_no'))?>">
     <span></span><label class="cc-checkline"><input type="checkbox" name="tcs_applicable" value="1" <?=$checked('tcs_applicable')?> >Tax Collected at Source (TCS) Applicable</label>
    </div></fieldset>
   </div>
   <div class="cc-page" data-page="mailing" hidden><div class="cc-addressgrid">
    <label for="ccMailName">Name</label><input id="ccMailName" name="mailing_name" value="<?=bk_e($get('mailing_name'))?>">
    <label>Address</label><input class="wide" name="mailing_address1" value="<?=bk_e($get('mailing_address1'))?>">
    <span></span><input class="spanall" name="mailing_address2" value="<?=bk_e($get('mailing_address2'))?>">
    <span></span><input class="spanall" name="mailing_address3" value="<?=bk_e($get('mailing_address3'))?>">
    <label for="ccArea">Area</label><input id="ccArea" name="mailing_area" value="<?=bk_e($get('mailing_area'))?>">
    <label for="ccPin">Pin</label><input id="ccPin" name="mailing_pin" value="<?=bk_e($get('mailing_pin'))?>">
    <label for="ccCountry">Country</label><select id="ccCountry" name="mailing_country"><option value="India" <?=$get('mailing_country','India')==='India'?'selected':''?>>India</option><option value="Other" <?=$get('mailing_country')==='Other'?'selected':''?>>Other</option></select>
    <label for="ccMailState">State</label><select id="ccMailState" name="mailing_state"><option value=""></option><?php foreach($states as $v):?><option value="<?=bk_e($v)?>" <?=$get('mailing_state')===$v?'selected':''?>><?=bk_e($v)?></option><?php endforeach;?></select>
    <label for="ccCity">City</label><input id="ccCity" name="mailing_city" value="<?=bk_e($get('mailing_city'))?>">
    <label>Phone/Mobile</label><div style="display:flex;gap:5px"><input name="mailing_phone" aria-label="Phone" value="<?=bk_e($get('mailing_phone'))?>"><input name="mailing_mobile" aria-label="Mobile" value="<?=bk_e($get('mailing_mobile'))?>"></div>
    <label for="ccEmail">Email</label><input id="ccEmail" name="mailing_email" type="email" value="<?=bk_e($get('mailing_email'))?>">
   </div></div>
   <div class="cc-page" data-page="bank" hidden><div class="cc-bankgrid">
    <label for="ccBank">Bank Name</label><input id="ccBank" name="bank_name" value="<?=bk_e($get('bank_name'))?>">
    <label for="ccBankBranch">Branch Name</label><input id="ccBankBranch" name="bank_branch_name" value="<?=bk_e($get('bank_branch_name'))?>">
    <label for="ccIfsc">IFSC Code</label><input id="ccIfsc" name="ifsc_code" maxlength="20" value="<?=bk_e($get('ifsc_code'))?>">
    <label for="ccAccountName">Account Name</label><input id="ccAccountName" name="account_name" value="<?=bk_e($get('account_name'))?>">
    <label for="ccAccount">Account No.</label><input id="ccAccount" name="account_no" value="<?=bk_e($get('account_no'))?>">
    <label for="ccAccountType">Account Type</label><select id="ccAccountType" name="account_type"><option value=""></option><?php foreach(['Saving','Current','Cash Credit','Overdraft','Other'] as $v):?><option value="<?=$v?>" <?=$get('account_type')===$v?'selected':''?>><?=$v?></option><?php endforeach;?></select>
   </div></div>
   <div class="cc-page" data-page="additional" hidden><div class="cc-addressgrid">
    <label for="ccAddName">Name</label><input id="ccAddName" name="additional_name" value="<?=bk_e((string)($additionalData['name']??''))?>">
    <label>Address</label><input class="wide" name="additional_address1" value="<?=bk_e((string)($additionalData['address1']??''))?>">
    <span></span><input class="spanall" name="additional_address2" value="<?=bk_e((string)($additionalData['address2']??''))?>">
    <span></span><input class="spanall" name="additional_address3" value="<?=bk_e((string)($additionalData['address3']??''))?>">
    <label>Area</label><input name="additional_area" value="<?=bk_e((string)($additionalData['area']??''))?>">
    <label>Pin</label><input name="additional_pin" value="<?=bk_e((string)($additionalData['pin']??''))?>">
    <label>Country</label><select name="additional_country"><option value="India">India</option><option value="Other">Other</option></select>
    <label>State</label><select name="additional_state"><option value=""></option><?php foreach($states as $v):?><option value="<?=bk_e($v)?>" <?=($additionalData['state']??'')===$v?'selected':''?>><?=bk_e($v)?></option><?php endforeach;?></select>
    <label>City</label><input name="additional_city" value="<?=bk_e((string)($additionalData['city']??''))?>">
    <label>Phone</label><input name="additional_phone" value="<?=bk_e((string)($additionalData['phone']??''))?>">
   </div></div>
   <div class="cc-bottom">
    <button class="cc-command" type="submit" name="save_credit_customer" value="1"><span class="hotkey">F10</span><i class="bi bi-floppy"></i><span>Save</span></button>
    <button class="cc-command" type="submit" name="save_credit_customer" value="1" onclick="document.getElementById('ccCloseAfterSave').value='1'"><i class="bi bi-save2"></i><span>Save and Close</span></button>
    <button class="cc-command" type="button" id="ccClear"><i class="bi bi-scissors"></i><span>Clear</span></button>
    <a class="cc-command" href="/dashboard.php"><i class="bi bi-door-open"></i><span>Exit</span></a>
   </div>
  </div>
  <aside class="cc-tools">
   <button type="button" class="cc-tool" id="ccSettings"><span class="hotkey">F12</span><i class="bi bi-tools"></i><span>Settings</span></button>
   <a class="cc-tool" href="/credit_customers.php?select=1&amp;business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><span class="hotkey">F2</span><i class="bi bi-pencil-fill"></i><span>Edit</span></a>
   <a class="cc-tool" href="/customers.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><i class="bi bi-person"></i><span>Retail Customer</span></a>
   <button type="button" class="cc-tool" id="ccAddAddress"><i class="bi bi-plus-circle-fill"></i><span>Add Address</span></button>
   <button type="button" class="cc-tool" id="ccAttach"><i class="bi bi-paperclip"></i><span>Attach</span></button>
  </aside>
  <input type="file" name="credit_attachment" id="ccAttachment" accept=".pdf,.jpg,.jpeg,.png,.webp" hidden>
 </div>
 </form>
 <div class="cc-status"><?= $error!==''?bk_e($error):'Status' ?></div>
 <div class="cc-resize n" data-resize="n" aria-hidden="true"></div><div class="cc-resize s" data-resize="s" aria-hidden="true"></div>
 <div class="cc-resize e" data-resize="e" aria-hidden="true"></div><div class="cc-resize w" data-resize="w" aria-hidden="true"></div>
 <div class="cc-resize ne" data-resize="ne" aria-hidden="true"></div><div class="cc-resize nw" data-resize="nw" aria-hidden="true"></div>
 <div class="cc-resize se" data-resize="se" aria-hidden="true"></div><div class="cc-resize sw" data-resize="sw" aria-hidden="true"></div>
</section></div>

<div class="cc-dialog-backdrop" id="ccSettingsBackdrop" hidden></div>
<section class="cc-dialog" id="ccSettingsDialog" aria-label="System Configuration" hidden>
 <div class="cc-dialog-title"><span>System Configuration</span><button type="button" data-cc-close="settings"><i class="bi bi-x-lg"></i></button></div>
 <form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>">
  <div class="cc-dialog-body"><div class="cc-settings-search"><label for="ccSettingsSearch">Search</label><input type="search" id="ccSettingsSearch"></div><div class="cc-settings-box"><h3>Customer</h3>
   <label class="cc-settings-line"><span>Items Link Applicable</span><span><input type="checkbox" name="items_link_applicable" value="1" <?=$settings['items_link_applicable']?'checked':''?>></span></label>
   <label class="cc-settings-line"><span>Capture Image for Customer</span><span><input type="checkbox" name="capture_image" value="1" <?=$settings['capture_image']?'checked':''?>></span></label>
   <label class="cc-settings-line"><span>Prefix for Customer Alias Auto Generation</span><span><input type="text" name="alias_prefix" value="<?=bk_e((string)$settings['alias_prefix'])?>"></span></label>
   <label class="cc-settings-line"><span>Last Number for Customer Alias Auto Generation</span><span><input type="number" min="0" name="last_number" value="<?=(int)$settings['last_number']?>"></span></label>
  </div></div>
  <div class="cc-dialog-actions"><button type="submit" name="save_credit_settings" value="1"><i class="bi bi-floppy"></i>Save [F10]</button><button type="button" data-cc-close="settings"><i class="bi bi-door-open"></i>Exit</button></div>
 </form>
</section>
<div class="cc-dialog-backdrop" id="ccSelectionBackdrop" <?=isset($_GET['select'])?'':'hidden'?>></div>
<section class="cc-dialog" id="bkCreditSelection" aria-label="Credit Customer Selection" <?=isset($_GET['select'])?'':'hidden'?>>
 <div class="cc-dialog-title"><span>Credit Customer Selection</span><button type="button" data-cc-close="selection"><i class="bi bi-x-lg"></i></button></div>
 <div class="cc-dialog-body"><input type="search" class="cc-select-search" id="ccSearch" autocomplete="off" aria-label="Search Credit Customer">
  <div class="cc-select-grid"><table><thead><tr><th style="width:36%">Name</th><th style="width:18%">Mobile No</th><th style="width:22%">GST No</th><th>Short Name</th></tr></thead><tbody id="ccRows">
   <?php foreach($rows as $row):?><tr data-search="<?=bk_e(strtolower((string)$row['name'].' '.(string)$row['mobile_number'].' '.(string)$row['gstin'].' '.(string)$row['short_name']))?>" data-href="/credit_customers.php?edit=<?=(int)$row['id']?>&amp;business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><td><?=bk_e($row['name'])?></td><td><?=bk_e((string)$row['mobile_number'])?></td><td><?=bk_e((string)$row['gstin'])?></td><td><?=bk_e((string)$row['short_name'])?></td></tr><?php endforeach;?>
  </tbody></table><?php if(!$rows):?><div class="cc-empty">No Credit Customers found.</div><?php endif;?></div>
 </div>
</section>
<script>
(function(){
 const form=document.getElementById('bkCreditForm');
 const tabs=[...document.querySelectorAll('#bkCreditWindow .cc-tab')],pages=[...document.querySelectorAll('#bkCreditWindow .cc-page')],active=document.getElementById('ccActiveTab');
 function showTab(name){tabs.forEach(t=>t.classList.toggle('active',t.dataset.tab===name));pages.forEach(p=>p.hidden=p.dataset.page!==name);if(active)active.value=name;}
 showTab(<?=json_encode($activeTab)?>);
 tabs.forEach(t=>t.addEventListener('click',()=>showTab(t.dataset.tab)));
 document.getElementById('ccAddAddress').addEventListener('click',()=>{document.getElementById('ccAdditionalTab').hidden=false;showTab('additional');});
 const attachment=document.getElementById('ccAttachment'),attachButton=document.getElementById('ccAttach');
 attachButton.addEventListener('click',()=>attachment.click());
 attachment.addEventListener('change',()=>{if(attachment.files&&attachment.files[0])attachButton.querySelector('span:last-child').textContent=attachment.files[0].name;});
 document.getElementById('ccClear').addEventListener('click',()=>{form.reset();form.querySelector('[name=id]').value='0';document.getElementById('ccCloseAfterSave').value='0';document.getElementById('ccGroupUnder').selectedIndex=0;showTab('basic');document.getElementById('ccAdditionalTab').hidden=true;});
 const settings=document.getElementById('ccSettingsDialog'),settingsBackdrop=document.getElementById('ccSettingsBackdrop'),selection=document.getElementById('bkCreditSelection'),selectionBackdrop=document.getElementById('ccSelectionBackdrop');
 document.getElementById('ccSettings').addEventListener('click',()=>{settings.hidden=false;settingsBackdrop.hidden=false;});
 document.getElementById('ccSettingsSearch').addEventListener('input',e=>{const q=e.target.value.toLowerCase();document.querySelectorAll('#ccSettingsDialog .cc-settings-line').forEach(line=>line.hidden=!line.textContent.toLowerCase().includes(q));});
 function close(which){if(which==='settings'){settings.hidden=true;settingsBackdrop.hidden=true;}else{selection.hidden=true;selectionBackdrop.hidden=true;}}
 document.querySelectorAll('[data-cc-close]').forEach(b=>b.addEventListener('click',()=>close(b.dataset.ccClose)));
 const search=document.getElementById('ccSearch'),rows=[...document.querySelectorAll('#ccRows tr')];
 search?.addEventListener('input',()=>{const q=search.value.toLowerCase();rows.forEach(r=>r.hidden=!r.dataset.search.includes(q));});
 rows.forEach(r=>r.addEventListener('click',()=>{rows.forEach(x=>x.style.background='');r.style.background='#ffe5a0';}));
 rows.forEach(r=>r.addEventListener('dblclick',()=>location.href=r.dataset.href));
 document.addEventListener('keydown',e=>{
  if(e.key==='F10'){if(!settings.hidden){e.preventDefault();settings.querySelector('button[name=save_credit_settings]')?.click();}else{e.preventDefault();form.requestSubmit(form.querySelector('button[name=save_credit_customer]'));}}
  if(e.key==='F2'&&!e.target.matches('input,textarea,select')){e.preventDefault();location.href='/credit_customers.php?select=1&business_id=<?=$businessId?>&branch_id=<?=$branchId?>';}
  if(e.key==='F12'&&!e.target.matches('input,textarea,select')){e.preventDefault();settings.hidden=false;settingsBackdrop.hidden=false;}
  if(e.key==='Escape'){if(!settings.hidden)close('settings');else if(!selection.hidden)close('selection');}
  if(e.key==='Enter'&&selection&&!selection.hidden&&e.target===search){const visible=rows.filter(r=>!r.hidden);if(visible.length)location.href=visible[0].dataset.href;}
 });
 search?.focus();

 // QuickBill-style movable/resizable Credit Customer Creation window on desktop.
 const win=document.getElementById('bkCreditWindow');
 const surface=document.getElementById('ccFormScreen');
 const title=document.getElementById('bkCreditTitle');
 const desktop=()=>window.matchMedia('(min-width:821px)').matches;
 if(win&&surface&&title&&desktop()){
  const clamp=(value,min,max)=>Math.max(min,Math.min(max,value));
  title.addEventListener('pointerdown',event=>{
   if(!desktop()||event.button!==0||event.target.closest('button,input,select,textarea,a'))return;
   const origin={x:event.clientX,y:event.clientY,left:win.offsetLeft,top:win.offsetTop};
   title.setPointerCapture(event.pointerId);
   const move=e=>{
    const maxLeft=Math.max(0,surface.clientWidth-win.offsetWidth);
    const maxTop=Math.max(0,surface.clientHeight-win.offsetHeight);
    win.style.left=clamp(origin.left+e.clientX-origin.x,0,maxLeft)+'px';
    win.style.top=clamp(origin.top+e.clientY-origin.y,0,maxTop)+'px';
   };
   const stop=()=>{
    title.removeEventListener('pointermove',move);
    title.removeEventListener('pointerup',stop);
    title.removeEventListener('pointercancel',stop);
   };
   title.addEventListener('pointermove',move);
   title.addEventListener('pointerup',stop);
   title.addEventListener('pointercancel',stop);
   event.preventDefault();
  });

  win.querySelectorAll('[data-resize]').forEach(handle=>handle.addEventListener('pointerdown',event=>{
   if(!desktop()||event.button!==0)return;
   const direction=handle.dataset.resize;
   const origin={x:event.clientX,y:event.clientY,left:win.offsetLeft,top:win.offsetTop,width:win.offsetWidth,height:win.offsetHeight};
   handle.setPointerCapture(event.pointerId);
   const move=e=>{
    const dx=e.clientX-origin.x,dy=e.clientY-origin.y;
    let left=origin.left,top=origin.top,width=origin.width,height=origin.height;
    if(direction.includes('e'))width=origin.width+dx;
    if(direction.includes('s'))height=origin.height+dy;
    if(direction.includes('w')){width=origin.width-dx;left=origin.left+dx;}
    if(direction.includes('n')){height=origin.height-dy;top=origin.top+dy;}
    width=Math.max(560,width);height=Math.max(550,height);
    if(direction.includes('w'))left=origin.left+origin.width-width;
    if(direction.includes('n'))top=origin.top+origin.height-height;
    width=Math.min(width,surface.clientWidth-Math.max(0,left));
    height=Math.min(height,surface.clientHeight-Math.max(0,top));
    left=clamp(left,0,Math.max(0,surface.clientWidth-width));
    top=clamp(top,0,Math.max(0,surface.clientHeight-height));
    win.style.left=left+'px';win.style.top=top+'px';
    win.style.width=width+'px';win.style.height=height+'px';
   };
   const stop=()=>{
    handle.removeEventListener('pointermove',move);
    handle.removeEventListener('pointerup',stop);
    handle.removeEventListener('pointercancel',stop);
   };
   handle.addEventListener('pointermove',move);
   handle.addEventListener('pointerup',stop);
   handle.addEventListener('pointercancel',stop);
   event.preventDefault();event.stopPropagation();
  }));
 }
})();
</script>
</body></html>
