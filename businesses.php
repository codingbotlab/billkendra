<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login(); $uid=(int)$user['id']; $db=bk_db();
require_once __DIR__ . '/includes/subscriptions.php'; bk_subscription_schema($db);
$mode=(string)($_GET['mode']??''); if(!in_array($mode,['select','alter','delete'],true))$mode='';
$error=''; $notice=isset($_GET['saved'])?'Business details saved successfully.':(isset($_GET['deleted'])?'Business deleted successfully.':''); $editId=(int)($_GET['edit']??0); $editing=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $action=(string)($_POST['action']??'save');
 if($action==='select'){
  $selectId=(int)($_POST['id']??0);
  $s=$db->prepare('SELECT id FROM bk_businesses WHERE id=? AND user_id=? LIMIT 1');
  if($s){$s->bind_param('ii',$selectId,$uid);$s->execute();$valid=$s->get_result()->fetch_assoc();$s->close();}else{$valid=null;}
  if(!$valid){$error='Select a valid company.';}
  else{
   $s=$db->prepare('SELECT id FROM bk_branches WHERE business_id=? AND user_id=? ORDER BY id LIMIT 1');
   $s->bind_param('ii',$selectId,$uid);$s->execute();$branch=$s->get_result()->fetch_assoc();$s->close();
   if(!$branch){$error='This company has no branch. Create a branch before selecting it.';}
   else{$_SESSION['bk_business_id']=$selectId;$_SESSION['bk_branch_id']=(int)$branch['id'];header('Location: /workspace.php?selected=1',true,303);exit;}
  }
 } elseif($action==='delete'){
  $deleteId=(int)($_POST['id']??0);
  if($deleteId<1){$error='Invalid business selected.';}
  else{
   $s=$db->prepare('SELECT id FROM bk_businesses WHERE id=? AND user_id=? LIMIT 1');$s->bind_param('ii',$deleteId,$uid);$s->execute();$exists=$s->get_result()->fetch_assoc();$s->close();
   if(!$exists){$error='Business not found.';}
   else{
    $blocked=false;
    $q=$db->prepare("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME='business_id' AND TABLE_NAME NOT IN ('bk_businesses','bk_branches')");
    $q->execute();$tables=$q->get_result();while($t=$tables->fetch_assoc()){$table=(string)$t['TABLE_NAME'];$check=$db->prepare("SELECT 1 FROM `".$db->real_escape_string($table)."` WHERE business_id=? LIMIT 1");if($check){$check->bind_param('i',$deleteId);$check->execute();if($check->get_result()->fetch_row())$blocked=true;$check->close();}if($blocked)break;}$q->close();
    if($blocked){$error='This business has linked records. Delete or move its invoices, products, parties and other records first; business was not deleted.';}
    else{
     $db->begin_transaction();
     try{$s=$db->prepare('DELETE FROM bk_branches WHERE business_id=? AND user_id=?');$s->bind_param('ii',$deleteId,$uid);$s->execute();$s->close();$s=$db->prepare('DELETE FROM bk_businesses WHERE id=? AND user_id=?');$s->bind_param('ii',$deleteId,$uid);$s->execute();$s->close();$db->commit();header('Location: /workspace.php?deleted=1',true,303);exit;}catch(Throwable $e){$db->rollback();$error='Business could not be deleted. Please try again.';}
    }
   }
  }
 } else {
 $id=(int)($_POST['id']??0); $name=trim((string)($_POST['business_name']??'')); $type=trim((string)($_POST['business_type']??'')); $phone=trim((string)($_POST['phone']??'')); $email=trim((string)($_POST['email']??'')); $gstin=strtoupper(trim((string)($_POST['gstin']??''))); $address=trim((string)($_POST['address']??''));
 if($name==='') $error='Business name is required.';
 elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)) $error='Enter a valid email address.';
 elseif($gstin!==''&&!preg_match('/^[0-9A-Z]{15}$/',$gstin)) $error='GSTIN must contain 15 letters/numbers.';
 elseif($id===0 && !bk_subscription_limit_status($db,$uid,'branches')['allowed']) $error='Your current plan has reached its branch limit. Upgrade your plan before creating another business or branch.';
 else{
  if($id>0){$s=$db->prepare('UPDATE bk_businesses SET business_name=?,business_type=?,phone=?,email=?,gstin=?,address=? WHERE id=? AND user_id=?');if(!$s){$error='Could not prepare business update.';}else{$s->bind_param('ssssssii',$name,$type,$phone,$email,$gstin,$address,$id,$uid);if($s->execute()){$notice='Business updated.';}else{$error='Could not update business. Please try again.';}$s->close();}}
  else{$s=$db->prepare('INSERT INTO bk_businesses (user_id,business_name,business_type,phone,email,gstin,address) VALUES (?,?,?,?,?,?,?)');if(!$s){$error='Could not prepare business creation.';}else{$s->bind_param('issssss',$uid,$name,$type,$phone,$email,$gstin,$address);if($s->execute()){$newId=(int)$db->insert_id;$s->close();$bn=$name.' - Main Branch';$br=$db->prepare('INSERT INTO bk_branches (user_id,business_id,branch_name,phone,email,gstin,address) VALUES (?,?,?,?,?,?,?)');if($br){$br->bind_param('issssss',$uid,$newId,$bn,$phone,$email,$gstin,$address);$br->execute();$br->close();}$notice='Business and its main branch created.';}else{$s->close();$error='Could not create business.';}}}
  if($error===''){header('Location: /workspace.php?saved=1',true,303);exit;}
 }
 }
}
if($editId){$s=$db->prepare('SELECT * FROM bk_businesses WHERE id=? AND user_id=?');$s->bind_param('ii',$editId,$uid);$s->execute();$editing=$s->get_result()->fetch_assoc();$s->close();if(!$editing)$editId=0;}
$s=$db->prepare('SELECT b.*,COUNT(br.id) branch_count FROM bk_businesses b LEFT JOIN bk_branches br ON br.business_id=b.id AND br.user_id=b.user_id WHERE b.user_id=? GROUP BY b.id ORDER BY b.id');$s->bind_param('i',$uid);$s->execute();$res=$s->get_result();$items=[];while($r=$res->fetch_assoc())$items[]=$r;$s->close();
$show=isset($_GET['add'])||$editId>0||($error!=='' && (string)($_POST['action']??'save')==='save');
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Businesses | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}
html,body{min-height:100%;margin:0;background:#dceef7!important;color:#111!important;font:13px Tahoma,"Segoe UI",Arial,sans-serif}
.top{height:58px;background:#cfe7f4!important;border-bottom:1px solid #9fc5da;display:flex;align-items:center;padding:0 20px;gap:22px}
.logo{font-size:19px;font-weight:800;color:#111;text-decoration:none}.logo b{color:#287da5}
.right{margin-left:auto}.right a{color:#111;text-decoration:none}
.nav{min-height:42px;height:auto;background:#cfe7f4!important;border-bottom:1px solid #9fc5da;display:flex;align-items:stretch;align-content:flex-start;flex-wrap:wrap;gap:3px;padding:0 18px;overflow:visible}
.nav>a,.nav>.menu-group>.menu-parent{display:flex;align-items:center;gap:8px;min-height:42px;flex:0 0 auto;padding:0 14px;color:#111!important;text-decoration:none;font-weight:700;white-space:nowrap;border-bottom:2px solid transparent}
.nav>a:hover,.nav>.menu-group>.menu-parent:hover{background:#b9dced;color:#111}
.nav .menu-group{position:relative;display:flex;align-items:stretch}.nav .menu-parent{cursor:pointer}
.nav .menu-parent .bi-chevron-down{font-size:10px;margin-left:2px}
.nav .submenu{display:none;position:absolute;z-index:100;top:100%;left:0;min-width:190px;background:#cfe7f4;border:1px solid #9fc5da;border-radius:0 0 4px 4px;box-shadow:0 8px 20px #14251b20;padding:5px}
.nav .menu-group:hover .submenu,.nav .menu-group:focus-within .submenu{display:block}
.nav .submenu a{display:flex;align-items:center;gap:9px;min-height:0;padding:10px 12px;color:#111!important;font-size:12px;font-weight:700;border:0;border-radius:3px;white-space:nowrap;text-decoration:none}
.nav .submenu a:hover,.nav .submenu a.active{background:#b9dced;color:#111}
.wrap{position:fixed;z-index:700;left:50%;top:92px;transform:translateX(-50%);width:min(1500px,calc(100vw - 32px));height:calc(100dvh - 108px);min-width:min(520px,calc(100vw - 16px));min-height:420px;max-width:calc(100vw - 16px);margin:0;padding:18px 20px;background:#dceef7!important;border:1px solid #8fb9d1;box-shadow:0 8px 26px #24485b35;overflow:auto;resize:both}
.head{cursor:move;user-select:none;touch-action:none;display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:14px;padding:12px 15px;background:linear-gradient(#fafdff,#d8ebf6);border:1px solid #9fc5da;border-radius:4px;box-shadow:inset 0 1px #fff,0 2px 5px #31576c18}
.head h1{font-size:23px;line-height:1.25;margin:0;color:#102b3b}.muted{color:#405968;font-size:13px}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:36px;padding:8px 13px;background:linear-gradient(#fafdff,#cfe7f4)!important;border:1px solid #82afc8!important;border-radius:4px;color:#102b3b!important;font:700 13px Tahoma,"Segoe UI",Arial,sans-serif;text-decoration:none;cursor:pointer;box-shadow:inset 0 1px #fff,0 1px 2px #254a601c}
.btn:hover{background:#b9dced!important;border-color:#5796b8!important}
.panel{width:100%;padding:12px;background:#f7fbfe;border:1px solid #9fc5da;border-radius:4px;box-shadow:0 2px 5px #31576c18}
.tablewrap{overflow:auto;border:1px solid #a9c8d9;background:#fff}
table{width:100%;min-width:900px;border-collapse:collapse;background:#fff}
th{padding:11px 10px;background:#c5e2f1;color:#102b3b;border:1px solid #a9c8d9;font-size:14px;text-align:left;white-space:nowrap}
td{padding:11px 10px;background:#fff;color:#111;border:1px solid #d5e4ec;font-size:14px;vertical-align:middle}
tbody tr:nth-child(even) td{background:#f1f8fc}tbody tr:hover td{background:#e2f1f9}
td strong{font-size:15px;color:#102b3b}.address{min-width:200px;max-width:330px;white-space:normal;overflow-wrap:anywhere}
.row-actions{display:flex;align-items:center;gap:7px;white-space:nowrap}.row-actions form{display:inline-flex;margin:0}
.row-action{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:36px;padding:7px 11px;background:#fff;border:1px solid #9fc5da;border-radius:4px;color:#102b3b;font:700 13px Tahoma,"Segoe UI",Arial,sans-serif;text-decoration:none;cursor:pointer}
.row-action:hover{background:#e2f1f9}.row-action.delete-action{color:#9b3029;border-color:#e5b8b3}
.empty{text-align:center;padding:36px 14px;color:#435c69;font-size:14px}
.alert{padding:11px 13px;background:#eaf5fb;color:#111;border:1px solid #9fc5da;border-radius:4px;margin-bottom:12px;font-size:13px}
.alert.err{background:#fff1ef;border-color:#e6b8b2;color:#8a2d25}
.form-screen{position:fixed;inset:0;z-index:9999;display:flex;flex-direction:column;align-items:stretch;justify-content:flex-start;width:100vw;height:100vh;height:100dvh;min-height:100vh;min-height:100dvh;overflow:auto;padding:0;background:#dceef7}
.form-screen>div:first-child{width:100%;max-width:none;min-height:70px;flex:0 0 auto;margin:0;padding:13px 22px;display:flex;align-items:center;justify-content:space-between;gap:12px;background:#cfe7f4;border-bottom:1px solid #8fb9d1}
.form-screen>div:first-child h2{margin:0 0 3px;color:#102b3b;font-size:22px}.form-screen>div:first-child .muted{color:#29495b;font-size:13px}
.form-screen>section.panel{width:100%;max-width:none;min-height:calc(100dvh - 70px);flex:1 0 auto;margin:0;padding:24px clamp(14px,3vw,42px);background:#eaf5fb;border:0;border-radius:0;box-shadow:none}
.form-grid{display:grid;width:100%;max-width:1450px;margin:0 auto;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 24px}
.field{margin:0 0 10px}.field label{display:block;margin:0 0 7px;color:#17384a;font-size:14px;font-weight:700}
.field input,.field select,.field textarea{width:100%;min-height:42px;padding:9px 11px;background:#fff;color:#111;border:1px solid #8fb6ca;border-radius:4px;font:14px Tahoma,"Segoe UI",Arial,sans-serif}
.field textarea{min-height:100px}.span2{grid-column:span 2}.actions{display:flex;align-items:center;gap:10px;padding:8px 0}
a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible{outline:2px solid #438eb8;outline-offset:2px}
@media(max-width:750px){
 .wrap{left:0;top:54px;transform:none;width:100vw;height:calc(100dvh - 54px);min-width:0;min-height:0;max-width:100vw;padding:10px;border:0;box-shadow:none;resize:none}.head{align-items:flex-start;padding:10px}.head>div:last-child{width:100%}
 .form-screen>div:first-child{min-height:62px;padding:10px 12px}.form-screen>div:first-child h2{font-size:19px}
 .form-screen>section.panel{min-height:calc(100dvh - 62px);padding:14px}
 .form-grid{grid-template-columns:1fr;gap:2px}.span2{grid-column:auto}
 .field label{font-size:13px}.field input,.field select,.field textarea{font-size:14px;min-height:42px}
 .actions{flex-wrap:wrap}.actions .btn{flex:1 1 130px;text-align:center}
 .row-actions{flex-wrap:wrap}
}
@media print{html,body,.wrap{background:#fff!important}.top,.nav,.form-screen,.btn,.row-actions{display:none!important}.wrap{padding:0}.panel,.head{box-shadow:none;border:0}}
</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=3">

</head><body><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></span></header><?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap"><div class="head"><div><h1><?= $mode==='delete'?'Delete Company':($mode==='alter'?'Alter Company':'My Company') ?></h1></div><div><span class="muted"><?=count($items)?> businesses</span> &nbsp; <a class="btn primary" href="/create_company.php"><i class="bi bi-plus-lg"></i> Create Company</a></div></div>
<?php if($notice):?><div class="alert"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="alert err"><?=bk_e($error)?></div><?php endif;?>
<section class="panel"><?php if(!$items):?><div class="empty">No businesses found. Add your first business.</div><?php else:?><div class="tablewrap"><table><thead><tr><th>Business Name</th><th>Business Type</th><th>Phone</th><th>Email</th><th>GSTIN</th><th>Address</th><th>Branches</th><th>Actions</th></tr></thead><tbody><?php foreach($items as $it):?><tr><td><strong><?=bk_e($it['business_name'])?></strong></td><td><?=bk_e($it['business_type']?:'—')?></td><td><?=bk_e($it['phone']?:'—')?></td><td><?=bk_e($it['email']?:'—')?></td><td><?=bk_e($it['gstin']?:'—')?></td><td class="address"><?=bk_e($it['address']?:'—')?></td><td><?= (int)$it['branch_count']?></td><td><div class="row-actions"><?php if($mode==='select'):?><form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="select"><input type="hidden" name="id" value="<?=(int)$it['id']?>"><button class="row-action" type="submit"><i class="bi bi-check2-circle"></i><span>Select</span></button></form><?php elseif($mode!=='delete'):?><a class="row-action edit-action" href="/create_company.php?mode=alter&id=<?=(int)$it['id']?>"><i class="bi bi-pencil"></i><span>Edit</span></a><?php endif;?><?php if($mode==='delete'||$mode===''):?><a class="row-action delete-action" href="/create_company.php?mode=delete&id=<?=(int)$it['id']?>"><i class="bi bi-trash3"></i><span>Delete</span></a><?php endif;?></div></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section></main>
<?php if($show):?><div class="form-screen"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px"><div><h2 style="margin:0 0 5px"><?= $editing?'Edit Business':'Add Business'?></h2><div class="muted">Business details</div></div><a class="btn secondary" href="/workspace.php">Close</a></div><section class="panel"><form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>"><input type="hidden" name="action" value="save"><div class="form-grid">
<div class="field span2"><label>Business Name *</label><input name="business_name" required maxlength="180" value="<?=bk_e($editing['business_name']??$_POST['business_name']??'')?>"></div>
<div class="field"><label>Business Type *</label><select name="business_type" required>
<?php $businessTypes=['Retail / General Store','Clothing / Garments','Grocery / Food Store','Restaurant / Cafe','Electronics / Electrical','Hardware / Sanitary','Mobile / Computer','Medical / Pharmacy','Wholesale / Distribution','Manufacturing','Service / Repair','Other']; $currentType=$editing['business_type']??$_POST['business_type']??''; ?>
<option value="">Select Business Type</option><?php foreach($businessTypes as $bt):?><option value="<?=bk_e($bt)?>" <?=($currentType===$bt?'selected':'')?>><?=bk_e($bt)?></option><?php endforeach;?>
</select></div>
<div class="field"><label>Phone</label><input name="phone" maxlength="25" value="<?=bk_e($editing['phone']??$_POST['phone']??'')?>"></div>
<div class="field"><label>Email</label><input type="email" name="email" maxlength="190" value="<?=bk_e($editing['email']??$_POST['email']??'')?>"></div>
<div class="field"><label>GSTIN</label><input name="gstin" maxlength="15" value="<?=bk_e($editing['gstin']??$_POST['gstin']??'')?>"></div>
<div class="field span2"><label>Business Address</label><textarea name="address" maxlength="255"><?=bk_e($editing['address']??$_POST['address']??'')?></textarea></div>
<div class="actions"><button class="btn primary" type="submit"><?= $editing?'Update Business':'Save Business'?></button><a class="btn secondary" href="/workspace.php">Cancel</a></div></div></form></section></div><?php endif;?>
<script>(function(){const w=document.querySelector('.wrap'),bar=document.querySelector('.head');let drag=null;bar.addEventListener('pointerdown',e=>{if(e.target.closest('a,button,form'))return;if(innerWidth<=750)return;const r=w.getBoundingClientRect();drag={x:e.clientX-r.left,y:e.clientY-r.top};bar.setPointerCapture(e.pointerId)});bar.addEventListener('pointermove',e=>{if(!drag)return;w.style.left=Math.max(0,Math.min(innerWidth-w.offsetWidth,e.clientX-drag.x))+'px';w.style.top=Math.max(50,Math.min(innerHeight-100,e.clientY-drag.y))+'px';w.style.transform='none'});bar.addEventListener('pointerup',()=>drag=null);bar.addEventListener('pointercancel',()=>drag=null)})();</script><script src="/includes/analytics.js" defer></script><script src="/assets/js/mobile-nav.js?v=1" defer></script><script src="/assets/js/mobile-cards.js?v=1" defer></script>

</body></html>