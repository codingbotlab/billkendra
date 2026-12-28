<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login(); $uid=(int)$user['id']; $db=bk_db();

require_once __DIR__ . '/includes/subscriptions.php';
$branchExtraColumns=['is_active'=>'TINYINT(1) NOT NULL DEFAULT 1','logo_path'=>'VARCHAR(255) DEFAULT NULL','contact_person'=>'VARCHAR(120) DEFAULT NULL','alternate_phone'=>'VARCHAR(25) DEFAULT NULL','website'=>'VARCHAR(190) DEFAULT NULL','address_line2'=>'VARCHAR(255) DEFAULT NULL','city'=>'VARCHAR(100) DEFAULT NULL','district'=>'VARCHAR(100) DEFAULT NULL','pincode'=>'VARCHAR(12) DEFAULT NULL','landmark'=>'VARCHAR(180) DEFAULT NULL','country'=>"VARCHAR(100) DEFAULT 'India'"];
foreach($branchExtraColumns as $column=>$definition){$check=$db->query("SHOW COLUMNS FROM bk_branches LIKE '".$db->real_escape_string($column)."'");if($check&&$check->num_rows===0){$db->query("ALTER TABLE bk_branches ADD COLUMN ".$column." ".$definition);}}
$s=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY id');
$s->bind_param('i',$uid); $s->execute(); $rs=$s->get_result(); $businesses=[];
while($r=$rs->fetch_assoc()) $businesses[]=$r; $s->close();
if(!$businesses) bk_redirect('/onboarding.php');
$owned=[]; foreach($businesses as $b) $owned[(int)$b['id']]=$b['business_name'];
$businessId=(int)($_GET['business_id']??0);
if($businessId && !isset($owned[$businessId])) $businessId=0;
if(!$businessId) $businessId=(int)$businesses[0]['id'];
$error=''; $notice=isset($_GET['saved'])?'Branch saved successfully.':(isset($_GET['deleted'])?'Branch deleted successfully.':''); $editId=(int)($_GET['edit']??0); $editing=null;
if($editId){
 $q=$db->prepare('SELECT * FROM bk_branches WHERE id=? AND user_id=?');
 $q->bind_param('ii',$editId,$uid); $q->execute(); $editing=$q->get_result()->fetch_assoc(); $q->close();
 if(!$editing) $editId=0;
 else $businessId=(int)$editing['business_id'];
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $action=(string)($_POST['action']??'save');
 if($action==='toggle_status'){
  $toggleId=(int)($_POST['id']??0);$newStatus=(int)($_POST['is_active']??0);$toggleBusinessId=(int)($_POST['business_id']??0);
  $parentActive=1;
  if($newStatus===1){$p=$db->prepare('SELECT is_active FROM bk_businesses WHERE id=? AND user_id=? LIMIT 1');if($p){$p->bind_param('ii',$toggleBusinessId,$uid);$p->execute();$parent=$p->get_result()->fetch_assoc();$parentActive=(int)($parent['is_active']??0);$p->close();}else{$parentActive=0;}}
  $q=$parentActive?$db->prepare('UPDATE bk_branches SET is_active=? WHERE id=? AND user_id=? AND business_id=?'):false;
  if($q){$q->bind_param('iiii',$newStatus,$toggleId,$uid,$toggleBusinessId);$ok=$q->execute()&&$q->affected_rows>=0;$q->close();}else{$ok=false;}
  header('Content-Type: application/json; charset=utf-8');echo json_encode(['success'=>$ok,'is_active'=>$newStatus,'message'=>$ok?'Status updated.':($parentActive?'Could not update status.':'Activate the business first.')]);exit;
 }
 if($action==='delete'){
  $deleteId=(int)($_POST['id']??0);$targetBusinessId=(int)($_POST['business_id']??0);
  if(!isset($owned[$targetBusinessId])){$error='Invalid business.';}
  else{
   $linked=0;
   foreach(['bk_suppliers','bk_purchases','bk_sales','bk_expenses','bk_staff'] as $table){$check=$db->prepare("SELECT COUNT(*) n FROM {$table} WHERE branch_id=? AND user_id=? AND business_id=?");if($check){$check->bind_param('iii',$deleteId,$uid,$targetBusinessId);$check->execute();$linked+=(int)($check->get_result()->fetch_assoc()['n']??0);$check->close();}}
   if($linked){$error='Branch has linked suppliers, transactions, expenses or staff. Move/delete linked records first.';}
   else{$del=$db->prepare('DELETE FROM bk_branches WHERE id=? AND user_id=? AND business_id=?');$del->bind_param('iii',$deleteId,$uid,$targetBusinessId);if($del->execute()&&$del->affected_rows){$del->close();bk_redirect('/branches.php?business_id='.$targetBusinessId.'&deleted=1');}else{$error='Branch could not be deleted.';$del->close();}}
  }
 } else {
 $id=(int)($_POST['id']??0); $targetBusinessId=(int)($_POST['business_id']??0);
 $name=trim((string)($_POST['branch_name']??'')); $phone=trim((string)($_POST['phone']??''));
 $email=trim((string)($_POST['email']??'')); $gstin=strtoupper(trim((string)($_POST['gstin']??'')));
 $address=trim((string)($_POST['address']??'')); $contactPerson=trim((string)($_POST['contact_person']??'')); $alternatePhone=trim((string)($_POST['alternate_phone']??'')); $website=trim((string)($_POST['website']??'')); $addressLine2=trim((string)($_POST['address_line2']??'')); $city=trim((string)($_POST['city']??'')); $district=trim((string)($_POST['district']??'')); $state=trim((string)($_POST['state']??'')); $pincode=trim((string)($_POST['pincode']??'')); $landmark=trim((string)($_POST['landmark']??'')); $country=trim((string)($_POST['country']??'India')); $logoPath=''; $oldLogoPath=''; if($id>0){$old=$db->prepare('SELECT logo_path FROM bk_branches WHERE id=? AND user_id=? LIMIT 1');if($old){$old->bind_param('ii',$id,$uid);$old->execute();$oldRow=$old->get_result()->fetch_assoc();$oldLogoPath=(string)($oldRow['logo_path']??'');$old->close();}}
 if(!empty($_FILES['branch_logo']['name'])&&is_uploaded_file($_FILES['branch_logo']['tmp_name'])){
  if((int)$_FILES['branch_logo']['size']>2097152){$error='Branch logo must be 2 MB or smaller.';}
  else{$mime=(new finfo(FILEINFO_MIME_TYPE))->file($_FILES['branch_logo']['tmp_name']);$extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
   if(!isset($extensions[$mime])){$error='Upload logo as JPG, PNG or WEBP.';}
   else{$dir=__DIR__.'/uploads/branch-logos';if(!is_dir($dir)&&!mkdir($dir,0755,true)&&!is_dir($dir)){$error='Could not create branch logo upload folder.';}
    else{$fileName='branch_'.$uid.'_'.bin2hex(random_bytes(8)).'.'.$extensions[$mime];if(move_uploaded_file($_FILES['branch_logo']['tmp_name'],$dir.'/'.$fileName))$logoPath='/uploads/branch-logos/'.$fileName;else $error='Branch logo upload failed.';}
   }
  }
 }
 $branchLimitExceeded=false;
 if(!$id){bk_subscription_schema($db);$branchLimitExceeded=!bk_subscription_limit_status($db,$uid,'branches')['allowed'];}
 if($error!==''){} elseif(!isset($owned[$targetBusinessId])) $error='Please select a valid business.';
 elseif($name==='') $error='Branch name is required.';
 elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)) $error='Enter a valid email address.';
 elseif($website!==''&&!filter_var($website,FILTER_VALIDATE_URL)) $error='Enter a valid website URL including https://.';
 elseif($pincode!==''&&!preg_match('/^[0-9]{4,12}$/',$pincode)) $error='Enter a valid PIN code.';
 elseif($gstin!==''&&!preg_match('/^[0-9A-Z]{15}$/',$gstin)) $error='GSTIN must contain 15 letters/numbers.';
 elseif($branchLimitExceeded) $error='Your current plan has reached its branch limit. Upgrade your plan to add another branch.';
 else{
  if($id){
   $sql='UPDATE bk_branches SET business_id=?,branch_name=?,phone=?,email=?,gstin=?,address=?,contact_person=?,alternate_phone=?,website=?,address_line2=?,city=?,district=?,state=?,pincode=?,landmark=?,country=?'.($logoPath!==''?',logo_path=?':'').',updated_at=NOW() WHERE id=? AND user_id=?';
   $q=$db->prepare($sql);
   if($logoPath!=='')$q->bind_param('issssssssssssssssii',$targetBusinessId,$name,$phone,$email,$gstin,$address,$contactPerson,$alternatePhone,$website,$addressLine2,$city,$district,$state,$pincode,$landmark,$country,$logoPath,$id,$uid);
   else $q->bind_param('isssssssssssssssii',$targetBusinessId,$name,$phone,$email,$gstin,$address,$contactPerson,$alternatePhone,$website,$addressLine2,$city,$district,$state,$pincode,$landmark,$country,$id,$uid);
   $updated=$q->execute(); $q->close(); if($updated){$notice='Branch updated and linked to '.$owned[$targetBusinessId].'.';if($logoPath!==''&&$oldLogoPath!==''&&$oldLogoPath!==$logoPath&&str_starts_with($oldLogoPath,'/uploads/branch-logos/')){$oldFile=__DIR__.'/uploads/branch-logos/'.basename($oldLogoPath);if(is_file($oldFile))@unlink($oldFile);}}else{$error='Branch update failed. Please try again.';}
  }else{
   $q=$db->prepare('INSERT INTO bk_branches (user_id,business_id,branch_name,phone,email,gstin,address,contact_person,alternate_phone,website,address_line2,city,district,state,pincode,landmark,country,logo_path) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
   $q->bind_param('iissssssssssssssss',$uid,$targetBusinessId,$name,$phone,$email,$gstin,$address,$contactPerson,$alternatePhone,$website,$addressLine2,$city,$district,$state,$pincode,$landmark,$country,$logoPath);
   $q->execute(); $q->close(); $notice='Branch added under '.$owned[$targetBusinessId].'.';
  }
  $businessId=$targetBusinessId; $editId=0; $editing=null; bk_redirect('/branches.php?business_id='.$targetBusinessId.'&saved=1');
 }
 }
}
$show=isset($_GET['add'])||$editId>0||($error!==''&&(string)($_POST['action']??'save')!=='delete');
if($show && !$editing && !$businessId) $businessId=(int)$businesses[0]['id'];
if($show && !$editing && $_SERVER['REQUEST_METHOD']==='POST' && isset($owned[(int)($_POST['business_id']??0)])) $businessId=(int)$_POST['business_id'];
if($show && $editId===0 && !$editing && isset($_POST['branch_name'])) $editing=null;
 $list=$db->prepare('SELECT br.*,b.business_name,b.is_active AS business_is_active FROM bk_branches br JOIN bk_businesses b ON b.id=br.business_id AND b.user_id=br.user_id WHERE br.user_id=? AND br.business_id=? ORDER BY br.id');
