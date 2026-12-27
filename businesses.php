<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login(); $uid=(int)$user['id']; $db=bk_db();
require_once __DIR__ . '/includes/subscriptions.php'; bk_subscription_schema($db);
$mode=(string)($_GET['mode']??''); if(!in_array($mode,['select','alter','delete'],true))$mode='';
$db->query("CREATE TABLE IF NOT EXISTS bk_user_preferences (user_id BIGINT NOT NULL, preference_key VARCHAR(80) NOT NULL, preference_value VARCHAR(255) NOT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY(user_id, preference_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$defaultBusinessId=0;
$pref=$db->prepare("SELECT preference_value FROM bk_user_preferences WHERE user_id=? AND preference_key='default_business_id' LIMIT 1");
if($pref){$pref->bind_param('i',$uid);$pref->execute();$prefRow=$pref->get_result()->fetch_assoc();$defaultBusinessId=(int)($prefRow['preference_value']??0);$pref->close();}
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
   else{
    $_SESSION['bk_business_id']=$selectId;$_SESSION['bk_branch_id']=(int)$branch['id'];
    if(isset($_POST['set_default'])){$savePref=$db->prepare("INSERT INTO bk_user_preferences (user_id,preference_key,preference_value) VALUES (?,'default_business_id',?) ON DUPLICATE KEY UPDATE preference_value=VALUES(preference_value)");if($savePref){$defaultValue=(string)$selectId;$savePref->bind_param('is',$uid,$defaultValue);$savePref->execute();$savePref->close();}}
    header('Location: /workspace.php?selected=1',true,303);exit;
   }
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
?><!doctype html>
<html lang="en">
<head>
<?php require_once __DIR__.'/includes/theme-runtime.php'; ?>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $mode==='alter'?'Alter Company':($mode==='delete'?'Delete Company':'Select Company') ?> | BillKendra</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
*{box-sizing:border-box}
html,body{margin:0;min-height:100%;background:#888!important;color:#102e49;font:12px Tahoma,"Segoe UI",Arial,sans-serif}
.bk-company-list-window{position:fixed;z-index:800;left:4px;top:94px;width:590px;height:470px;min-width:560px;min-height:410px;max-width:calc(100vw - 10px);max-height:calc(100dvh - 100px);display:flex;flex-direction:column;background:#c4dcf8;border:1px solid #638eb9;border-radius:5px;box-shadow:0 5px 18px #203b5550;overflow:auto;resize:both}
.bk-list-caption{height:40px;min-height:40px;padding:0 8px 0 10px;display:flex;align-items:center;justify-content:space-between;background:linear-gradient(#91cef7,#1769b8);border-bottom:1px solid #14599c;color:#fff;font-size:18px}
.bk-list-tools{display:flex;align-items:center;gap:4px}
.bk-list-tools button,.bk-list-tools a{width:23px;height:22px;padding:0;display:grid;place-items:center;border:1px solid #b5d8f3;border-radius:3px;background:linear-gradient(#fff,#d5e9f9);color:#164b7b;font:13px Tahoma,Arial;text-decoration:none;cursor:pointer}
.bk-list-main{flex:1;min-height:0;padding:9px 7px 5px;display:flex;flex-direction:column;gap:5px}
.bk-list-grid{width:100%;flex:1;min-height:0;overflow:auto;border:1px solid #91b2d0;background:#fff}
.bk-list-grid table{width:100%;border-collapse:collapse;table-layout:fixed}
.bk-list-grid th{height:31px;padding:4px 7px;background:linear-gradient(#edf6ff,#c7ddf5);border:1px solid #9bb8d5;color:#16416a;text-align:center;font-weight:700}
.bk-list-grid td{height:26px;padding:3px 7px;background:#fff;border:1px solid #c2d6e9;color:#102e49;vertical-align:middle}
.bk-list-grid tr.company-row{cursor:pointer}
.bk-list-grid tr.company-row:hover td{background:#eaf4ff}
.bk-list-grid tr.company-row.is-selected td{background:#ffdc91;border-color:#d99b2a}
.bk-list-grid .filter-row td{height:28px;background:#e8f2fc}
.bk-search-wrap{display:flex;align-items:center;gap:4px}
.bk-search-wrap input{height:21px;width:100%;padding:2px 5px;border:1px solid #9bb8d5;background:#fff;color:#111;font:11px Tahoma,Arial}
.bk-sort{width:22px;height:21px;border:1px solid #9bb8d5;background:linear-gradient(#fff,#d5e9f9);color:#17466e;cursor:pointer}
.bk-company-name-cell{font-weight:700}
.bk-company-radio{width:13px;height:13px;vertical-align:middle;margin:0 5px 0 0}
.bk-company-logo-cell{text-align:center}
.bk-company-logo-cell img{max-width:62px;max-height:25px;object-fit:contain;vertical-align:middle}
.bk-logo-placeholder{color:#7d93a7;font-size:11px}
.bk-list-footer{min-height:57px;flex:0 0 auto;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:5px 8px;background:#bdd7f3;border-top:1px solid #91b4d4}
.bk-default-check{display:flex;align-items:center;gap:5px;font-size:11px;color:#173e63}
.bk-default-check input{margin:0}
.bk-list-buttons{display:flex;align-items:center;gap:7px}
.bk-list-btn{min-width:78px;height:48px;padding:4px 8px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;border:1px solid #88aaca;border-radius:3px;background:linear-gradient(#fafdff,#c7def5);color:#153d62;font:700 11px Tahoma,Arial;text-decoration:none;cursor:pointer}
.bk-list-btn i{font-size:20px;line-height:1}
.bk-list-btn:hover{background:#e9f4ff}
.bk-list-message{margin:0 7px;padding:5px 7px;background:#fff0ed;border:1px solid #dcaaa1;color:#8a2d25;font-size:11px}
.bk-list-message.ok{background:#eff9ee;border-color:#a8d3a1;color:#276b2e}
.bk-list-window.minimized{height:40px!important;min-height:40px!important;resize:none;overflow:hidden}
.bk-list-window.minimized .bk-list-main,.bk-list-window.minimized .bk-list-footer{display:none}
.bk-list-window.maximized{left:4px!important;top:94px!important;width:calc(100vw - 8px)!important;height:calc(100dvh - 100px)!important;max-width:none!important;max-height:none!important;transform:none!important;resize:none}
.bk-list-restore{display:none;position:fixed;left:8px;bottom:8px;z-index:9000;padding:9px 14px;border:1px solid #6e9bc3;border-radius:4px;background:#c4dcf8;color:#173f68;font:700 12px Tahoma,Arial;cursor:pointer}
.bk-list-window.minimized~.bk-list-restore{display:block}
@media(max-width:760px){
 .bk-company-list-window{left:0;top:94px;width:100vw;height:calc(100dvh - 94px);min-width:0;min-height:0;max-width:100vw;max-height:none;border:0;border-radius:0;resize:none}
 .bk-list-main{padding:8px}
 .bk-list-grid table{table-layout:auto}
 .bk-list-grid thead tr:first-child{position:sticky;top:0;z-index:2}
 .bk-list-grid th:first-child{width:auto}
 .bk-list-grid th:last-child{width:100px}
 .bk-list-footer{flex-wrap:wrap;justify-content:center}
 .bk-default-check{width:100%;justify-content:flex-start}
 .bk-list-buttons{width:100%;justify-content:center}
 .bk-list-btn{flex:1;max-width:110px}
}
/* Shared QuickBill top header used on every Company screen. */
.top{position:relative;z-index:5001;height:48px;min-height:48px;display:flex;align-items:center;padding:0 18px;background:#cfe7f4;border-bottom:1px solid #9fc5da;font:12px Tahoma,"Segoe UI",Arial,sans-serif}
.top .logo{font-size:19px;font-weight:800;color:#111;text-decoration:none}.top .logo b{color:#176b4b}
.top .right{margin-left:auto}.top .right a{color:#17384a;text-decoration:none;font-weight:700}
@media(max-width:820px){.top{height:48px;min-height:48px;padding:0 12px}}
</style>
</head>
<body>
<header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></span></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<?php
$listTitle=$mode==='select'?'Select Company':($mode==='alter'?'Alter Company':($mode==='delete'?'Delete Company':'Company List'));
$selectedCompanyId=(int)($_POST['id']??($_SESSION['bk_business_id']??$defaultBusinessId));
$selectedFound=false;foreach($items as $it){if((int)$it['id']===$selectedCompanyId){$selectedFound=true;break;}}
if(!$selectedFound)$selectedCompanyId=(int)($items[0]['id']??0);
?>
<form id="bkCompanyListForm" class="bk-company-list-window bk-list-window" method="post">
 <div class="bk-list-caption" id="bkCompanyListCaption">
  <span><?=bk_e($listTitle)?></span>
  <div class="bk-list-tools">
   <button type="button" id="bkListMin" aria-label="Minimize">−</button>
   <button type="button" id="bkListMax" aria-label="Maximize">□</button>
   <a href="/workspace.php" aria-label="Close">×</a>
  </div>
 </div>
 <div class="bk-list-main">
  <?php if($error):?><div class="bk-list-message"><?=bk_e($error)?></div><?php endif;?>
  <?php if($notice):?><div class="bk-list-message ok"><?=bk_e($notice)?></div><?php endif;?>
  <div class="bk-list-grid">
   <table>
    <thead>
     <tr><th style="width:76%">Company Name</th><th style="width:24%">Logo</th></tr>
     <tr class="filter-row"><td><div class="bk-search-wrap"><i class="bi bi-search"></i><input type="search" id="bkCompanySearch" placeholder="Search Company..." autocomplete="off"><button class="bk-sort" type="button" id="bkCompanySortUp" title="Sort A to Z">↑</button><button class="bk-sort" type="button" id="bkCompanySortDown" title="Sort Z to A">↓</button></div></td><td></td></tr>
    </thead>
    <tbody id="bkCompanyRows">
    <?php foreach($items as $it):$logo=(string)($it['logo_path']??'');$companyId=(int)$it['id'];?>
     <tr class="company-row <?=$companyId===$selectedCompanyId?'is-selected':''?>" data-id="<?=$companyId?>" data-name="<?=bk_e(mb_strtolower((string)$it['business_name']))?>">
      <td class="bk-company-name-cell"><label style="display:block;cursor:pointer"><input class="bk-company-radio" type="radio" name="company_choice" value="<?=$companyId?>" <?=$companyId===$selectedCompanyId?'checked':''?>><span><?=bk_e($it['business_name'])?></span></label></td>
      <td class="bk-company-logo-cell"><?php if($logo!==''):?><img src="/<?=bk_e(ltrim($logo,'/'))?>" alt="Company logo"><?php else:?><span class="bk-logo-placeholder">—</span><?php endif;?></td>
     </tr>
    <?php endforeach;?>
    <?php if(!$items):?><tr><td colspan="2" style="height:70px;text-align:center;color:#516d85">No company found. Use Create Company to add one.</td></tr><?php endif;?>
    </tbody>
   </table>
  </div>
 </div>
 <div class="bk-list-footer">
  <?php if($mode==='select'):?><label class="bk-default-check"><input type="checkbox" name="set_default" value="1" <?=($selectedCompanyId===$defaultBusinessId && $defaultBusinessId>0)?'checked':''?>> Set as default Company</label><?php else:?><span class="bk-default-check"><?=count($items)?> Company<?=count($items)===1?'':'ies'?></span><?php endif;?>
  <div class="bk-list-buttons">
   <input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>">
   <input type="hidden" name="action" value="select">
   <input type="hidden" name="id" id="bkSelectedCompanyId" value="<?=$selectedCompanyId?>">
   <?php if($mode==='select'):?>
    <button class="bk-list-btn" type="submit"><i class="bi bi-check2-circle"></i>Select</button>
   <?php elseif($mode==='alter'):?>
    <button class="bk-list-btn" type="button" data-company-action="alter"><i class="bi bi-pencil-square"></i>Alter</button>
   <?php elseif($mode==='delete'):?>
    <button class="bk-list-btn" type="button" data-company-action="delete"><i class="bi bi-trash3"></i>Delete</button>
   <?php else:?>
    <a class="bk-list-btn" href="/create_company.php"><i class="bi bi-plus-circle"></i>Create</a>
    <button class="bk-list-btn" type="button" data-company-action="alter"><i class="bi bi-pencil-square"></i>Alter</button>
    <button class="bk-list-btn" type="button" data-company-action="delete"><i class="bi bi-trash3"></i>Delete</button>
   <?php endif;?>
   <a class="bk-list-btn" href="/workspace.php"><i class="bi bi-box-arrow-right"></i>Exit</a>
  </div>
 </div>
</form>
<button type="button" class="bk-list-restore" id="bkListRestore">Restore Company List</button>
<script>
(function(){
 const win=document.getElementById('bkCompanyListForm'),bar=document.getElementById('bkCompanyListCaption');
 const hidden=document.getElementById('bkSelectedCompanyId'),search=document.getElementById('bkCompanySearch'),rows=Array.from(document.querySelectorAll('#bkCompanyRows .company-row'));
 function selectRow(row){if(!row)return;const radio=row.querySelector('input[type=radio]');if(radio)radio.checked=true;rows.forEach(r=>r.classList.toggle('is-selected',r===row));hidden.value=row.dataset.id||'';}
 rows.forEach(row=>{row.addEventListener('click',()=>selectRow(row));const radio=row.querySelector('input');if(radio)radio.addEventListener('change',()=>selectRow(row));row.addEventListener('dblclick',()=>{selectRow(row);openAction('<?=$mode==='delete'?'delete':($mode==='alter'?'alter':'select')?>');});});
 if(search)search.addEventListener('input',()=>{const q=search.value.trim().toLocaleLowerCase();rows.forEach(r=>r.style.display=(r.dataset.name||'').includes(q)?'':'none');});
 function sortRows(dir){const body=document.getElementById('bkCompanyRows');rows.sort((a,b)=>(a.dataset.name||'').localeCompare(b.dataset.name||'')*dir).forEach(r=>body.appendChild(r));}
 document.getElementById('bkCompanySortUp')?.addEventListener('click',()=>sortRows(1));document.getElementById('bkCompanySortDown')?.addEventListener('click',()=>sortRows(-1));
 function openAction(action){const id=hidden.value;if(!id){alert('Select a company first.');return;}if(action==='select'){win.requestSubmit();return;}location.href='/create_company.php?mode='+encodeURIComponent(action)+'&id='+encodeURIComponent(id);}
 win.querySelectorAll('[data-company-action]').forEach(b=>b.addEventListener('click',()=>openAction(b.dataset.companyAction)));
 document.getElementById('bkListMin').addEventListener('click',()=>win.classList.add('minimized'));document.getElementById('bkListRestore').addEventListener('click',()=>win.classList.remove('minimized'));document.getElementById('bkListMax').addEventListener('click',()=>win.classList.toggle('maximized'));
 let drag=null;bar.addEventListener('pointerdown',e=>{if(e.target.closest('a,button')||innerWidth<=760||win.classList.contains('maximized'))return;const r=win.getBoundingClientRect();drag={x:e.clientX-r.left,y:e.clientY-r.top};bar.setPointerCapture(e.pointerId);});bar.addEventListener('pointermove',e=>{if(!drag)return;win.style.left=Math.max(0,Math.min(innerWidth-win.offsetWidth,e.clientX-drag.x))+'px';win.style.top=Math.max(94,Math.min(innerHeight-80,e.clientY-drag.y))+'px';});bar.addEventListener('pointerup',()=>drag=null);bar.addEventListener('pointercancel',()=>drag=null);bar.addEventListener('dblclick',e=>{if(!e.target.closest('a,button'))win.classList.toggle('maximized');});
 document.addEventListener('keydown',e=>{
  if(/INPUT|TEXTAREA|SELECT/.test(e.target.tagName))return;
  const visible=rows.filter(row=>row.style.display!=='none');
  if(!visible.length)return;
  const current=visible.findIndex(row=>row.classList.contains('is-selected'));
  if(e.key==='ArrowDown'||e.key==='ArrowUp'){
   e.preventDefault();
   const next=e.key==='ArrowDown'?Math.min(visible.length-1,Math.max(0,current+1)):Math.max(0,current<0?0:current-1);
   selectRow(visible[next]);
   visible[next].scrollIntoView({block:'nearest'});
  }else if(e.key==='Enter'){
   e.preventDefault();
   const action=<?=json_encode($mode)?>;
   if(action==='select')win.requestSubmit();
   else if(action==='alter'||action==='delete')openAction(action);
  }
 });
})();
</script>
<script src="/includes/analytics.js" defer></script><script src="/assets/js/mobile-nav.js?v=1" defer></script>
</body></html>
