<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login(); $uid=(int)$user['id']; $db=bk_db();
require_once __DIR__ . '/includes/subscriptions.php';
// Extended branch profile columns (safe for existing databases).
$branchColumns=['country'=>"VARCHAR(100) NOT NULL DEFAULT 'India'",'dealer_type'=>"VARCHAR(60) NOT NULL DEFAULT ''",'contact_person'=>"VARCHAR(150) NOT NULL DEFAULT ''",'alternate_phone'=>"VARCHAR(25) NOT NULL DEFAULT ''",'website'=>"VARCHAR(190) NOT NULL DEFAULT ''",'city'=>"VARCHAR(100) NOT NULL DEFAULT ''",'district'=>"VARCHAR(100) NOT NULL DEFAULT ''",'pincode'=>"VARCHAR(12) NOT NULL DEFAULT ''",'landmark'=>"VARCHAR(190) NOT NULL DEFAULT ''",'address_line2'=>"VARCHAR(255) NOT NULL DEFAULT ''",'logo_path'=>"VARCHAR(255) NOT NULL DEFAULT ''"];
foreach($branchColumns as $column=>$definition){$safeColumn=$db->real_escape_string($column);$exists=$db->query("SHOW COLUMNS FROM bk_branches LIKE '{$safeColumn}'");if($exists && !$exists->num_rows){$db->query("ALTER TABLE bk_branches ADD COLUMN {$column} {$definition}");}}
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
 $address=trim((string)($_POST['address']??'')); $state=trim((string)($_POST['state']??''));
 $country=trim((string)($_POST['country']??'India')); $dealerType=trim((string)($_POST['dealer_type']??''));
 $contactPerson=trim((string)($_POST['contact_person']??'')); $alternatePhone=trim((string)($_POST['alternate_phone']??''));
 $website=trim((string)($_POST['website']??'')); $city=trim((string)($_POST['city']??'')); $district=trim((string)($_POST['district']??''));
 $pincode=trim((string)($_POST['pincode']??'')); $landmark=trim((string)($_POST['landmark']??'')); $addressLine2=trim((string)($_POST['address_line2']??''));
 $logoPath=(string)($editing['logo_path']??'');
 $branchLimitExceeded=false;
 if(!$id){bk_subscription_schema($db);$branchLimitExceeded=!bk_subscription_limit_status($db,$uid,'branches')['allowed'];}
 if(!isset($owned[$targetBusinessId])) $error='Please select a valid business.';
 elseif($name==='') $error='Branch name is required.';
 elseif($country==='') $error='Country is required.';
 elseif($state==='') $error='State is required.';
 elseif($dealerType==='') $error='Dealer type is required.';
 elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)) $error='Enter a valid email address.';
 elseif($website!==''&&!filter_var($website,FILTER_VALIDATE_URL)) $error='Enter a valid website URL including https://.';
 elseif($gstin!==''&&!preg_match('/^[0-9A-Z]{15}$/',$gstin)) $error='GSTIN must contain 15 letters/numbers.';
 elseif($branchLimitExceeded) $error='Your current plan has reached its branch limit. Upgrade your plan to add another branch.';
 else{
  if(isset($_FILES['branch_logo']) && (int)($_FILES['branch_logo']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
   $file=$_FILES['branch_logo'];
   if((int)$file['error']!==UPLOAD_ERR_OK || (int)$file['size']>3145728){$error='Branch logo upload failed. Maximum size is 3 MB.';}
   else{$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);$extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if(!isset($extensions[$mime]))$error='Logo must be JPG, PNG or WEBP.';
    else{$uploadDir=__DIR__.'/uploads/branches';if(!is_dir($uploadDir)&&!mkdir($uploadDir,0755,true)&&!is_dir($uploadDir))$error='Could not create branch logo folder.';
     else{$fileName='branch-'.$uid.'-'.bin2hex(random_bytes(12)).'.'.$extensions[$mime];if(move_uploaded_file($file['tmp_name'],$uploadDir.'/'.$fileName))$logoPath='uploads/branches/'.$fileName;else $error='Could not save branch logo.';}
    }
   }
  }
  if($error===''){
   if($id){
   $q=$db->prepare('UPDATE bk_branches SET business_id=?,branch_name=?,phone=?,email=?,gstin=?,address=?,state=?,country=?,dealer_type=?,contact_person=?,alternate_phone=?,website=?,city=?,district=?,pincode=?,landmark=?,address_line2=?,logo_path=?,updated_at=NOW() WHERE id=? AND user_id=?');
   $q->bind_param('isssssssssssssssssii',$targetBusinessId,$name,$phone,$email,$gstin,$address,$state,$country,$dealerType,$contactPerson,$alternatePhone,$website,$city,$district,$pincode,$landmark,$addressLine2,$logoPath,$id,$uid);
   $q->execute(); $q->close(); $notice='Branch updated and linked to '.$owned[$targetBusinessId].'.';
  }else{
   $q=$db->prepare('INSERT INTO bk_branches (user_id,business_id,branch_name,phone,email,gstin,address,state,country,dealer_type,contact_person,alternate_phone,website,city,district,pincode,landmark,address_line2,logo_path) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
   $q->bind_param('iisssssssssssssssss',$uid,$targetBusinessId,$name,$phone,$email,$gstin,$address,$state,$country,$dealerType,$contactPerson,$alternatePhone,$website,$city,$district,$pincode,$landmark,$addressLine2,$logoPath);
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
 $list=$db->prepare('SELECT br.*,b.business_name FROM bk_branches br JOIN bk_businesses b ON b.id=br.business_id AND b.user_id=br.user_id WHERE br.user_id=? AND br.business_id=? ORDER BY br.id');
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
.row-actions{display:flex;align-items:center;gap:8px}.row-actions form{margin:0}.row-action{display:inline-flex;align-items:center;gap:5px;padding:6px 8px;border:1px solid #a8c7d9;border-radius:4px;background:#eaf5fb;color:#111;font:700 11px Tahoma,Arial,sans-serif;text-decoration:none;cursor:pointer}.row-action i{color:#111!important}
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
<section class="panel"><?php if(!$branches):?><div class="empty">No branches found. Add a branch and choose its business.</div><?php else:?><div class="tablewrap"><table><thead><tr><th>Logo</th><th>Business</th><th>Branch Name</th><th>Dealer Type</th><th>GSTIN</th><th>Phone</th><th>Email</th><th>City / District</th><th>Country / State</th><th>Full Address</th><th>Actions</th></tr></thead><tbody><?php foreach($branches as $br):?><tr><td><?php if(!empty($br['logo_path'])):?><img src="/<?=bk_e($br['logo_path'])?>" alt="Branch logo" style="width:42px;height:42px;object-fit:contain;background:#fff;border:1px solid #c6dce8;border-radius:4px;padding:3px"><?php else:?>—<?php endif;?></td><td><strong><?=bk_e($br['business_name'])?></strong></td><td><strong><?=bk_e($br['branch_name'])?></strong></td><td><?=bk_e($br['dealer_type']?:'—')?></td><td><?=bk_e($br['gstin']?:'—')?></td><td><?=bk_e($br['phone']?:'—')?></td><td><?=bk_e($br['email']?:'—')?></td><td><?=bk_e(trim(($br['city']??'').' / '.($br['district']??''),' /')?:'—')?></td><td><?=bk_e(trim(($br['country']??'').' / '.($br['state']??''),' /')?:'—')?></td><td class="address"><?=bk_e(trim(($br['address']??'').' '.($br['address_line2']??'').' '.($br['landmark']??''))?:'—')?></td><td><div class="row-actions"><a class="row-action edit-action" href="/branches.php?business_id=<?=(int)$br['business_id']?>&edit=<?=(int)$br['id']?>"><i class="bi bi-pencil"></i><span>Edit</span></a><form method="post" onsubmit="return confirm('Are you sure you want to delete this branch? Linked records will block deletion until they are moved or removed.');"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$br['id']?>"><input type="hidden" name="business_id" value="<?=(int)$br['business_id']?>"><button class="row-action delete-action" type="submit"><i class="bi bi-trash3"></i><span>Delete</span></button></form></div></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section></main>
<?php if($show):?><div class="form-screen"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px"><div><h2 style="margin:0 0 5px"><?= $editing?'Edit Branch':'Add Branch'?></h2><div class="muted">Choose which business owns this branch.</div></div><a class="btn secondary" href="/branches.php<?=($businessId?'?business_id='.$businessId:'')?>">Close</a></div><section class="panel"><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>"><div class="form-grid">
<div class="field span2"><label>Business *</label><select name="business_id" required><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===(int)($editing['business_id']??($_POST['business_id']??$businessId))?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div>
<div class="field"><label>Branch Name *</label><input name="branch_name" required maxlength="180" value="<?=bk_e($editing['branch_name']??$_POST['branch_name']??'')?>"></div>
<div class="field"><label>Dealer Type *</label><select name="dealer_type" required><option value="">Select dealer type</option><?php foreach(['Retailer','Wholesaler','Distributor','Manufacturer','Franchise','Service Provider','Branch / Office','Other'] as $dt):?><option value="<?=bk_e($dt)?>" <?=((string)($editing['dealer_type']??$_POST['dealer_type']??'')===$dt?'selected':'')?>><?=bk_e($dt)?></option><?php endforeach;?></select></div>
<div class="field"><label>Contact Person</label><input name="contact_person" maxlength="150" value="<?=bk_e($editing['contact_person']??$_POST['contact_person']??'')?>"></div>
<div class="field"><label>Phone</label><input name="phone" maxlength="25" value="<?=bk_e($editing['phone']??$_POST['phone']??'')?>"></div>
<div class="field"><label>Alternate Phone</label><input name="alternate_phone" maxlength="25" value="<?=bk_e($editing['alternate_phone']??$_POST['alternate_phone']??'')?>"></div>
<div class="field"><label>Email</label><input type="email" name="email" maxlength="190" value="<?=bk_e($editing['email']??$_POST['email']??'')?>"></div>
<div class="field"><label>Website</label><input type="url" name="website" maxlength="190" placeholder="https://" value="<?=bk_e($editing['website']??$_POST['website']??'')?>"></div>
<div class="field"><label>GSTIN</label><input name="gstin" maxlength="15" value="<?=bk_e($editing['gstin']??$_POST['gstin']??'')?>"></div>
<div class="field"><label>Country *</label><select name="country" id="branchCountry" required><?php foreach(['India','United Arab Emirates','United States','United Kingdom','Nepal','Bangladesh','Other'] as $co):?><option value="<?=bk_e($co)?>" <?=((string)($editing['country']??$_POST['country']??'India')===$co?'selected':'')?>><?=bk_e($co)?></option><?php endforeach;?></select></div>
<div class="field"><label>State / Province *</label><select name="state" id="branchState" required data-selected="<?=bk_e($editing['state']??$_POST['state']??'')?>"><option value="">Select state</option></select><input type="text" id="branchStateOther" name="state_other" maxlength="100" placeholder="Enter state / province" value="<?=bk_e($editing['state']??$_POST['state']??'')?>" style="display:none" disabled></div>
<div class="field"><label>City</label><input name="city" maxlength="100" value="<?=bk_e($editing['city']??$_POST['city']??'')?>"></div>
<div class="field"><label>District</label><input name="district" maxlength="100" value="<?=bk_e($editing['district']??$_POST['district']??'')?>"></div>
<div class="field"><label>PIN / ZIP Code</label><input name="pincode" maxlength="12" value="<?=bk_e($editing['pincode']??$_POST['pincode']??'')?>"></div>
<div class="field"><label>Landmark</label><input name="landmark" maxlength="190" value="<?=bk_e($editing['landmark']??$_POST['landmark']??'')?>"></div>
<div class="field span2"><label>Address Line 1</label><textarea name="address" maxlength="255"><?=bk_e($editing['address']??$_POST['address']??'')?></textarea></div>
<div class="field span2"><label>Address Line 2</label><input name="address_line2" maxlength="255" value="<?=bk_e($editing['address_line2']??$_POST['address_line2']??'')?>"></div>
<div class="field span2"><label>Branch Logo (JPG, PNG, WEBP · Max 3 MB)</label><input type="file" name="branch_logo" accept="image/jpeg,image/png,image/webp"><?php if(!empty($editing['logo_path'])):?><div style="display:flex;align-items:center;gap:12px;margin-top:9px"><img src="/<?=bk_e($editing['logo_path'])?>" alt="Branch logo" style="width:76px;height:76px;object-fit:contain;border:1px solid #b7cfdd;background:#fff;padding:5px;border-radius:5px"><span class="muted">Current logo · Upload a new image to replace it.</span></div><?php endif;?></div>
<div class="actions"><button class="btn primary" type="submit"><?= $editing?'Update Branch':'Save Branch'?></button><a class="btn secondary" href="/branches.php<?=($businessId?'?business_id='.$businessId:'')?>">Cancel</a></div></div></form></section></div><?php endif;?>
<script>(function(){
const country=document.getElementById('branchCountry'),state=document.getElementById('branchState');if(!country||!state)return;
const india=['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry'];
const other=document.getElementById('branchStateOther');
function fill(){const selected=state.dataset.selected||state.value;state.innerHTML='<option value="">Select state</option>';if(country.value==='India'){state.disabled=false;state.name='state';state.required=true;other.disabled=true;other.name='state_other';other.required=false;other.style.display='none';india.forEach(v=>{const o=document.createElement('option');o.value=v;o.textContent=v;state.appendChild(o);});if(selected)state.value=selected;}else{state.disabled=true;state.name='state_india';state.required=false;other.disabled=false;other.name='state';other.required=true;other.style.display='block';}}
fill();country.addEventListener('change',()=>{state.dataset.selected='';if(country.value!=='India')other.value='';fill();});
})();</script><script src="/includes/analytics.js" defer></script>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
  <script src="/assets/js/mobile-cards.js?v=1" defer></script>
</body></html>