$list->bind_param('ii',$uid,$businessId);
$list->execute(); $res=$list->get_result(); $branches=[]; while($r=$res->fetch_assoc()) $branches[]=$r; $list->close();
$businessName=$owned[$businessId];
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Branches | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}
:root{color-scheme:light}
html,body{min-height:100vh;margin:0;background:#dceef7;color:#111;font:13px Tahoma,"Segoe UI",Arial,sans-serif}
body{display:flex;flex-direction:column}
.top{height:58px;flex:0 0 58px;display:flex;align-items:center;gap:22px;padding:0 22px;background:#cfe7f4;border-bottom:1px solid #9fc5da}
.logo{font-size:19px;font-weight:800;color:#111;text-decoration:none}.logo b{color:#176b4b}.right{margin-left:auto}.right a{color:#111;text-decoration:none}
.nav{min-height:43px;background:#cfe7f4;border-bottom:1px solid #9fc5da;display:flex;align-items:stretch;flex-wrap:wrap;padding:0 20px;gap:3px;overflow:visible}
.nav>a,.nav>.menu-group>.menu-parent{display:flex;align-items:center;gap:8px;min-height:43px;padding:0 15px;color:#111;text-decoration:none;font-weight:600;border-bottom:2px solid transparent;white-space:nowrap}
.nav>a:hover,.nav>.menu-group>.menu-parent:hover{background:#b9dced;color:#111}
.nav .menu-group{position:relative;display:flex;align-items:stretch}.nav .menu-parent{cursor:pointer}.nav .menu-parent .bi-chevron-down{font-size:10px}
.nav .submenu{display:none;position:absolute;z-index:100;top:100%;left:0;min-width:190px;padding:5px;background:#f7fbfe;border:1px solid #9fc5da;box-shadow:0 8px 20px #14251b20}
.nav .menu-group:hover .submenu,.nav .menu-group:focus-within .submenu{display:block}
.nav .submenu a{display:flex;align-items:center;gap:9px;padding:10px 12px;color:#111;font-size:12px;font-weight:600;text-decoration:none;white-space:nowrap;border-radius:3px}
.nav .submenu a:hover,.nav .submenu a.active{background:#dceef7;color:#111}
.wrap{flex:1 0 auto;width:100%;max-width:none;min-height:calc(100vh - 101px);margin:0;padding:18px 20px;background:transparent}
.head{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:12px 15px;margin:0 0 14px;background:linear-gradient(#fafdff,#d8ebf6);border:1px solid #9fc5da;border-radius:4px;box-shadow:inset 0 1px #fff,0 2px 5px #31576c18}
.head h1{margin:0 0 4px;color:#102b3b;font:700 23px Tahoma,"Segoe UI",Arial,sans-serif}.muted{color:#405968;font-size:13px}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:36px;padding:8px 13px;border:1px solid #78a9c4;border-radius:4px;font:700 12px Tahoma,"Segoe UI",Arial,sans-serif;text-decoration:none;cursor:pointer}
.primary{background:#c5e4f4;color:#102b3b;border-color:#78a9c4}.secondary{background:#edf6fb;color:#102b3b;border-color:#a8c7d9}
.btn:hover{background:#b9dced;border-color:#5796b8;color:#071d2a}
.panel{width:100%;padding:12px;background:#f7fbfe;color:#111;border:1px solid #9fc5da;border-radius:4px;box-shadow:inset 0 1px #fff,0 1px 2px #254a601c}
.picker{display:flex;align-items:center;gap:9px}.picker label{font-size:12px;font-weight:700;color:#17384a;white-space:nowrap}
.select{min-width:240px;padding:9px 12px;background:#fff;border:1px solid #8fb6ca;border-radius:4px;color:#111;font:13px Tahoma,"Segoe UI",Arial,sans-serif}
.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:850px}th,td{text-align:left;padding:11px 9px;border-bottom:1px solid #d8e8f1;font-size:12px}th{background:#dceef7;color:#17384a;font-weight:700}td strong{font-size:12px}td a{color:#174b68;font-weight:700}.address{min-width:200px;max-width:330px;white-space:normal;overflow-wrap:anywhere}
.branch-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:14px}.branch-card{min-width:0;padding:0;background:linear-gradient(180deg,#fff,#f0f8fc);border:1px solid #a9c9da;border-radius:5px;box-shadow:0 2px 6px #254a6012;overflow:hidden}.branch-card.is-inactive{opacity:.48;filter:grayscale(.85);transition:opacity .2s,filter .2s}.branch-card-head{padding:15px}.branch-card-logo{width:100%;height:150px;display:flex;align-items:center;justify-content:center;padding:10px 14px;background:#fff;border-bottom:1px solid #c5dce9;overflow:hidden}.branch-card-logo img{display:block;width:100%;height:100%;object-fit:fill}.branch-card-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding-bottom:12px;border-bottom:1px solid #d5e6ef}.branch-business{font-size:10px;font-weight:700;color:#587484;text-transform:uppercase;letter-spacing:.3px}.branch-title-wrap{min-width:0;flex:1}.branch-title-line{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.branch-card h2{margin:3px 0 0;color:#17384a;font-size:13px;line-height:1.25}.branch-inline-status{display:inline-flex;align-items:center;gap:6px;cursor:pointer;font-size:11px;font-weight:700;color:#24536b;white-space:nowrap}.branch-inline-status input{position:absolute;opacity:0;width:1px;height:1px}.branch-inline-switch{position:relative;width:34px;height:19px;border-radius:20px;background:#aab8c1;transition:background .18s;flex:0 0 34px}.branch-inline-switch:after{content:"";position:absolute;top:2px;left:2px;width:15px;height:15px;border-radius:50%;background:#fff;box-shadow:0 1px 3px #0003;transition:transform .18s}.branch-inline-status input:checked+.branch-inline-switch{background:#198754}.branch-inline-status input:checked+.branch-inline-switch:after{transform:translateX(15px)}.branch-inline-status.is-saving{opacity:.55;pointer-events:none}.branch-inline-status.is-error .branch-inline-switch{background:#b42318}.branch-icon{display:grid;place-items:center;flex:0 0 38px;width:38px;height:38px;border:1px solid #b7d3e1;border-radius:5px;background:#dceef7;font-size:18px}.branch-details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 15px;padding:14px 15px}.branch-details[hidden]{display:none!important}.branch-detail{min-width:0;display:flex;flex-direction:column;gap:4px}.branch-detail span{font-size:10px;font-weight:700;color:#66808e;text-transform:uppercase;letter-spacing:.35px}.branch-detail strong{font-size:12px;font-weight:600;color:#1b303c;overflow-wrap:anywhere}.branch-address{grid-column:1/-1}.branch-status-toggle{display:inline-flex;align-items:center;gap:7px;cursor:pointer;font-weight:700;color:#24536b;font-size:12px;margin-right:auto}.branch-status-toggle input{position:absolute;opacity:0;width:1px;height:1px}.branch-status-switch{position:relative;width:38px;height:21px;border-radius:20px;background:#aab8c1;transition:background .18s;flex:0 0 38px}.branch-status-switch:after{content:"";position:absolute;top:3px;left:3px;width:15px;height:15px;border-radius:50%;background:#fff;box-shadow:0 1px 3px #0003;transition:transform .18s}.branch-status-toggle input:checked+.branch-status-switch{background:#198754}.branch-status-toggle input:checked+.branch-status-switch:after{transform:translateX(17px)}.branch-status-toggle.is-saving{opacity:.55;pointer-events:none}.branch-status-toggle.is-error .branch-status-switch{background:#b42318}
.branch-card-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:11px 15px;background:#edf6fb;border-top:1px solid #d2e4ee;justify-content:space-between}.branch-card-actions form{margin:0}.branch-card-actions .row-action{min-height:32px;padding:7px 12px}@media(max-width:520px){.branch-grid{grid-template-columns:1fr;gap:10px}.branch-card{padding:13px}.branch-details{gap:11px 10px}}.row-actions{display:flex;align-items:center;gap:8px}.row-actions form{margin:0}.row-action{display:inline-flex;align-items:center;gap:5px;padding:6px 8px;border:1px solid #a8c7d9;border-radius:4px;background:#eaf5fb;color:#111;font:700 11px Tahoma,Arial,sans-serif;text-decoration:none;cursor:pointer}.row-action i{color:#111!important}
.delete-action{background:#fff1ef;border-color:#e6b8b2;color:#8a2d25}.empty{text-align:center;padding:36px 14px;color:#435c69;font-size:14px}
.alert{padding:11px 13px;background:#eaf5fb;color:#111;border:1px solid #9fc5da;border-radius:4px;font-size:13px;margin-bottom:12px}.alert.err{background:#fff1ef;border-color:#e6b8b2;color:#8a2d25}
.form-screen{position:fixed;inset:0;z-index:9999;display:flex;flex-direction:column;align-items:stretch;justify-content:flex-start;gap:0;width:100vw;height:100vh;height:100dvh;min-height:100vh;min-height:100dvh;overflow:auto;padding:0;background:#dceef7}
.form-screen>div:first-child{width:100%;min-height:70px;flex:0 0 auto;margin:0;padding:13px 22px;display:flex;align-items:center;justify-content:space-between;gap:12px;background:#cfe7f4;border-bottom:1px solid #8fb9d1}
.form-screen>div:first-child h2{margin:0 0 3px;color:#102b3b;font:700 22px Tahoma,"Segoe UI",Arial,sans-serif}.form-screen>div:first-child .muted{color:#29495b;font-size:13px}
.form-screen>section.panel{width:100%;max-width:none;min-height:calc(100dvh - 70px);flex:1 0 auto;margin:0;padding:24px clamp(14px,3vw,42px);overflow:visible;background:#eaf5fb;border:0;border-radius:0;box-shadow:none}
.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 24px;width:100%;max-width:1450px;margin:0 auto}
.field{margin:0 0 10px}.field label{display:block;margin:0 0 7px;color:#17384a;font:700 14px Tahoma,"Segoe UI",Arial,sans-serif}
.field input,.field select,.field textarea{width:100%;min-height:42px;padding:9px 11px;background:#fff;color:#111;border:1px solid #8fb6ca;border-radius:4px;font:14px Tahoma,"Segoe UI",Arial,sans-serif}.field textarea{min-height:100px}
.span2{grid-column:span 2}.actions{display:flex;align-items:center;gap:10px;padding:8px 0}.actions .btn{min-height:40px;padding:9px 18px}
a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible{outline:2px solid #438eb8;outline-offset:2px}
body .bi{color:#111!important}
@media(max-width:750px){body{display:block}.wrap{min-height:calc(100vh - 58px);padding:10px}.head{align-items:flex-start;padding:10px}.head>div:last-child{width:100%;display:flex;flex-direction:column;align-items:stretch}.head h1{font-size:21px}.panel{padding:9px}.picker{width:100%;align-items:stretch;flex-direction:column}.select{width:100%;min-width:0}.top{padding:0 13px}.nav{padding:0 7px}.nav>a,.nav>.menu-group>.menu-parent{min-height:40px;padding:0 11px}.form-screen>div:first-child{min-height:62px;padding:10px 12px}.form-screen>div:first-child h2{font-size:19px}.form-screen>section.panel{min-height:calc(100dvh - 62px);padding:14px}.form-grid{grid-template-columns:1fr;gap:2px}.span2{grid-column:auto}.field label{font-size:13px}.field input,.field select,.field textarea{font-size:14px;min-height:42px}.actions{flex-wrap:wrap}.actions .btn{flex:1 1 130px;text-align:center}.row-actions{flex-wrap:wrap}}
@media print{html,body{background:#fff}.top,.bk-main-nav,.nav,.form-screen{display:none!important}.wrap{padding:0}.panel{box-shadow:none;border:0}}
</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=3">
</head><body><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></span></header><?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap"><div class="head"><div><h1>Branch Master</h1><div class="muted"></div></div><div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><form method="get" class="picker"><label for="branchBusiness">Business</label><select id="branchBusiness" class="select" name="business_id" onchange="this.form.submit()"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></form><span class="muted"><?=count($branches)?> branches</span><a class="btn primary" href="/branches.php?add=1<?=($businessId?'&business_id='.$businessId:'')?>"><i class="bi bi-plus-lg"></i> Add Branch</a></div></div>
<?php if($notice):?><div class="alert"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="alert err"><?=bk_e($error)?></div><?php endif;?>
<section class="panel"><?php if(!$branches):?><div class="empty">No branches found. Add a branch and choose its business.</div><?php else:?><div class="branch-grid"><?php foreach($branches as $br):?><article class="branch-card <?=(((int)($br['is_active']??1)===1 && (int)($br['business_is_active']??1)===1)?'':'is-inactive')?>"><?php if(!empty($br['logo_path'])):?><div class="branch-card-logo"><img src="<?=bk_e($br['logo_path'])?>" alt="<?=bk_e($br['branch_name'])?> logo"></div><?php endif;?><div class="branch-card-head"><div class="branch-title-wrap"><div class="branch-business"><?=bk_e($br['business_name'])?></div><div class="branch-title-line"><h2><?=bk_e($br['branch_name'])?></h2><label class="branch-inline-status" title="Toggle branch status"><input class="branch-status-input" type="checkbox" data-id="<?=(int)$br['id']?>" <?=((int)($br['is_active']??1)===1?'checked':'')?>><span class="branch-inline-switch"></span><span class="branch-inline-label"><?=((int)($br['is_active']??1)===1?'Active':'Inactive')?></span></label></div></div><span class="branch-icon"><i class="bi bi-shop"></i></span></div><div class="branch-card-actions"><button class="row-action branch-view-toggle" type="button" aria-expanded="false"><i class="bi bi-eye"></i><span>View</span></button><a class="row-action edit-action" href="/branches.php?business_id=<?=(int)$br['business_id']?>&edit=<?=(int)$br['id']?>"><i class="bi bi-pencil"></i><span>Edit</span></a><form method="post" onsubmit="return confirm('Are you sure you want to delete this branch? Linked records will block deletion until they are moved or removed.');"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$br['id']?>"><input type="hidden" name="business_id" value="<?=(int)$br['business_id']?>"><button class="row-action delete-action" type="submit"><i class="bi bi-trash3"></i><span>Delete</span></button></form></div><div class="branch-details" hidden><div class="branch-detail"><span>GSTIN</span><strong><?=bk_e($br['gstin']?:'—')?></strong></div><div class="branch-detail"><span>Phone</span><strong><?=bk_e($br['phone']?:'—')?></strong></div><div class="branch-detail"><span>Email</span><strong><?=bk_e($br['email']?:'—')?></strong></div><div class="branch-detail"><span>Contact Person</span><strong><?=bk_e($br['contact_person']?:'—')?></strong></div><div class="branch-detail"><span>Alternate Phone</span><strong><?=bk_e($br['alternate_phone']?:'—')?></strong></div><div class="branch-detail"><span>Website</span><strong><?=bk_e($br['website']?:'—')?></strong></div><div class="branch-detail"><span>State</span><strong><?=bk_e($br['state']?:'—')?></strong></div><div class="branch-detail"><span>District</span><strong><?=bk_e($br['district']?:'—')?></strong></div><div class="branch-detail"><span>City</span><strong><?=bk_e($br['city']?:'—')?></strong></div><div class="branch-detail"><span>PIN Code</span><strong><?=bk_e($br['pincode']?:'—')?></strong></div><div class="branch-detail"><span>Landmark</span><strong><?=bk_e($br['landmark']?:'—')?></strong></div><div class="branch-detail"><span>Country</span><strong><?=bk_e($br['country']?:'India')?></strong></div><div class="branch-detail branch-address"><span>Full Address</span><strong><?=bk_e($br['address']?:'—')?></strong></div><div class="branch-detail branch-address"><span>Address Line 2</span><strong><?=bk_e($br['address_line2']?:'—')?></strong></div></div></article><?php endforeach;?></div><?php endif;?></section></main>
<?php if($show):?><div class="form-screen"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px"><div><h2 style="margin:0 0 5px"><?= $editing?'Edit Branch':'Add Branch'?></h2><div class="muted">Choose which business owns this branch.</div></div><a class="btn secondary" href="/branches.php<?=($businessId?'?business_id='.$businessId:'')?>">Close</a></div><section class="panel"><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>"><div class="form-grid">
<div class="field span2"><label>Business *</label><select name="business_id" required><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===(int)($editing['business_id']??($_POST['business_id']??$businessId))?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div>
<div class="field"><label>Branch Name *</label><input name="branch_name" required maxlength="180" value="<?=bk_e($editing['branch_name']??$_POST['branch_name']??'')?>"></div>
<div class="field span2"><label>Branch Logo (JPG, PNG, WEBP · Max 2 MB)</label><input type="file" name="branch_logo" accept="image/jpeg,image/png,image/webp"><?php if(!empty($editing['logo_path'])):?><small>Current logo: <a href="<?=bk_e($editing['logo_path'])?>" target="_blank" rel="noopener">View logo</a></small><?php endif;?></div>
<div class="field"><label>Contact Person Name</label><input name="contact_person" maxlength="120" value="<?=bk_e($editing['contact_person']??$_POST['contact_person']??'')?>"></div>
<div class="field"><label>Phone</label><input name="phone" maxlength="25" value="<?=bk_e($editing['phone']??$_POST['phone']??'')?>"></div>
<div class="field"><label>Alternate Phone</label><input name="alternate_phone" maxlength="25" value="<?=bk_e($editing['alternate_phone']??$_POST['alternate_phone']??'')?>"></div>
<div class="field"><label>Email</label><input type="email" name="email" maxlength="190" value="<?=bk_e($editing['email']??$_POST['email']??'')?>"></div>
<div class="field"><label>Website</label><input type="url" name="website" placeholder="https://example.com" maxlength="190" value="<?=bk_e($editing['website']??$_POST['website']??'')?>"></div>
<div class="field"><label>GSTIN</label><input name="gstin" maxlength="15" value="<?=bk_e($editing['gstin']??$_POST['gstin']??'')?>"></div>
<div class="field span2"><label>Branch Address</label><textarea name="address" maxlength="255"><?=bk_e($editing['address']??$_POST['address']??'')?></textarea></div>
<div class="field span2"><label>Address Line 2</label><input name="address_line2" maxlength="255" value="<?=bk_e($editing['address_line2']??$_POST['address_line2']??'')?>"></div>
<div class="field"><label>City</label><?php $currentCity=$editing['city']??$_POST['city']??''; ?><select id="branch-city-select" aria-label="Select city"><option value="">Select City</option></select><input id="branch-city-manual" name="city" maxlength="100" placeholder="Enter city" value="<?=bk_e($currentCity)?>" style="display:none"></div>
<div class="field"><label>District</label><?php $currentDistrict=$editing['district']??$_POST['district']??''; ?><select id="branch-district-select" aria-label="Select district"><option value="">Select District</option></select><input id="branch-district-manual" name="district" maxlength="100" placeholder="Enter district" value="<?=bk_e($currentDistrict)?>" style="display:none"></div>
<div class="field"><label>State / Province</label><?php $currentState=$editing['state']??$_POST['state']??''; ?><select id="branch-state-select" aria-label="Select state or province" required><option value="">Select State / Province</option></select><input id="branch-state-manual" name="state" maxlength="100" required placeholder="Enter state / province" value="<?=bk_e($currentState)?>" style="display:none"></div>
<div class="field"><label>PIN Code</label><input name="pincode" inputmode="numeric" maxlength="12" value="<?=bk_e($editing['pincode']??$_POST['pincode']??'')?>"></div>
<div class="field"><label>Landmark</label><input name="landmark" maxlength="180" value="<?=bk_e($editing['landmark']??$_POST['landmark']??'')?>"></div>
<div class="field"><label>Country</label><?php $countryOptions=['India','Afghanistan','Albania','Algeria','Argentina','Australia','Austria','Bahrain','Bangladesh','Belgium','Bhutan','Brazil','Canada','China','Denmark','Egypt','Finland','France','Germany','Ghana','Indonesia','Iran','Iraq','Ireland','Israel','Italy','Japan','Kenya','Kuwait','Malaysia','Maldives','Mauritius','Mexico','Nepal','Netherlands','New Zealand','Nigeria','Norway','Oman','Pakistan','Philippines','Poland','Portugal','Qatar','Russia','Saudi Arabia','Singapore','South Africa','South Korea','Spain','Sri Lanka','Sweden','Switzerland','Thailand','Turkey','UAE','United Kingdom','United States','Vietnam']; $selectedCountry=$editing['country']??$_POST['country']??'India'; ?><select name="country"><?php foreach($countryOptions as $countryOption):?><option value="<?=bk_e($countryOption)?>" <?=$selectedCountry===$countryOption?'selected':''?>><?=bk_e($countryOption)?></option><?php endforeach;?></select></div>
<div class="actions"><button class="btn primary" type="submit"><?= $editing?'Update Branch':'Save Branch'?></button><a class="btn secondary" href="/branches.php<?=($businessId?'?business_id='.$businessId:'')?>">Cancel</a></div></div></form></section></div><?php endif;?>
<script>
(function(){
 const country=document.querySelector('select[name="country"]');
 const stateSelect=document.getElementById('branch-state-select');
 const stateManual=document.getElementById('branch-state-manual');
 if(!country||!stateSelect||!stateManual)return;
 const regions={
 'India':['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry'],
 'United States':['Alabama','Alaska','Arizona','Arkansas','California','Colorado','Connecticut','Delaware','Florida','Georgia','Hawaii','Idaho','Illinois','Indiana','Iowa','Kansas','Kentucky','Louisiana','Maine','Maryland','Massachusetts','Michigan','Minnesota','Mississippi','Missouri','Montana','Nebraska','Nevada','New Hampshire','New Jersey','New Mexico','New York','North Carolina','North Dakota','Ohio','Oklahoma','Oregon','Pennsylvania','Rhode Island','South Carolina','South Dakota','Tennessee','Texas','Utah','Vermont','Virginia','Washington','West Virginia','Wisconsin','Wyoming','District of Columbia'],
 'United Kingdom':['England','Scotland','Wales','Northern Ireland'],
 'Canada':['Alberta','British Columbia','Manitoba','New Brunswick','Newfoundland and Labrador','Northwest Territories','Nova Scotia','Nunavut','Ontario','Prince Edward Island','Quebec','Saskatchewan','Yukon'],
 'Australia':['Australian Capital Territory','New South Wales','Northern Territory','Queensland','South Australia','Tasmania','Victoria','Western Australia'],
 'Pakistan':['Balochistan','Khyber Pakhtunkhwa','Punjab','Sindh','Islamabad Capital Territory','Azad Jammu and Kashmir','Gilgit-Baltistan'],
 'Nepal':['Koshi','Madhesh','Bagmati','Gandaki','Lumbini','Karnali','Sudurpashchim'],
 'Bangladesh':['Barishal','Chattogram','Dhaka','Khulna','Mymensingh','Rajshahi','Rangpur','Sylhet'],
 'Malaysia':['Johor','Kedah','Kelantan','Kuala Lumpur','Labuan','Melaka','Negeri Sembilan','Pahang','Penang','Perak','Perlis','Putrajaya','Sabah','Sarawak','Selangor','Terengganu'],
 'United Arab Emirates':['Abu Dhabi','Ajman','Dubai','Fujairah','Ras Al Khaimah','Sharjah','Umm Al Quwain'],
 'Saudi Arabia':['Riyadh','Makkah','Madinah','Eastern Province','Asir','Tabuk','Hail','Northern Borders','Jazan','Najran','Al Bahah','Al Jouf','Qassim'],
 'South Africa':['Eastern Cape','Free State','Gauteng','KwaZulu-Natal','Limpopo','Mpumalanga','Northern Cape','North West','Western Cape'],
 'Germany':['Baden-Württemberg','Bavaria','Berlin','Brandenburg','Bremen','Hamburg','Hesse','Lower Saxony','Mecklenburg-Vorpommern','North Rhine-Westphalia','Rhineland-Palatinate','Saarland','Saxony','Saxony-Anhalt','Schleswig-Holstein','Thuringia']
 };
 function update(){
  const list=regions[country.value];
  const saved=stateManual.value.trim();
  stateSelect.innerHTML='';
  if(list){
   stateSelect.add(new Option('Select State / Province',''));
   list.forEach(v=>stateSelect.add(new Option(v,v)));
   if(saved&&!list.includes(saved))stateSelect.add(new Option(saved,saved));
   stateSelect.value=saved||'';
   stateSelect.style.display='';
   stateSelect.name='state';
   stateSelect.required=true;
   stateManual.style.display='none';
   stateManual.required=false;
   stateManual.removeAttribute('name');
  }else{
   stateSelect.style.display='none';
   stateSelect.required=false;
   stateSelect.removeAttribute('name');
   stateManual.style.display='';
   stateManual.required=true;
   stateManual.name='state';
  }
 }
 country.addEventListener('change',function(){stateManual.value='';update();});
 update();
 const citySelect=document.getElementById('branch-city-select');
 const cityManual=document.getElementById('branch-city-manual');
 const cities={
 'Moradabad':['Moradabad','Kanth','Thakurdwara','Bilari','Chandausi Road','Kundarki','Umri Kalan','Pakbara','Agwanpur',' भोजपुर'],
 'Agra':['Agra','Fatehabad','Kiraoli','Etmadpur','Bah','Pinahat','Shamsabad'],
 'Aligarh':['Aligarh','Atrauli','Khair','Iglas','Gabhana'],
 'Amroha':['Amroha','Dhanaura','Hasanpur','Bachhraun','Gajraula','Joya'],
 'Bareilly':['Bareilly','Aonla','Baheri','Faridpur','Nawabganj','Meerganj'],
 'Bijnor':['Bijnor','Najibabad','Nagina','Dhampur','Chandpur','Noorpur'],
 'Rampur':['Rampur','Bilaspur','Milak','Shahabad','Suar','Tanda'],
 'Sambhal':['Sambhal','Chandausi','Gunnaur','Babrala'],
 'Meerut':['Meerut','Mawana','Sardhana','Daurala'],
 'Ghaziabad':['Ghaziabad','Modinagar','Muradnagar','Loni'],
 'Gautam Buddha Nagar':['Noida','Greater Noida','Dadri','Jewar'],
 'Lucknow':['Lucknow','Mohanlalganj','Malihabad','Bakshi Ka Talab'],
 'Varanasi':['Varanasi','Ramnagar','Pindra'],
 'Prayagraj':['Prayagraj','Phulpur','Handia','Koraon','Soraon'],
 'Kanpur Nagar':['Kanpur','Bilhaur','Ghatampur'],
 'Gorakhpur':['Gorakhpur','Sahjanwa','Chauri Chaura','Campierganj'],
 'Saharanpur':['Saharanpur','Deoband','Gangoh','Nakur','Behat'],
 'Muzaffarnagar':['Muzaffarnagar',' खतौली','Budhana','Jansath','Shamli Road'],
 'Mathura':['Mathura','Vrindavan','Chhata','Govardhan','Kosi Kalan'],
 'Firozabad':['Firozabad','Shikohabad','Tundla','Jasrana'],
 'Jhansi':['Jhansi','Mauranipur','Garautha','Moth'],
 'Jaunpur':['Jaunpur','Shahganj','Machhlishahr','Mariahu','Kerakat'],
 'Azamgarh':['Azamgarh','Lalganj','Nizamabad','Phoolpur'],
 'Ghazipur':['Ghazipur','Zamania','Saidpur','Mohammadabad'],
 'Ballia':['Ballia','Rasra','Bansdih','Belthara Road'],
 'Deoria':['Deoria','Rudrapur','Salempur',' बरहज'],
 'Ayodhya':['Ayodhya','Rudauli','Bikapur','Sohawal']
 };
 function updateCity(){
  if(!citySelect||!cityManual)return;
  const chosenDistrict=districtSelect&&districtSelect.style.display!=='none'?districtSelect.value:districtManual.value.trim();
  const list=country.value==='India'?cities[chosenDistrict]:null;
  const saved=cityManual.value.trim();
  citySelect.innerHTML='';
  if(list){
   citySelect.add(new Option('Select City',''));
   list.forEach(v=>citySelect.add(new Option(v,v)));
   if(saved&&!list.includes(saved))citySelect.add(new Option(saved,saved));
   citySelect.value=saved||'';
   citySelect.style.display='';citySelect.name='city';
   cityManual.style.display='none';cityManual.removeAttribute('name');
  }else{
   citySelect.style.display='none';citySelect.removeAttribute('name');
   cityManual.style.display='';cityManual.name='city';
  }
 }
 const districtSelect=document.getElementById('branch-district-select');
 const districtManual=document.getElementById('branch-district-manual');
 const districts={
 'Uttar Pradesh':['Agra','Aligarh','Ambedkar Nagar','Amethi','Amroha','Auraiya','Ayodhya','Azamgarh','Baghpat','Bahraich','Ballia','Balrampur','Banda','Barabanki','Bareilly','Basti','Bhadohi','Bijnor','Budaun','Bulandshahr','Chandauli','Chitrakoot','Deoria','Etah','Etawah','Farrukhabad','Fatehpur','Firozabad','Gautam Buddha Nagar','Ghaziabad','Ghazipur','Gonda','Gorakhpur','Hamirpur','Hapur','Hardoi','Hathras','Jalaun','Jaunpur','Jhansi','Kannauj','Kanpur Dehat','Kanpur Nagar','Kasganj','Kaushambi','Kheri','Kushinagar','Lalitpur','Lucknow','Maharajganj','Mahoba','Mainpuri','Mathura','Mau','Meerut','Mirzapur','Moradabad','Muzaffarnagar','Pilibhit','Pratapgarh','Prayagraj','Raebareli','Rampur','Saharanpur','Sambhal','Sant Kabir Nagar','Shahjahanpur','Shamli','Shrawasti','Siddharthnagar','Sitapur','Sonbhadra','Sultanpur','Unnao','Varanasi'],
 'Delhi':['Central Delhi','East Delhi','New Delhi','North Delhi','North East Delhi','North West Delhi','Shahdara','South Delhi','South East Delhi','South West Delhi','West Delhi'],
 'Haryana':['Ambala','Bhiwani','Charkhi Dadri','Faridabad','Fatehabad','Gurugram','Hisar','Jhajjar','Jind','Kaithal','Karnal','Kurukshetra','Mahendragarh','Nuh','Palwal','Panchkula','Panipat','Rewari','Rohtak','Sirsa','Sonipat','Yamunanagar'],
 'Uttarakhand':['Almora','Bageshwar','Chamoli','Champawat','Dehradun','Haridwar','Nainital','Pauri Garhwal','Pithoragarh','Rudraprayag','Tehri Garhwal','Udham Singh Nagar','Uttarkashi'],
 'Bihar':['Araria','Arwal','Aurangabad','Banka','Begusarai','Bhagalpur','Bhojpur','Buxar','Darbhanga','East Champaran','Gaya','Gopalganj','Jamui','Jehanabad','Kaimur','Katihar','Khagaria','Kishanganj','Lakhisarai','Madhepura','Madhubani','Munger','Muzaffarpur','Nalanda','Nawada','Patna','Purnia','Rohtas','Saharsa','Samastipur','Saran','Sheikhpura','Sheohar','Sitamarhi','Siwan','Supaul','Vaishali','West Champaran'],
 'Rajasthan':['Ajmer','Alwar','Anupgarh','Balotra','Banswara','Baran','Barmer','Beawar','Bharatpur','Bhilwara','Bikaner','Bundi','Chittorgarh','Churu','Dausa','Deeg','Dholpur','Didwana-Kuchaman','Dungarpur','Ganganagar','Hanumangarh','Jaipur','Jaipur Rural','Jaisalmer','Jalore','Jhalawar','Jhunjhunu','Jodhpur','Jodhpur Rural','Karauli','Kekri','Khairthal-Tijara','Kota','Kotputli-Behror','Nagaur','Neem Ka Thana','Pali','Phalodi','Pratapgarh','Rajsamand','Salumbar','Sanchore','Sawai Madhopur','Shahpura','Sikar','Sirohi','Tonk','Udaipur'],
 'Madhya Pradesh':['Agar Malwa','Alirajpur','Anuppur','Ashoknagar','Balaghat','Barwani','Betul','Bhind','Bhopal','Burhanpur','Chhatarpur','Chhindwara','Damoh','Datia','Dewas','Dhar','Dindori','Guna','Gwalior','Harda','Indore','Jabalpur','Jhabua','Katni','Khandwa','Khargone','Maihar','Mandla','Mandsaur','Mauganj','Morena','Narmadapuram','Narsinghpur','Neemuch','Niwari','Pandhurna','Panna','Raisen','Rajgarh','Ratlam','Rewa','Sagar','Satna','Sehore','Seoni','Shahdol','Shajapur','Sheopur','Shivpuri','Sidhi','Singrauli','Tikamgarh','Ujjain','Umaria','Vidisha'],
 'Maharashtra':['Ahmednagar','Akola','Amravati','Aurangabad','Beed','Bhandara','Buldhana','Chandrapur','Dhule','Gadchiroli','Gondia','Hingoli','Jalgaon','Jalna','Kolhapur','Latur','Mumbai City','Mumbai Suburban','Nagpur','Nanded','Nandurbar','Nashik','Osmanabad','Palghar','Parbhani','Pune','Raigad','Ratnagiri','Sangli','Satara','Sindhudurg','Solapur','Thane','Wardha','Washim','Yavatmal'],
 'Gujarat':['Ahmedabad','Amreli','Anand','Aravalli','Banaskantha','Bharuch','Bhavnagar','Botad','Chhota Udaipur','Dahod','Dang','Devbhoomi Dwarka','Gandhinagar','Gir Somnath','Jamnagar','Junagadh','Kachchh','Kheda','Mahisagar','Mehsana','Morbi','Narmada','Navsari','Panchmahal','Patan','Porbandar','Rajkot','Sabarkantha','Surat','Surendranagar','Tapi','Vadodara','Valsad'],
 'Punjab':['Amritsar','Barnala','Bathinda','Faridkot','Fatehgarh Sahib','Fazilka','Ferozepur','Gurdaspur','Hoshiarpur','Jalandhar','Kapurthala','Ludhiana','Malerkotla','Mansa','Moga','Pathankot','Patiala','Rupnagar','Sangrur','SAS Nagar','Sri Muktsar Sahib','Tarn Taran'],
 'Himachal Pradesh':['Bilaspur','Chamba','Hamirpur','Kangra','Kinnaur','Kullu','Lahaul and Spiti','Mandi','Shimla','Sirmaur','Solan','Una'],
 'Jharkhand':['Bokaro','Chatra','Deoghar','Dhanbad','Dumka','East Singhbhum','Garhwa','Giridih','Godda','Gumla','Hazaribagh','Jamtara','Khunti','Koderma','Latehar','Lohardaga','Pakur','Palamu','Ramgarh','Ranchi','Sahebganj','Seraikela-Kharsawan','Simdega','West Singhbhum'],
 'Chhattisgarh':['Balod','Baloda Bazar','Balrampur','Bastar','Bemetara','Bijapur','Bilaspur','Dantewada','Dhamtari','Durg','Gariaband','Gaurela-Pendra-Marwahi','Janjgir-Champa','Jashpur','Kabirdham','Kanker','Kondagaon','Korba','Korea','Mahasamund','Manendragarh-Chirmiri-Bharatpur','Mohla-Manpur-Ambagarh Chowki','Mungeli','Narayanpur','Raigarh','Raipur','Rajnandgaon','Sakti','Sarangarh-Bilaigarh','Sukma','Surajpur','Surguja'],
 'Kerala':['Alappuzha','Ernakulam','Idukki','Kannur','Kasaragod','Kollam','Kottayam','Kozhikode','Malappuram','Palakkad','Pathanamthitta','Thiruvananthapuram','Thrissur','Wayanad'],
 'Tamil Nadu':['Ariyalur','Chengalpattu','Chennai','Coimbatore','Cuddalore','Dharmapuri','Dindigul','Erode','Kallakurichi','Kancheepuram','Kanniyakumari','Karur','Krishnagiri','Madurai','Mayiladuthurai','Nagapattinam','Namakkal','Nilgiris','Perambalur','Pudukkottai','Ramanathapuram','Ranipet','Salem','Sivaganga','Tenkasi','Thanjavur','Theni','Thoothukudi','Tiruchirappalli','Tirunelveli','Tirupathur','Tiruppur','Tiruvallur','Tiruvannamalai','Tiruvarur','Vellore','Viluppuram','Virudhunagar'],
 'Karnataka':['Bagalkot','Ballari','Belagavi','Bengaluru Rural','Bengaluru Urban','Bidar','Chamarajanagar','Chikkaballapur','Chikkamagaluru','Chitradurga','Dakshina Kannada','Davanagere','Dharwad','Gadag','Hassan','Haveri','Kalaburagi','Kodagu','Kolar','Koppal','Mandya','Mysuru','Raichur','Ramanagara','Shivamogga','Tumakuru','Udupi','Uttara Kannada','Vijayanagara','Vijayapura','Yadgir'],
 'West Bengal':['Alipurduar','Bankura','Birbhum','Cooch Behar','Dakshin Dinajpur','Darjeeling','Hooghly','Howrah','Jalpaiguri','Jhargram','Kalimpong','Kolkata','Malda','Murshidabad','Nadia','North 24 Parganas','Paschim Bardhaman','Paschim Medinipur','Purba Bardhaman','Purba Medinipur','Purulia','South 24 Parganas','Uttar Dinajpur']
 };
 function updateDistrict(){
  if(!districtSelect||!districtManual)return;
  const chosenState=stateSelect.style.display!=='none'?stateSelect.value:stateManual.value.trim();
  const list=country.value==='India'?districts[chosenState]:null;
  const saved=districtManual.value.trim();
  districtSelect.innerHTML='';
  if(list){
   districtSelect.add(new Option('Select District',''));
   list.forEach(v=>districtSelect.add(new Option(v,v)));
   if(saved&&!list.includes(saved))districtSelect.add(new Option(saved,saved));
   districtSelect.value=saved||'';
   districtSelect.style.display='';
   districtSelect.name='district';
   districtManual.style.display='none';
   districtManual.removeAttribute('name');
  }else{
   districtSelect.style.display='none';
   districtSelect.removeAttribute('name');
   districtManual.style.display='';
   districtManual.name='district';
  }
 }
 stateSelect.addEventListener('change',function(){districtManual.value='';updateDistrict();updateCity();});
 stateManual.addEventListener('change',function(){districtManual.value='';updateDistrict();updateCity();});
 districtSelect.addEventListener('change',function(){cityManual.value='';updateCity();});
 districtManual.addEventListener('change',function(){cityManual.value='';updateCity();});
 country.addEventListener('change',function(){cityManual.value='';updateCity();});
 updateCity();

 stateManual.addEventListener('change',function(){districtManual.value='';updateDistrict();});
 country.addEventListener('change',function(){districtManual.value='';updateDistrict();});
 const oldCountryHandler=country.onchange;
 country.addEventListener('change',function(){setTimeout(updateDistrict,0);});
 updateDistrict();
})();
</script>
<script>
document.querySelectorAll('.branch-status-input').forEach(function(control){
 control.addEventListener('change',async function(){
  const wrap=this.closest('.branch-inline-status'),label=wrap.querySelector('.branch-inline-label'),previous=!control.checked;
  wrap.classList.add('is-saving');
  const data=new FormData();data.append('csrf_token',<?=json_encode(bk_csrf_token())?>);data.append('action','toggle_status');data.append('id',control.dataset.id);data.append('is_active',control.checked?'1':'0');data.append('business_id',<?=json_encode($businessId)?>);
  try{
   const response=await fetch('/branches.php?business_id='+encodeURIComponent(<?=json_encode($businessId)?>),{method:'POST',body:data,headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'},credentials:'same-origin'});
   const result=await response.json();
   if(!response.ok||!result.success)throw new Error(result.message||'Update failed');
   label.textContent=result.is_active?'Active':'Inactive';wrap.classList.remove('is-error');
  }catch(error){
   control.checked=previous;label.textContent=previous?'Active':'Inactive';wrap.classList.add('is-error');alert('Status update nahi ho saka. Page refresh karke dobara try karein.');
  }finally{wrap.classList.remove('is-saving');}
 });
});
document.addEventListener('click',function(e){
 const btn=e.target.closest('.branch-view-toggle');
 if(!btn)return;
 const card=btn.closest('.branch-card');
 const details=card&&card.querySelector('.branch-details');
 if(!details)return;
 const opening=details.hidden;
 details.hidden=!opening;
 btn.setAttribute('aria-expanded',opening?'true':'false');
 btn.innerHTML=opening?'<i class="bi bi-eye-slash"></i><span>Hide</span>':'<i class="bi bi-eye"></i><span>View</span>';
});
</script>
<script src="/includes/analytics.js" defer></script>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
  <script src="/assets/js/mobile-cards.js?v=1" defer></script>
</body></html>