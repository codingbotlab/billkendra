<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login(); $uid=(int)$user['id']; $db=bk_db();
require_once __DIR__ . '/includes/subscriptions.php'; bk_subscription_schema($db);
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
 if(!isset($owned[$targetBusinessId])) $error='Please select a valid business.';
 elseif($name==='') $error='Branch name is required.';
 elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)) $error='Enter a valid email address.';
 elseif($gstin!==''&&!preg_match('/^[0-9A-Z]{15}$/',$gstin)) $error='GSTIN must contain 15 letters/numbers.';
 elseif(!$id && !bk_subscription_limit_status($db,$uid,'branches')['allowed']) $error='Your current plan has reached its branch limit. Upgrade your plan to add another branch.';
 else{
  if($id){
   $q=$db->prepare('UPDATE bk_branches SET business_id=?,branch_name=?,phone=?,email=?,gstin=?,address=?,state=?,updated_at=NOW() WHERE id=? AND user_id=?');
   $q->bind_param('issssssii',$targetBusinessId,$name,$phone,$email,$gstin,$address,$state,$id,$uid);
   $q->execute(); $q->close(); $notice='Branch updated and linked to '.$owned[$targetBusinessId].'.';
  }else{
   $q=$db->prepare('INSERT INTO bk_branches (user_id,business_id,branch_name,phone,email,gstin,address,state) VALUES (?,?,?,?,?,?,?,?)');
   $q->bind_param('iissssss',$uid,$targetBusinessId,$name,$phone,$email,$gstin,$address,$state);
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
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Inter,system-ui,Arial}.top{height:58px;background:#172b25;color:#fff;display:flex;align-items:center;padding:0 22px;gap:22px}.logo{font-size:19px;font-weight:800;color:#fff;text-decoration:none}.logo b{color:#b7e47d}.right{margin-left:auto}.right a{color:#fff;text-decoration:none}.nav{min-height:43px;height:auto;background:#fff;border-bottom:1px solid #e3e9e4;display:flex;align-items:stretch;align-content:flex-start;flex-wrap:wrap;padding:0 20px;gap:3px;overflow:visible}.nav a{display:flex;align-items:center;min-height:43px;flex:0 0 auto;padding:0 14px;color:#536158;text-decoration:none;font-weight:600;white-space:nowrap}.nav a.active{color:#176b4b;border-bottom:2px solid #176b4b}.wrap{width:100%;padding:24px}.head{display:flex;justify-content:space-between;align-items:center;gap:15px;margin-bottom:18px}.head h1{font-size:21px;margin:0 0 5px}.muted{font-size:11px;color:#7d8981}.btn{display:inline-block;border:0;border-radius:5px;padding:10px 14px;font-size:11px;font-weight:700;text-decoration:none;cursor:pointer}.primary{background:#176b4b;color:#fff}.secondary{background:#edf2ed;color:#526057}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:8px;padding:17px;width:100%}.picker{display:flex;align-items:center;gap:9px}.picker label{font-size:11px;font-weight:700;color:#526057;white-space:nowrap}.select{border:1px solid #dce4dd;background:white;border-radius:5px;padding:9px 12px;font-size:12px;min-width:240px}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:850px}th,td{text-align:left;padding:11px 9px;border-bottom:1px solid #edf1ed;font-size:11px}th{background:#f8faf8;color:#78847d}td strong{font-size:12px}td a{color:#176b4b;font-weight:700}.address{min-width:200px;max-width:330px;white-space:normal;overflow-wrap:anywhere}.empty{text-align:center;padding:35px;color:#87938a}.alert{padding:10px 12px;background:#edf7ed;color:#286443;border-radius:5px;margin-bottom:12px}.alert.err{background:#fff1ef;color:#a33e35}.form-screen{position:fixed;z-index:20;inset:101px 0 0;background:#f3f6f3;padding:22px 24px;overflow:auto}.form-screen .panel{min-height:calc(100% - 50px);padding:24px}.form-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0 18px}.field{margin-bottom:14px}.field label{display:block;font-size:11px;font-weight:700;margin-bottom:6px;color:#526057}.field input,.field select,.field textarea{width:100%;border:1px solid #dce4dd;border-radius:5px;padding:11px;font:12px inherit}.field textarea{min-height:90px}.span2{grid-column:span 2}.actions{display:flex;gap:9px;align-items:end;padding-bottom:14px}@media(max-width:750px){.wrap{padding:15px 12px}.head{align-items:flex-start;flex-direction:column}.form-screen{padding:12px}.form-grid{grid-template-columns:1fr 1fr}.span2{grid-column:span 2}.top{padding:0 13px}.nav{padding:0 7px}.nav a{min-height:40px;padding:0 11px}}

.nav .menu-group{position:relative;display:flex;align-items:stretch}.nav .menu-parent{display:flex;align-items:center;gap:7px}.nav .menu-parent .bi-chevron-down{font-size:10px;margin-left:2px}.nav .submenu{display:none;position:absolute;z-index:100;top:100%;left:0;min-width:175px;background:#fff;border:1px solid #e3e9e4;border-radius:0 0 6px 6px;box-shadow:0 8px 20px #14251b20;padding:5px}.nav .menu-group:hover .submenu,.nav .menu-group:focus-within .submenu{display:block}.nav .submenu a{display:flex;align-items:center;gap:9px;padding:10px 12px;white-space:nowrap;border-radius:4px}.nav .submenu a:hover{background:#eef5ef;color:#176b4b}

/* Shared BillKendra navigation: match dashboard menu on every module page */
.nav{min-height:43px;height:auto;background:#fff;border-bottom:1px solid #e3e9e4;display:flex;align-items:stretch;align-content:flex-start;flex-wrap:wrap;padding:0 20px;gap:3px;overflow:visible;white-space:normal}
.nav>a,.nav>.menu-group>.menu-parent{display:flex;align-items:center;gap:8px;min-height:43px;flex:0 0 auto;padding:0 15px;color:#536158;text-decoration:none;font-weight:600;border-bottom:2px solid transparent;white-space:nowrap}
.nav>a:hover,.nav>.menu-group>.menu-parent:hover{color:#176b4b;background:#f8fbf8}
.nav .menu-group{position:relative;display:flex;align-items:stretch}
.nav .menu-parent{cursor:pointer}
.nav .menu-parent .bi-chevron-down{font-size:10px;margin-left:2px}
.nav .submenu{display:none;position:absolute;z-index:100;top:100%;left:0;min-width:190px;background:#fff;border:1px solid #e3e9e4;border-radius:0 0 6px 6px;box-shadow:0 8px 20px #14251b20;padding:5px}
.nav .menu-group:hover .submenu,.nav .menu-group:focus-within .submenu{display:block}
.nav .submenu a{display:flex;align-items:center;gap:9px;min-height:0;padding:10px 12px;color:#536158;font-size:12px;font-weight:600;border:0;border-radius:4px;white-space:nowrap;text-decoration:none}
.nav .submenu a:hover{background:#eef5ef;color:#176b4b}
.nav .submenu a.active{color:#176b4b;background:#f2f7f2;border:0}

/* Branch Master — single consolidated Sky Blue theme; overrides legacy page rules once */
:root{color-scheme:light}
html,body{min-height:100vh!important;background:#dceef7!important;color:#111!important;font-family:Tahoma,"Segoe UI",Arial,sans-serif!important}
body{display:flex!important;flex-direction:column!important}
body>.top{flex:0 0 58px!important;background:#cfe7f4!important;border-bottom:1px solid #9fc5da!important}
body>.top .logo,body>.top .right a{color:#111!important}
body>.nav{background:#cfe7f4!important;border-color:#9fc5da!important}
body>.nav>a,body>.nav>.menu-group>.menu-parent,body>.nav .submenu a,body>.nav i{color:#111!important}
body>.nav>a:hover,body>.nav>.menu-group>.menu-parent:hover,body>.nav .submenu a:hover{background:#b9dced!important;color:#111!important}
body>main.wrap{flex:1 0 auto!important;width:100%!important;max-width:none!important;min-height:calc(100vh - 101px)!important;margin:0!important;padding:18px 20px!important;background:transparent!important}
body .head{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:14px!important;flex-wrap:wrap!important;padding:12px 15px!important;margin:0 0 14px!important;background:linear-gradient(#fafdff,#d8ebf6)!important;border:1px solid #9fc5da!important;border-radius:4px!important;box-shadow:inset 0 1px #fff,0 2px 5px #31576c18!important}
body .head h1{margin:0 0 4px!important;color:#102b3b!important;font:700 23px Tahoma,"Segoe UI",Arial,sans-serif!important}
body .muted{color:#405968!important;font-size:13px!important}
body .panel:not(.form-screen .panel){width:100%!important;padding:12px!important;background:#f7fbfe!important;color:#111!important;border:1px solid #9fc5da!important;border-radius:4px!important;box-shadow:0 2px 5px #31576c18!important}
body .picker{display:flex!important;align-items:center!important;gap:9px!important;flex-wrap:wrap!important}
body .picker label{color:#17384a!important;font-size:13px!important;font-weight:700!important}
body .select{min-width:240px!important;min-height:36px!important;padding:7px 10px!important;background:#fff!important;color:#111!important;border:1px solid #8fb6ca!important;border-radius:3px!important;font:13px Tahoma,"Segoe UI",Arial,sans-serif!important}
body .tablewrap{overflow:auto!important;border:1px solid #a9c8d9!important;background:#fff!important}
body table{width:100%!important;min-width:900px!important;border-collapse:collapse!important;background:#fff!important}
body th{padding:10px!important;background:linear-gradient(#e7f3fa,#cfe5f1)!important;color:#102b3b!important;border:1px solid #a9c8d9!important;font:700 13px Tahoma,"Segoe UI",Arial,sans-serif!important;text-align:left!important}
body td{padding:10px!important;background:#fff!important;color:#111!important;border:1px solid #d5e4ec!important;font:13px Tahoma,"Segoe UI",Arial,sans-serif!important;vertical-align:middle!important}
body tbody tr:nth-child(even) td{background:#f1f8fc!important}
body tbody tr:hover td{background:#e2f1f9!important}
body td strong{font-size:14px!important;color:#102b3b!important}
body .address{min-width:200px!important;max-width:330px!important;white-space:normal!important;overflow-wrap:anywhere!important}
body .row-actions{display:flex!important;align-items:center!important;gap:7px!important;white-space:nowrap!important}
body .row-actions form{display:inline-flex!important;margin:0!important}
body .row-action{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:6px!important;min-height:36px!important;padding:7px 11px!important;background:#fff!important;border:1px solid #9fc5da!important;border-radius:4px!important;color:#102b3b!important;font:700 13px Tahoma,"Segoe UI",Arial,sans-serif!important;text-decoration:none!important;cursor:pointer!important}
body .row-action:hover{background:#e2f1f9!important}
body .row-action.delete-action{color:#9b3029!important;border-color:#e5b8b3!important}
body .btn,body .btn.primary,body .btn.secondary,body button.btn,body a.btn{min-height:36px!important;padding:8px 13px!important;background:linear-gradient(#fafdff,#cfe7f4)!important;border:1px solid #82afc8!important;border-radius:4px!important;color:#102b3b!important;font:700 13px Tahoma,"Segoe UI",Arial,sans-serif!important;box-shadow:inset 0 1px #fff,0 1px 2px #254a601c!important}
body .btn:hover,body button.btn:hover,body a.btn:hover{background:#b9dced!important;border-color:#5796b8!important;color:#071d2a!important}
body .alert{padding:11px 13px!important;background:#eaf5fb!important;color:#111!important;border:1px solid #9fc5da!important;border-radius:4px!important;font-size:13px!important}
body .alert.err{background:#fff1ef!important;border-color:#e6b8b2!important;color:#8a2d25!important}
body .empty{padding:36px 14px!important;color:#435c69!important;font-size:14px!important;text-align:center!important}
body .form-screen{position:fixed!important;inset:0!important;z-index:9999!important;display:flex!important;flex-direction:column!important;align-items:stretch!important;justify-content:flex-start!important;gap:0!important;width:100vw!important;height:100vh!important;height:100dvh!important;min-height:100vh!important;min-height:100dvh!important;overflow:auto!important;padding:0!important;background:#dceef7!important;backdrop-filter:none!important}
body .form-screen>div:first-child{width:100%!important;max-width:none!important;min-height:70px!important;flex:0 0 auto!important;margin:0!important;padding:13px 22px!important;display:flex!important;align-items:center!important;justify-content:space-between!important;gap:12px!important;background:#cfe7f4!important;border:0!important;border-bottom:1px solid #8fb9d1!important;border-radius:0!important;box-shadow:none!important}
body .form-screen>div:first-child h2{margin:0 0 3px!important;color:#102b3b!important;font:700 22px Tahoma,"Segoe UI",Arial,sans-serif!important}
body .form-screen>div:first-child .muted{color:#29495b!important;font-size:13px!important}
body .form-screen>section.panel{width:100%!important;max-width:none!important;min-height:calc(100dvh - 70px)!important;max-height:none!important;flex:1 0 auto!important;margin:0!important;padding:24px clamp(14px,3vw,42px)!important;overflow:visible!important;background:#eaf5fb!important;color:#111!important;border:0!important;border-radius:0!important;box-shadow:none!important}
body .form-screen .form-grid{display:grid!important;width:100%!important;max-width:1450px!important;margin:0 auto!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:12px 24px!important}
body .form-screen .field{margin:0 0 10px!important}
body .form-screen .field label{display:block!important;margin:0 0 7px!important;color:#17384a!important;font:700 14px Tahoma,"Segoe UI",Arial,sans-serif!important}
body .form-screen .field input,body .form-screen .field select,body .form-screen .field textarea{width:100%!important;min-height:42px!important;padding:9px 11px!important;background:#fff!important;color:#111!important;border:1px solid #8fb6ca!important;border-radius:4px!important;font:14px Tahoma,"Segoe UI",Arial,sans-serif!important}
body .form-screen .field textarea{min-height:100px!important}
body .form-screen .span2{grid-column:span 2!important}
body .form-screen .actions{display:flex!important;align-items:center!important;gap:10px!important;padding:8px 0!important}
body .form-screen .actions .btn{min-height:40px!important;padding:9px 18px!important}
body a:focus-visible,body button:focus-visible,body input:focus-visible,body select:focus-visible,body textarea:focus-visible{outline:2px solid #438eb8!important;outline-offset:2px!important}
@media(max-width:750px){
 body{display:block!important}
 body>main.wrap{min-height:calc(100vh - 58px)!important;padding:10px!important}
 body .head{align-items:flex-start!important;padding:10px!important}
 body .head>div:last-child{width:100%!important;display:flex!important;flex-direction:column!important;align-items:stretch!important}
 body .head h1{font-size:21px!important}
 body .panel:not(.form-screen .panel){padding:9px!important}
 body .picker{width:100%!important;align-items:stretch!important;flex-direction:column!important}
 body .select{width:100%!important;min-width:0!important}
 body .form-screen>div:first-child{min-height:62px!important;padding:10px 12px!important}
 body .form-screen>div:first-child h2{font-size:19px!important}
 body .form-screen>section.panel{min-height:calc(100dvh - 62px)!important;padding:14px!important}
 body .form-screen .form-grid{grid-template-columns:1fr!important;gap:2px!important}
 body .form-screen .span2{grid-column:auto!important}
 body .form-screen .field label{font-size:13px!important}
 body .form-screen .field input,body .form-screen .field select,body .form-screen .field textarea{font-size:14px!important;min-height:42px!important}
 body .form-screen .actions{flex-wrap:wrap!important}
 body .form-screen .actions .btn{flex:1 1 130px!important;text-align:center!important}
 body .row-actions{flex-wrap:wrap!important}
}
@media print{html,body{background:#fff!important}.top,.bk-main-nav,.nav,.form-screen{display:none!important}body>main.wrap{padding:0!important}.panel{box-shadow:none!important;border:0!important}}
</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=3">
</head><body><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></span></header><?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap"><div class="head"><div><h1>Branch Master</h1><div class="muted"></div></div><div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><form method="get" class="picker"><label for="branchBusiness">Business</label><select id="branchBusiness" class="select" name="business_id" onchange="this.form.submit()"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></form><span class="muted"><?=count($branches)?> branches</span><a class="btn primary" href="/branches.php?add=1<?=($businessId?'&business_id='.$businessId:'')?>"><i class="bi bi-plus-lg"></i> Add Branch</a></div></div>
<?php if($notice):?><div class="alert"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="alert err"><?=bk_e($error)?></div><?php endif;?>
<section class="panel"><?php if(!$branches):?><div class="empty">No branches found. Add a branch and choose its business.</div><?php else:?><div class="tablewrap"><table><thead><tr><th>Business</th><th>Branch Name</th><th>GSTIN</th><th>Phone</th><th>Email</th><th>Full Address</th><th>State</th><th>Actions</th></tr></thead><tbody><?php foreach($branches as $br):?><tr><td><strong><?=bk_e($br['business_name'])?></strong></td><td><strong><?=bk_e($br['branch_name'])?></strong></td><td><?=bk_e($br['gstin']?:'—')?></td><td><?=bk_e($br['phone']?:'—')?></td><td><?=bk_e($br['email']?:'—')?></td><td class="address"><?=bk_e($br['address']?:'—')?></td><td><?=bk_e($br['state']?:'—')?></td><td><div class="row-actions"><a class="row-action edit-action" href="/branches.php?business_id=<?=(int)$br['business_id']?>&edit=<?=(int)$br['id']?>"><i class="bi bi-pencil"></i><span>Edit</span></a><form method="post" onsubmit="return confirm('Are you sure you want to delete this branch? Linked records will block deletion until they are moved or removed.');"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$br['id']?>"><input type="hidden" name="business_id" value="<?=(int)$br['business_id']?>"><button class="row-action delete-action" type="submit"><i class="bi bi-trash3"></i><span>Delete</span></button></form></div></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section></main>
<?php if($show):?><div class="form-screen"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px"><div><h2 style="margin:0 0 5px"><?= $editing?'Edit Branch':'Add Branch'?></h2><div class="muted">Choose which business owns this branch.</div></div><a class="btn secondary" href="/branches.php<?=($businessId?'?business_id='.$businessId:'')?>">Close</a></div><section class="panel"><form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>"><div class="form-grid">
<div class="field span2"><label>Business *</label><select name="business_id" required><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===(int)($editing['business_id']??($_POST['business_id']??$businessId))?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div>
<div class="field"><label>Branch Name *</label><input name="branch_name" required maxlength="180" value="<?=bk_e($editing['branch_name']??$_POST['branch_name']??'')?>"></div>
<div class="field"><label>Phone</label><input name="phone" maxlength="25" value="<?=bk_e($editing['phone']??$_POST['phone']??'')?>"></div>
<div class="field"><label>Email</label><input type="email" name="email" maxlength="190" value="<?=bk_e($editing['email']??$_POST['email']??'')?>"></div>
<div class="field"><label>GSTIN</label><input name="gstin" maxlength="15" value="<?=bk_e($editing['gstin']??$_POST['gstin']??'')?>"></div>
<div class="field"><label>State</label><input name="state" maxlength="100" value="<?=bk_e($editing['state']??$_POST['state']??'')?>"></div>
<div class="field span2"><label>Branch Address</label><textarea name="address" maxlength="255"><?=bk_e($editing['address']??$_POST['address']??'')?></textarea></div>
<div class="actions"><button class="btn primary" type="submit"><?= $editing?'Update Branch':'Save Branch'?></button><a class="btn secondary" href="/branches.php<?=($businessId?'?business_id='.$businessId:'')?>">Cancel</a></div></div></form></section></div><?php endif;?>
<script src="/includes/analytics.js" defer></script>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
  <script src="/assets/js/mobile-cards.js?v=1" defer></script>
</body></html>