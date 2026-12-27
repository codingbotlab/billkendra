<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login(); $uid=(int)$user['id']; $db=bk_db();
require_once __DIR__ . '/includes/subscriptions.php'; bk_subscription_schema($db);

$columns = [
 'print_name'=>"VARCHAR(180) DEFAULT NULL",
 'trade_name'=>"VARCHAR(180) DEFAULT NULL",
 'service_tax_no'=>"VARCHAR(60) DEFAULT NULL",
 'cin_no'=>"VARCHAR(60) DEFAULT NULL",
 'tin_no'=>"VARCHAR(60) DEFAULT NULL",
 'bank_name'=>"VARCHAR(150) DEFAULT NULL",
 'bank_branch_name'=>"VARCHAR(150) DEFAULT NULL",
 'ifs_code'=>"VARCHAR(30) DEFAULT NULL",
 'account_name'=>"VARCHAR(150) DEFAULT NULL",
 'account_no'=>"VARCHAR(80) DEFAULT NULL",
 'account_type'=>"VARCHAR(50) DEFAULT NULL",
 'sync_id'=>"VARCHAR(80) DEFAULT NULL",
 'area'=>"VARCHAR(120) DEFAULT NULL",
 'address2'=>"VARCHAR(255) DEFAULT NULL",
 'address3'=>"VARCHAR(255) DEFAULT NULL",
 'pin_code'=>"VARCHAR(12) DEFAULT NULL",
 'country'=>"VARCHAR(80) DEFAULT 'India'",
 'state'=>"VARCHAR(100) DEFAULT NULL",
 'city'=>"VARCHAR(100) DEFAULT NULL",
 'mobile'=>"VARCHAR(25) DEFAULT NULL",
 'website'=>"VARCHAR(190) DEFAULT NULL",
 'pan'=>"VARCHAR(20) DEFAULT NULL",
 'dealer_type'=>"VARCHAR(80) DEFAULT NULL",
 'effective_date'=>"DATE DEFAULT NULL",
 'financial_year_from'=>"DATE DEFAULT NULL",
 'books_beginning_from'=>"DATE DEFAULT NULL",
 'segments'=>"TEXT DEFAULT NULL",
 'logo_path'=>"VARCHAR(255) DEFAULT NULL"
];
foreach($columns as $name=>$definition){
 $check=$db->query("SHOW COLUMNS FROM bk_businesses LIKE '".$db->real_escape_string($name)."'");
 if($check && $check->num_rows===0) $db->query("ALTER TABLE bk_businesses ADD COLUMN `".$name."` ".$definition);
}
$indianStates=['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry'];
$mode=(string)($_GET['mode']??'create'); if(!in_array($mode,['create','alter','delete'],true))$mode='create';
$id=(int)($_GET['id']??0); $record=null;
if($mode!=='create'){if($id<1){header('Location: /businesses.php?mode='.($mode==='delete'?'delete':'alter'),true,303);exit;}$q=$db->prepare('SELECT * FROM bk_businesses WHERE id=? AND user_id=? LIMIT 1');$q->bind_param('ii',$id,$uid);$q->execute();$record=$q->get_result()->fetch_assoc();$q->close();if(!$record){header('Location: /businesses.php?mode='.($mode==='delete'?'delete':'alter'),true,303);exit;}}
$error=''; $old=$_SERVER['REQUEST_METHOD']==='POST'?$_POST:($record??[]);
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $v=[];
 foreach(array_keys($columns) as $key) $v[$key]=trim((string)($_POST[$key]??''));
 $v['logo_path']=(string)($record['logo_path']??'');
 $uploadError='';
 if(isset($_POST['remove_logo'])) $v['logo_path']='';
 if(isset($_FILES['logo_file']) && is_array($_FILES['logo_file']) && (int)($_FILES['logo_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
  $file=$_FILES['logo_file'];
  if((int)($file['error']??UPLOAD_ERR_OK)!==UPLOAD_ERR_OK) $uploadError='Company logo upload failed. Please choose the image again.';
  elseif((int)($file['size']??0)>2097152) $uploadError='Company logo must be 2 MB or smaller.';
  elseif(!is_uploaded_file((string)($file['tmp_name']??''))) $uploadError='Invalid company logo upload.';
  else{
   $imageInfo=@getimagesize((string)$file['tmp_name']);
   $mime=(string)($imageInfo['mime']??'');
   $extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
   if(!$imageInfo || !isset($extensions[$mime])) $uploadError='Use a JPG, PNG or WebP logo image.';
   else{
    $logoDir=__DIR__.'/uploads/company-logos';
    if(!is_dir($logoDir) && !mkdir($logoDir,0755,true) && !is_dir($logoDir)) $uploadError='Logo folder could not be created.';
    else{
     $logoName=$uid.'-'.bin2hex(random_bytes(12)).'.'.$extensions[$mime];
     if(move_uploaded_file((string)$file['tmp_name'],$logoDir.'/'.$logoName)) $v['logo_path']='uploads/company-logos/'.$logoName;
     else $uploadError='Company logo could not be saved. Please try again.';
    }
   }
  }
 }
 foreach(['effective_date','financial_year_from','books_beginning_from'] as $dateKey){if($v[$dateKey]==='')$v[$dateKey]=null;}
 $name=trim((string)($_POST['business_name']??''));
 $phone=trim((string)($_POST['phone']??'')); $email=trim((string)($_POST['email']??''));
 $gstin=strtoupper(trim((string)($_POST['gstin']??'')));
 $address=trim((string)($_POST['address']??''));
 if($name==='') $error='Company Name is required.';
 elseif($uploadError!=='') $error=$uploadError;
 elseif($v['state']==='') $error='State is required.';
 elseif($v['dealer_type']==='') $error='Dealer Type is required.';
 elseif(!in_array($v['state'],$indianStates,true)) $error='Select a valid Indian state or union territory.';
 elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)) $error='Enter a valid email address.';
 elseif($gstin!==''&&!preg_match('/^[0-9A-Z]{15}$/',$gstin)) $error='GSTIN must contain 15 letters/numbers.';
 elseif($v['ifs_code']!==''&&!preg_match('/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/',$v['ifs_code'])) $error='Enter a valid IFSC code.';
 elseif($mode==='create' && !bk_subscription_limit_status($db,$uid,'branches')['allowed']) $error='Your current plan has reached its business/branch limit.';
 else{

  $type=$v['dealer_type']!==''?$v['dealer_type']:'Other';
  if($mode==='alter' && $record){
   $fields=['business_name','business_type','phone','email','gstin','address',...array_keys($columns)];
   $values=[$name,$type,$phone,$email,$gstin,$address,...array_values($v)];
   $sets=implode(',',array_map(fn($x)=>$x.'=?',$fields));
   $stmt=$db->prepare('UPDATE bk_businesses SET '.$sets.' WHERE id=? AND user_id=?');
   if(!$stmt){$error='Company could not be updated.';}
   else{$types=str_repeat('s',count($values)).'ii';$values[]=$id;$values[]=$uid;$bind=[$types];foreach($values as &$value)$bind[]=&$value;unset($value);call_user_func_array([$stmt,'bind_param'],$bind);if($stmt->execute()){$stmt->close();header('Location: /workspace.php?saved=1',true,303);exit;}$stmt->close();$error='Company could not be updated. Check the details.';}
  }else{
   $fields=['user_id','business_name','business_type','phone','email','gstin','address',...array_keys($columns)];
   $values=[$uid,$name,$type,$phone,$email,$gstin,$address,...array_values($v)];
   $types='issssss'.str_repeat('s',count($columns));
   $sql='INSERT INTO bk_businesses ('.implode(',',array_map(fn($x)=>$x,$fields)).') VALUES ('.implode(',',array_fill(0,count($fields),'?')).')';
   $stmt=$db->prepare($sql);
   if(!$stmt){$error='Company could not be created. Please try again.';}
   else{$bind=[$types];foreach($values as &$value)$bind[]=&$value;unset($value);call_user_func_array([$stmt,'bind_param'],$bind);if($stmt->execute()){$newId=(int)$db->insert_id;$stmt->close();$branchName=$name.' - Main Branch';$br=$db->prepare('INSERT INTO bk_branches (user_id,business_id,branch_name,phone,email,gstin,address,state) VALUES (?,?,?,?,?,?,?,?)');if($br){$br->bind_param('iissssss',$uid,$newId,$branchName,$phone,$email,$gstin,$address,$v['state']);$br->execute();$br->close();}header('Location: /workspace.php?saved=1',true,303);exit;}$stmt->close();$error='Company could not be saved. Check the details and try again.';}
  }
 }
}
function field(string $label,string $name,string $type='text',string $extra=''): void {
 global $old;
 $default=$name==='country'?'India':'';
 if(in_array($name,['financial_year_from','books_beginning_from'],true)){
  $fyYear=(int)date('Y');if((int)date('n')<4)$fyYear--;
  $default=sprintf('%04d-04-01',$fyYear);
 }
 $value=(string)($old[$name]??$default);
 echo '<label class="field"><span>'.bk_e($label).'</span>';
 if($type==='textarea') echo '<textarea name="'.bk_e($name).'" '.$extra.'>'.bk_e($value).'</textarea>';
 else echo '<input type="'.bk_e($type).'" name="'.bk_e($name).'" value="'.bk_e($value).'" '.$extra.'>';
 echo '</label>';
}
$indianStates=['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry'];
$segments=['Readymade Garments','Footwear','Electricals and Electronics','Mobile Phones','Opticals','Home and Furniture','Mattress','Books and Stationery','Grocery','General Store','Hardware','Jewellery','Cosmetics','Other'];
?><!doctype html>
<html lang="en">
<head>
<?php require_once __DIR__.'/includes/theme-runtime.php'; ?>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $mode==='alter'?'Alter Company':($mode==='delete'?'Delete Company':'Create Company') ?> | BillKendra</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
*{box-sizing:border-box}
html,body{margin:0;min-height:100%;background:#888!important;color:#102e49;font:12px Tahoma,"Segoe UI",Arial,sans-serif}
.bk-company-window{position:fixed;z-index:800;left:4px;top:94px;width:575px;height:590px;min-width:550px;min-height:520px;max-width:calc(100vw - 10px);max-height:calc(100dvh - 100px);display:flex;flex-direction:column;background:#c4dcf8;border:1px solid #638eb9;border-radius:5px;box-shadow:0 5px 18px #203b5550;overflow:auto;resize:both}
.bk-company-caption{height:40px;min-height:40px;padding:0 8px 0 12px;display:flex;align-items:center;justify-content:space-between;gap:8px;background:linear-gradient(#91cef7,#1769b8);border-bottom:1px solid #14599c;color:#fff;font-size:18px;font-weight:500;cursor:move;user-select:none;touch-action:none}
.bk-company-tools{display:flex;align-items:center;gap:4px}
.bk-company-tools button{width:24px;height:23px;padding:0;border:1px solid #b5d8f3;border-radius:3px;background:linear-gradient(#fff,#d5e9f9);color:#164b7b;font-size:13px;line-height:1;cursor:pointer}
.bk-company-content{position:relative;flex:1;min-height:0;padding:9px 29px 8px 10px;overflow:auto}
.bk-company-basic{position:static;min-width:0;min-height:370px;padding-right:0}
.bk-company-fields{display:flex;flex-direction:column;width:100%;gap:2px;align-content:start}
.bk-company-fields .field{min-width:0;width:100%;display:grid;grid-template-columns:88px minmax(0,1fr);align-items:center;gap:4px;margin:0;color:#193b5a}
.bk-company-fields .field span{font-size:11px;white-space:nowrap}
.bk-company-fields .field input,.bk-company-fields .field select,.bk-company-fields .field textarea{width:100%;min-width:0;height:22px;padding:2px 5px;border:1px solid #9bb9d6;border-radius:1px;background:#fff;color:#111;font:11px Tahoma,Arial,sans-serif}
.bk-company-fields .field textarea{height:64px;min-height:64px;resize:vertical}
.bk-company-pair{display:grid;grid-template-columns:1fr 1fr;gap:6px;min-width:0}
.bk-company-pair .field{grid-template-columns:78px minmax(0,1fr)}
.bk-company-logo{position:absolute;right:0;top:150px;width:110px;display:flex;flex-direction:column;align-items:stretch;gap:4px}
.bk-company-logo-preview{width:110px;height:110px;display:flex;align-items:center;justify-content:center;border:1px solid #9bb9d6;background:#fff;color:#55748e;overflow:hidden}
.bk-company-logo-preview img{max-width:100%;max-height:100%;object-fit:contain}
.bk-company-logo input{width:100%;font:10px Tahoma,Arial}
.bk-company-logo label{font-size:11px;color:#173c5e}
.bk-company-logo .remove-logo{display:flex;align-items:center;gap:4px}
.bk-company-logo .remove-logo input{width:auto;height:auto}
.bk-company-advance-tab{position:absolute;right:0;top:10px;bottom:8px;width:25px;display:flex;align-items:center;justify-content:center;writing-mode:vertical-rl;transform:rotate(180deg);border:1px solid #92b3d4;border-left:0;border-radius:3px 0 0 3px;background:linear-gradient(#eaf4ff,#b6d3f0);color:#173f68;font-size:11px;font-weight:700;cursor:pointer}
.bk-company-advance-panel{display:none;min-width:0;padding:8px;border:1px solid #91b2d0;background:#d3e6fa}
.bk-company-window.show-advance{width:min(900px,calc(100vw - 10px))}
.bk-company-window.show-advance .bk-company-content{padding-right:29px}
.bk-company-window.show-advance .bk-company-layout{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(300px,.95fr);gap:9px;padding-right:0}
.bk-company-window.show-advance .bk-company-basic{position:relative;padding-right:120px}
.bk-company-window.show-advance .bk-company-logo{right:5px;width:105px}
.bk-company-window.show-advance .bk-company-advance-panel{display:block}
.bk-company-layout{position:relative;display:block;padding-right:130px;min-height:370px}
.bk-company-advanced-grid{display:grid;grid-template-columns:1fr 1fr;gap:6px 8px}
.bk-company-advanced-grid .field{grid-template-columns:92px minmax(0,1fr)}
.bk-company-advanced-title{font-weight:700;color:#16416a;margin:0 0 7px;padding-bottom:5px;border-bottom:1px solid #9bb9d6}
.bk-company-segments{display:grid;grid-template-columns:1fr 1fr;gap:5px 8px;margin-top:10px;padding:7px;background:#edf6ff;border:1px solid #a3bed8}
.bk-company-segments label{display:flex;align-items:center;gap:5px;font-size:11px}
.bk-company-segments input{margin:0}
.bk-company-actions{min-height:58px;flex:0 0 auto;display:flex;align-items:center;justify-content:flex-end;gap:9px;padding:6px 10px;background:#bdd7f3;border-top:1px solid #91b4d4}
.bk-company-btn{min-width:78px;height:48px;padding:4px 9px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;border:1px solid #88aaca;border-radius:3px;background:linear-gradient(#fafdff,#c7def5);color:#153d62;font:700 11px Tahoma,Arial;cursor:pointer;text-decoration:none}
.bk-company-btn i{font-size:21px;line-height:1}
.bk-company-btn:hover{background:#e9f4ff}
.bk-company-status{min-height:20px;padding:3px 7px;background:linear-gradient(#4e9bd8,#1766b2);color:#fff;font-size:10px}
.bk-company-error{margin:7px 9px 0;padding:7px 9px;background:#fff0ed;border:1px solid #dcaaa1;color:#8a2d25;font-size:12px}
.bk-company-window.minimized{height:40px!important;min-height:40px!important;resize:none;overflow:hidden}
.bk-company-window.minimized .bk-company-content,.bk-company-window.minimized .bk-company-actions,.bk-company-window.minimized .bk-company-status{display:none}
.bk-company-window.maximized{left:4px!important;top:94px!important;width:calc(100vw - 8px)!important;height:calc(100dvh - 100px)!important;max-width:none!important;max-height:none!important;transform:none!important;resize:none}
.bk-company-restore{display:none;position:fixed;left:8px;bottom:8px;z-index:9000;padding:9px 14px;border:1px solid #6e9bc3;border-radius:4px;background:#c4dcf8;color:#173f68;font:700 12px Tahoma,Arial;cursor:pointer}
.bk-company-window.minimized~.bk-company-restore{display:block}
.bk-company-readonly input:disabled,.bk-company-readonly select:disabled,.bk-company-readonly textarea:disabled{background:#e7edf3;color:#4b5e70}
@media(max-width:760px){
 .bk-company-window{left:0;top:94px;width:100vw;height:calc(100dvh - 94px);min-width:0;min-height:0;max-width:100vw;max-height:none;border:0;border-radius:0;resize:none}
 .bk-company-caption{cursor:default}
 .bk-company-layout{padding-right:0;min-height:0}
 .bk-company-basic{padding-right:0;min-height:0}
 .bk-company-fields{width:100%;gap:7px}
 .bk-company-fields .field{grid-template-columns:105px minmax(0,1fr)}
 .bk-company-pair .field{grid-template-columns:70px minmax(0,1fr)}
 .bk-company-logo{position:static;display:grid;grid-template-columns:80px 1fr;align-items:center;width:auto;height:auto;margin-top:8px}
 .bk-company-logo-preview{width:78px;height:78px;grid-row:span 2}
 .bk-company-window.show-advance{width:100vw}
 .bk-company-window.show-advance .bk-company-layout{display:block}
 .bk-company-advance-panel{margin-top:9px}
 .bk-company-advanced-grid{grid-template-columns:1fr}
 .bk-company-advanced-grid .field{grid-template-columns:105px minmax(0,1fr)}
 .bk-company-advance-tab{top:45px;bottom:auto;height:30px;width:auto;right:0;padding:5px 8px;writing-mode:horizontal-tb;transform:none;border:1px solid #92b3d4;border-radius:3px}
 .bk-company-content{padding:10px 12px}
 .bk-company-actions{position:sticky;bottom:0}
 .bk-company-btn{flex:1;max-width:120px}
}
/* Shared QuickBill top header used on every Company screen. */
/* Company topbar: fixed above the QuickBill side launcher and form window. */
 body{padding-top:48px!important}
 .top{position:fixed!important;top:0!important;left:264px!important;right:0!important;z-index:20000!important;height:48px;min-height:48px;display:flex;align-items:center;padding:0 18px;background:#cfe7f4;border-bottom:1px solid #9fc5da;font:12px Tahoma,"Segoe UI",Arial,sans-serif}
 .top .logo{font-size:19px;font-weight:800;color:#111;text-decoration:none}.top .logo b{color:#176b4b}
 .top .right{margin-left:auto}.top .right a{color:#17384a;text-decoration:none;font-weight:700}
 @media(max-width:820px){.top{left:0!important;right:0!important;height:48px;min-height:48px;padding:0 12px}}
</style>
</head>
<body>
<header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></span></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<?php $returnUrl=$mode==='create'?'/workspace.php':'/businesses.php?mode='.($mode==='delete'?'delete':'alter'); $logoUrl=trim((string)($old['logo_path']??'')); ?>
<form id="bkCompanyForm" class="bk-company-window <?=$mode==='delete'?'bk-company-readonly':''?>" method="post" enctype="multipart/form-data" action="<?=$mode==='delete'?'/businesses.php?mode=delete':''?>">
 <div class="bk-company-caption" id="bkCompanyCaption">
  <span><?= $mode==='alter'?'Alter Company':($mode==='delete'?'Delete Company':'Create Company') ?></span>
  <div class="bk-company-tools">
   <button type="button" id="bkCompanyMin" aria-label="Minimize">−</button>
   <button type="button" id="bkCompanyMax" aria-label="Maximize">□</button>
   <a href="<?=bk_e($returnUrl)?>" class="bk-company-tools-close" style="width:24px;height:23px;display:grid;place-items:center;border:1px solid #b5d8f3;border-radius:3px;background:linear-gradient(#fff,#d5e9f9);color:#164b7b;text-decoration:none" aria-label="Close">×</a>
  </div>
 </div>
 <?php if($error):?><div class="bk-company-error"><?=bk_e($error)?></div><?php endif;?>
 <div class="bk-company-content">
  <div class="bk-company-layout">
   <section class="bk-company-basic">
    <div class="bk-company-fields">
     <?php field('Company Name *','business_name','text','required maxlength="180"');?>
     <?php field('Address 1','address','text','maxlength="255"');?>
     <?php field('Address 2','address2','text','maxlength="255"');?>
     <?php field('Address 3','address3','text','maxlength="255"');?>
     <div class="bk-company-pair"><?php field('Area','area','text','maxlength="120"');?><?php field('Pin','pin_code','text','maxlength="12" inputmode="numeric"');?></div>
     <label class="field"><span>Country</span><select name="country"><option value="India" <?=((string)($old['country']??'India')==='India'?'selected':'')?>>India</option><?php foreach(['Nepal','Bangladesh','Bhutan','Sri Lanka','United Arab Emirates','United States','United Kingdom','Other'] as $countryName):?><option value="<?=bk_e($countryName)?>" <?=((string)($old['country']??'')===$countryName?'selected':'')?>><?=bk_e($countryName)?></option><?php endforeach;?></select></label>
     <label class="field"><span>State *</span><select name="state" required><option value="">Select State</option><?php foreach($indianStates as $stateName):?><option value="<?=bk_e($stateName)?>" <?=((string)($old['state']??'')===$stateName?'selected':'')?>><?=bk_e($stateName)?></option><?php endforeach;?></select></label>
     <?php field('City','city','text','maxlength="100"');?>
     <div class="bk-company-pair"><?php field('Phone','phone','tel','maxlength="25"');?><?php field('Mobile','mobile','tel','maxlength="25"');?></div>
     <?php field('E-mail','email','email','maxlength="190"');?>
     <?php field('Website','website','url','maxlength="190"');?>
     <div class="bk-company-pair"><?php field('PAN','pan','text','maxlength="20"');?><label class="field"><span>Dealer Type *</span><select name="dealer_type" required><option value="">Select</option><?php foreach(['Retailer','Wholesaler','Distributor','Manufacturer','Service Provider','Other'] as $d):?><option value="<?=bk_e($d)?>" <?=((string)($old['dealer_type']??'')===$d?'selected':'')?>><?=bk_e($d)?></option><?php endforeach;?></select></label></div>
     <div class="bk-company-pair"><?php field('GSTIN','gstin','text','maxlength="15"');?><?php field('Effective Date','effective_date','date');?></div>
     <div class="bk-company-pair"><?php field('Financial Year','financial_year_from','date');?><?php field('Books from','books_beginning_from','date');?></div>
    </div>
    <div class="bk-company-logo">
     <div class="bk-company-logo-preview" id="bkCompanyLogoPreview"><?php if($logoUrl!==''):?><img src="/<?=bk_e(ltrim($logoUrl,'/'))?>" alt="Company logo"><?php else:?><i class="bi bi-image" style="font-size:28px"></i><?php endif;?></div>
     <label>Logo <input type="file" name="logo_file" id="bkCompanyLogoInput" accept="image/png,image/jpeg,image/webp"></label>
     <?php if($logoUrl!==''):?><label class="remove-logo"><input type="checkbox" name="remove_logo" value="1"> Remove Logo</label><?php endif;?>
    </div>
   </section>
   <section class="bk-company-advance-panel">
    <h3 class="bk-company-advanced-title">Advance Option</h3>
    <div class="bk-company-advanced-grid">
     <?php field('Print Name','print_name','text','maxlength="180"');?>
     <?php field('Trade Name','trade_name','text','maxlength="180"');?>
     <?php field('Service Tax No.','service_tax_no','text','maxlength="60"');?>
     <?php field('CIN No.','cin_no','text','maxlength="60"');?>
     <?php field('TIN No.','tin_no','text','maxlength="60"');?>
     <?php field('Bank Name','bank_name','text','maxlength="150"');?>
     <?php field('Branch Name','bank_branch_name','text','maxlength="150"');?>
     <?php field('IFS Code','ifs_code','text','maxlength="30"');?>
     <?php field('Account Name','account_name','text','maxlength="150"');?>
     <?php field('Account No.','account_no','text','maxlength="80"');?>
     <?php field('Account Type','account_type','text','maxlength="50"');?>
     <?php field('Sync Id','sync_id','text','maxlength="80"');?>
    </div>
    <div class="bk-company-segments"><strong style="grid-column:1/-1">Business Segments</strong><?php $selected=array_filter(array_map('trim',explode(',',(string)($old['segments']??''))));foreach($segments as $seg):?><label><input type="checkbox" name="segment_list[]" value="<?=bk_e($seg)?>" <?=in_array($seg,$selected,true)?'checked':''?>> <?=bk_e($seg)?></label><?php endforeach;?></div>
   </section>
  </div>
  <button type="button" class="bk-company-advance-tab" id="bkCompanyAdvance" aria-expanded="false">› &nbsp; Advance Option</button>
 </div>
 <div class="bk-company-actions">
  <input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>">
  <?php if($mode==='delete'):?>
   <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$id?>">
   <button class="bk-company-btn" type="submit" onclick="return confirm('Delete this company? Linked transactions and records must be handled first.');"><i class="bi bi-trash3"></i>Delete</button>
  <?php else:?>
   <input type="hidden" name="id" value="<?=$id?>">
   <input type="hidden" name="segments" id="segmentsValue" value="<?=bk_e((string)($old['segments']??''))?>">
   <button class="bk-company-btn" type="submit"><i class="bi bi-save"></i>Save [F10]</button>
  <?php endif;?>
  <a class="bk-company-btn" href="<?=bk_e($returnUrl)?>"><i class="bi bi-box-arrow-right"></i>Exit</a>
 </div>
 <div class="bk-company-status">Status</div>
</form>
<button type="button" class="bk-company-restore" id="bkCompanyRestore">Restore Company Window</button>
<script>
(function(){
 const win=document.getElementById('bkCompanyForm'),bar=document.getElementById('bkCompanyCaption');
 const advance=document.getElementById('bkCompanyAdvance'),restore=document.getElementById('bkCompanyRestore');
 const isDelete=<?=json_encode($mode==='delete')?>;
 if(isDelete){win.querySelectorAll('input,select,textarea').forEach(el=>{if(!['csrf_token','action','id'].includes(el.name))el.disabled=true;});}
 advance.addEventListener('click',()=>{const open=win.classList.toggle('show-advance');advance.setAttribute('aria-expanded',open?'true':'false');advance.textContent=open?'‹  Hide Advance':'›  Advance Option';});
 document.getElementById('bkCompanyMin').addEventListener('click',()=>win.classList.add('minimized'));
 restore.addEventListener('click',()=>win.classList.remove('minimized'));
 document.getElementById('bkCompanyMax').addEventListener('click',()=>win.classList.toggle('maximized'));
 let drag=null;
 bar.addEventListener('pointerdown',e=>{if(e.target.closest('a,button')||innerWidth<=760||win.classList.contains('maximized'))return;const r=win.getBoundingClientRect();drag={x:e.clientX-r.left,y:e.clientY-r.top};bar.setPointerCapture(e.pointerId);});
 bar.addEventListener('pointermove',e=>{if(!drag)return;win.style.left=Math.max(0,Math.min(innerWidth-win.offsetWidth,e.clientX-drag.x))+'px';win.style.top=Math.max(94,Math.min(innerHeight-80,e.clientY-drag.y))+'px';});
 bar.addEventListener('pointerup',()=>drag=null);bar.addEventListener('pointercancel',()=>drag=null);
 bar.addEventListener('dblclick',e=>{if(!e.target.closest('button,a'))win.classList.toggle('maximized');});
 document.addEventListener('keydown',e=>{if(e.key==='F10'&&!isDelete){e.preventDefault();win.requestSubmit();}});
 const logoInput=document.getElementById('bkCompanyLogoInput');
 if(logoInput)logoInput.addEventListener('change',()=>{const f=logoInput.files&&logoInput.files[0];if(!f)return;const img=new Image();img.onload=()=>{const box=document.getElementById('bkCompanyLogoPreview');box.innerHTML='';box.appendChild(img);img.style.maxWidth='100%';img.style.maxHeight='100%';img.style.objectFit='contain';};img.src=URL.createObjectURL(f);});
 const form=document.getElementById('bkCompanyForm');
 form.addEventListener('submit',()=>{const hidden=document.getElementById('segmentsValue');if(hidden)hidden.value=[...form.querySelectorAll('input[name="segment_list[]"]:checked')].map(x=>x.value).join(', ');});
})();
</script>
<script src="/assets/js/mobile-nav.js?v=1" defer></script>
</body></html>
