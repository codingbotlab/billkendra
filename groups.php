<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();

$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');
$q->bind_param('i',$uid);$q->execute();$rs=$q->get_result();while($r=$rs->fetch_assoc())$businesses[]=$r;$q->close();
if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessNames=[];foreach($businesses as $b)$businessNames[(int)$b['id']]=(string)$b['business_name'];
$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);
if(!isset($businessNames[$businessId]))$businessId=(int)$businesses[0]['id'];
$_SESSION['bk_business_id']=$businessId;$businessName=$businessNames[$businessId];

/* Preserve the existing generic Group catalogue and extend it with its parent field. */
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
$columns=[];$cr=$db->query('SHOW COLUMNS FROM bk_master_catalogues');
if(!$cr){http_response_code(500);exit('Group catalogue could not be checked.');}
while($c=$cr->fetch_assoc())$columns[(string)$c['Field']]=true;
if(!isset($columns['group_under'])&&!$db->query('ALTER TABLE bk_master_catalogues ADD COLUMN group_under VARCHAR(120) DEFAULT NULL')){http_response_code(500);exit('Group fields could not be prepared.');}
$db->query("UPDATE bk_master_catalogues SET group_under=value_text WHERE master_type='group' AND (group_under IS NULL OR TRIM(group_under)='') AND COALESCE(TRIM(value_text),'')<>''");

$baseGroups=[
 'Primary','Bank Accounts','Bank OCC A/c','Bank OD A/c','Branch / Divisions','Capital Account',
 'Cash-in-hand','Current Assets','Current Liabilities','Deposits (Asset)','Direct Expenses','Direct Incomes',
 'Duties & Taxes','Fixed Assets','Indirect Expenses','Indirect Incomes','Investments',
 'Loans & Advances (Asset)','Loans (Liability)','Misc. Expenses (ASSETS)','Provisions',
 'Purchase Accounts','Reserves & Surplus','Retained Earnings','Sales Accounts','Secured Loans',
 'Stock-in-hand','Sundry Creditors','Sundry Debtors','Suspense A/c','Unsecured Loans'
];
$customGroups=[];$q=$db->prepare("SELECT id,name,code,COALESCE(group_under,value_text,'') AS parent_group FROM bk_master_catalogues WHERE user_id=? AND business_id=? AND master_type='group' AND is_active=1 ORDER BY name");
$q->bind_param('ii',$uid,$businessId);$q->execute();$rs=$q->get_result();while($r=$rs->fetch_assoc())$customGroups[]=$r;$q->close();

/* QuickBill's Group Under picker is an active-group source with a Group Alias UNION. */
$parentOptions=[];
foreach($baseGroups as $baseName){
 $parentOptions[]=['value'=>$baseName,'name'=>$baseName,'parent'=>($baseName==='Primary'?'':'Primary'),'kind'=>'system'];
}
foreach($customGroups as $g){
 if($editId>0&&(int)$g['id']===$editId)continue;
 $parentOptions[]=['value'=>(string)$g['name'],'name'=>(string)$g['name'],'parent'=>(string)$g['parent_group'],'kind'=>'group'];
}
/* group_alias records link to their actual Group through value_text = Group code. */
$aliasQuery=$db->prepare("SELECT a.name AS alias_name,g.id AS linked_group_id,g.name AS linked_group_name,COALESCE(g.group_under,g.value_text,'') AS parent_group
 FROM bk_master_catalogues a INNER JOIN bk_master_catalogues g
 ON g.user_id=a.user_id AND g.business_id=a.business_id AND g.master_type='group' AND g.code=a.value_text
 WHERE a.user_id=? AND a.business_id=? AND a.master_type='group_alias' AND a.is_active=1 AND g.is_active=1
 ORDER BY a.name");
if($aliasQuery){
 $aliasQuery->bind_param('ii',$uid,$businessId);$aliasQuery->execute();$aliasRows=$aliasQuery->get_result();
 while($alias=$aliasRows->fetch_assoc()){
  if($editId>0&&(int)$alias['linked_group_id']===$editId)continue;
  $parentOptions[]=['value'=>(string)$alias['linked_group_name'],'name'=>(string)$alias['alias_name'],'parent'=>(string)$alias['parent_group'],'kind'=>'alias'];
 }
 $aliasQuery->close();
}
usort($parentOptions,static fn($a,$b)=>strnatcasecmp($a['name'],$b['name']));
$groupOptions=array_values(array_unique(array_map(static fn($option)=>(string)$option['value'],$parentOptions)));
$systemGroupNames=array_map('mb_strtolower',$baseGroups);
$error='';$notice=isset($_GET['saved'])?'Group saved successfully.':'';
$editId=(int)($_GET['edit']??0);$editing=null;
if($editId>0){$q=$db->prepare("SELECT * FROM bk_master_catalogues WHERE id=? AND user_id=? AND business_id=? AND master_type='group' LIMIT 1");$q->bind_param('iii',$editId,$uid,$businessId);$q->execute();$editing=$q->get_result()->fetch_assoc();$q->close();if(!$editing){$editId=0;$error='Group record was not found in this business.';}}

if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $id=(int)($_POST['id']??0);$name=trim((string)($_POST['name']??''));$parent=trim((string)($_POST['group_under']??''));
 if($name==='')$error='Group Name is required.';
 elseif(mb_strlen($name)>180)$error='Group Name is too long.';
 elseif(in_array(mb_strtolower($name),$systemGroupNames,true))$error='This is a built-in Group Name and cannot be created again.';
 elseif($parent===''||!in_array($parent,$groupOptions,true))$error='Select a valid Group Under.';
 elseif(mb_strtolower($parent)===mb_strtolower($name))$error='A group cannot be placed under itself.';
 if($error===''){
  $q=$db->prepare("SELECT id FROM bk_master_catalogues WHERE user_id=? AND business_id=? AND master_type='group' AND LOWER(TRIM(name))=LOWER(TRIM(?)) AND id<>? LIMIT 1");
  $q->bind_param('iisi',$uid,$businessId,$name,$id);$q->execute();$duplicate=(bool)$q->get_result()->fetch_assoc();$q->close();
  if($duplicate)$error='This Group Name already exists.';
 }
 if($error===''&&$id>0){
  $q=$db->prepare("SELECT id FROM bk_master_catalogues WHERE id=? AND user_id=? AND business_id=? AND master_type='group' LIMIT 1");
  $q->bind_param('iii',$id,$uid,$businessId);$q->execute();$valid=(bool)$q->get_result()->fetch_assoc();$q->close();
  if(!$valid)$error='Group record is not available in this business.';
 }
 if($error===''&&$id>0){
  /* Prevent parent loops by walking the selected custom group's ancestors. */
  $parents=[];foreach($customGroups as $g)$parents[(string)$g['name']]=(string)$g['parent_group'];
  $walk=$parent;$seen=[];$cycle=false;
  while(isset($parents[$walk])&&$parents[$walk]!==''&&!isset($seen[$walk])){if(mb_strtolower($walk)===mb_strtolower($name)){$cycle=true;break;}$seen[$walk]=true;$walk=$parents[$walk];}
  if($cycle||mb_strtolower($walk)===mb_strtolower($name))$error='This Group Under selection would create a circular group structure.';
 }
 if($error===''){
  $code=(string)($editing['code']??'');
  if($code==='')$code='GRP-'.strtoupper(bin2hex(random_bytes(6)));
  if($id>0){
   $q=$db->prepare("UPDATE bk_master_catalogues SET name=?,code=?,value_text=?,group_under=?,updated_at=NOW(),is_active=1 WHERE id=? AND user_id=? AND business_id=? AND master_type='group'");
   if(!$q)$error='Group update could not be prepared: '.$db->error;
   else{$q->bind_param('ssssiii',$name,$code,$parent,$parent,$id,$uid,$businessId);if(!$q->execute())$error='Group update failed: '.$q->error;$q->close();}
  }else{
   $q=$db->prepare("INSERT INTO bk_master_catalogues(user_id,business_id,master_type,name,code,value_text,group_under,is_active) VALUES(?,?,'group',?,?,?,?,1)");
   if(!$q)$error='Group save could not be prepared: '.$db->error;
   else{$q->bind_param('iissss',$uid,$businessId,$name,$code,$parent,$parent);if(!$q->execute())$error='Group save failed: '.$q->error;$q->close();}
  }
  if($error===''){if((string)($_POST['save_mode']??'close')==='stay')bk_redirect('/groups.php?business_id='.$businessId.'&add=1&saved=1');bk_redirect('/groups.php?business_id='.$businessId.'&saved=1');}
 }
}

$show=isset($_GET['add'])||$editId>0||($error!==''&&$_SERVER['REQUEST_METHOD']==='POST');
$q=$db->prepare("SELECT id,name,code,COALESCE(group_under,value_text,'') AS parent_group FROM bk_master_catalogues WHERE user_id=? AND business_id=? AND master_type='group' ORDER BY name,id");
$q->bind_param('ii',$uid,$businessId);$q->execute();$rs=$q->get_result();$rows=[];while($r=$rs->fetch_assoc())$rows[]=$r;$q->close();
$value=static function(string $key,$fallback='')use($editing):string{if(array_key_exists($key,$_POST))return(string)($_POST[$key]??'');if($editing!==null&&array_key_exists($key,$editing))return(string)($editing[$key]??'');return(string)$fallback;};
$showSelection=isset($_GET['select']);
?>
<!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php';?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Groups | BillKendra</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"><link rel="stylesheet" href="/assets/css/responsive.css?v=3">
<style>
*{box-sizing:border-box}html,body{min-height:100%;margin:0;background:#dceef7;color:#111;font:12px Tahoma,"Segoe UI",Arial,sans-serif}body{display:flex;flex-direction:column}
.top{height:58px;flex:0 0 58px;display:flex;align-items:center;padding:0 22px;background:#cfe7f4;border-bottom:1px solid #9fc5da}.logo{font-size:19px;font-weight:800;color:#111;text-decoration:none}.logo b{color:#176b4b}.right{margin-left:auto}.right a{color:#111;text-decoration:none}
.wrap{flex:1 0 auto;width:100%;padding:18px 20px;background:#dceef7}.head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px 15px;margin-bottom:14px;background:linear-gradient(#fafdff,#d8ebf6);border:1px solid #9fc5da}.head h1{margin:0;color:#102b3b;font:700 23px Tahoma,Arial}
.scope{display:flex;align-items:center;gap:9px;flex-wrap:wrap}.scope label{font-weight:700}.scope select{min-width:220px;height:34px;padding:4px 8px;border:1px solid #8fb6ca;background:#fff;font:12px Tahoma,Arial}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:35px;padding:7px 12px;border:1px solid #8fb9d1;background:linear-gradient(#f8fbff,#d8e9f8);color:#153b5e;font:700 12px Tahoma,Arial;text-decoration:none;cursor:pointer}
.notice,.error{padding:9px 12px;margin:0 0 10px;border:1px solid #9fc5da;background:#eaf5fb;color:#17384a}.error{border-color:#d99a92;background:#fff0ee;color:#8a2921}
.panel{width:100%;padding:12px;background:#f7fbfe;border:1px solid #9fc5da}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:600px}th,td{text-align:left;padding:9px;border-bottom:1px solid #d8e8f1;font-size:12px}th{background:#dceef7;color:#17384a}
.row-action{display:inline-flex;align-items:center;gap:5px;min-height:30px;padding:5px 8px;border:1px solid #a8c7d9;background:#eaf5fb;color:#111;font:700 11px Tahoma,Arial;text-decoration:none;cursor:pointer}.empty{text-align:center;padding:34px;color:#536a78}
/* COMPANY menu and all nested flyouts must remain above Group Creation. */
.top{position:relative!important;z-index:6000!important;flex-shrink:0}
.bk-main-nav{position:relative!important;z-index:5000!important;overflow:visible!important}
.bk-main-nav>.bk-nav-group{position:relative;z-index:5001}
.bk-main-nav .bk-submenu{z-index:5100!important;overflow:visible!important}
.bk-main-nav .bk-nav-nested>.bk-submenu{z-index:5200!important}
.form-screen{display:none}body.group-entry-active{overflow:hidden!important}body.group-entry-active .form-screen{position:fixed;inset:88px var(--bk-qb-rail,194px) 28px 0!important;z-index:80!important;display:block!important;overflow:hidden!important;padding:8px!important;background:#898989!important}
.group-window{position:absolute;left:8px;top:8px;display:flex;flex-direction:column;width:470px;height:315px;min-width:390px;min-height:270px;max-width:calc(100% - 16px);max-height:calc(100% - 16px);overflow:hidden;background:#c1dcf8;border:1px solid #547fa6;box-shadow:2px 4px 12px #1115}
.g-titlebar{height:40px;min-height:40px;display:flex;align-items:center;justify-content:space-between;padding:0 9px;background:linear-gradient(#7db9ec,#3c8ed1 50%,#1768b1);border-bottom:1px solid #145b9a;color:#fff;font:700 16px Tahoma,Arial;cursor:move;user-select:none;touch-action:none}.g-titlebar a{display:flex;align-items:center;justify-content:center;width:25px;height:25px;color:#fff;text-decoration:none}
.g-form{display:flex;flex:1;min-height:0;flex-direction:column;margin:0}.g-workspace{display:grid;grid-template-columns:minmax(0,1fr) 78px;gap:5px;flex:1;min-height:0;padding:6px}
.g-main{display:flex;flex-direction:column;min-width:0;min-height:0;border:1px solid #8daecf;background:#c7dffc}.g-caption{height:28px;min-height:28px;padding:7px 8px;background:#d7e9fb;border-bottom:1px solid #91b1d0;color:#173e61;font-weight:700}
.g-fields{flex:1;min-height:0;padding:18px 12px;background:#c4dcfa}.g-row{display:grid;grid-template-columns:105px minmax(0,1fr);align-items:center;gap:6px;margin:7px 2px}.g-row label{color:#173753;font:11px Tahoma,Arial}
.g-row input,.g-row select{width:100%;min-width:0;height:25px;padding:3px 6px;border:1px solid #83a6c9;background:#fff;color:#111;font:12px Tahoma,Arial}
.g-side-actions{display:flex;flex-direction:column;gap:4px}.g-side-actions button{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;width:100%;height:58px;padding:4px 2px;border:1px solid #8ba9c4;background:linear-gradient(#f7fbff,#d5e6f7);color:#133e65;font:10px Tahoma,Arial;cursor:pointer}.g-side-actions i{font-size:22px;line-height:1;color:#1665a5!important}.g-side-actions small{position:absolute;top:2px;left:4px;color:#9b2929;font:700 9px Tahoma,Arial}
.g-bottom{height:67px;min-height:67px;display:flex;justify-content:flex-end;align-items:center;gap:5px;margin:0 5px;padding:4px 7px;border-top:1px solid #85a8c9;background:#c4dcfa}
.g-bottom button,.g-bottom a{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;min-width:80px;height:58px;padding:4px;border:1px solid #8ba9c4;background:linear-gradient(#f8fbff,#d8e9f8);color:#153b5e;text-decoration:none;font:10px Tahoma,Arial;cursor:pointer}.g-bottom i{font-size:21px;line-height:1;color:#155f9c!important}.g-bottom small{position:absolute;top:2px;left:4px;color:#a22c2c;font:700 9px Tahoma,Arial}
.g-modal-backdrop{position:fixed;inset:0;z-index:12500;background:#0005}.g-modal{position:fixed;z-index:12501;top:105px;left:35px;width:430px;height:405px;max-width:calc(100vw - 20px);background:#c6dcf8;border:1px solid #668fb5;box-shadow:2px 4px 10px #0005;font:12px Tahoma,Arial}.g-modal[hidden],.g-modal-backdrop[hidden]{display:none!important}
.g-modal-title{height:40px;display:flex;align-items:center;justify-content:space-between;padding:0 7px;background:linear-gradient(#87c4f0,#176eb6);color:#fff;font-size:17px;font-weight:700}.g-modal-title button{border:0;background:transparent;color:#fff;font-size:20px;cursor:pointer}.g-modal-body{padding:12px 13px}
.g-search{height:28px;width:100%;margin-bottom:2px;padding:2px 5px;border:1px solid #91afd0;font:12px Tahoma,Arial}.g-select-grid{height:320px;overflow:auto;background:#fff;border:1px solid #9ab3d0}.g-select-grid table{width:100%;min-width:0;border-collapse:collapse;font:12px Tahoma,Arial}
.g-select-grid th{height:27px;position:sticky;top:0;background:#d4e5f8;border:1px solid #9db5d0;font-weight:400}.g-select-grid td{height:25px;padding:3px 7px;border:1px solid #e0e8ef}.g-select-grid tbody tr{cursor:pointer}.g-select-grid tbody tr:hover{background:#fff1c8}
@media(max-width:820px){body.group-entry-active .form-screen{inset:0!important;z-index:10000!important;padding:0!important;background:#898989!important}.group-window{position:relative!important;left:auto!important;top:auto!important;width:100%!important;height:100dvh!important;max-height:100dvh!important;min-width:0!important;min-height:0!important;border:0!important}.g-titlebar{height:48px;min-height:48px;padding:0 12px}.g-workspace{grid-template-columns:minmax(0,1fr);grid-template-rows:minmax(0,1fr) auto;gap:4px;padding:4px}.g-side-actions{flex-direction:row;overflow-x:auto}.g-side-actions button{flex:0 0 72px;height:54px}.g-fields{padding:12px}.g-row{grid-template-columns:1fr;gap:4px}.g-row input,.g-row select{height:38px;min-height:38px;font-size:14px;padding:6px 8px}.g-bottom{height:66px;min-height:66px;gap:4px;margin:0;padding:3px}.g-bottom button,.g-bottom a{flex:1;min-width:0;height:57px}.g-modal{top:8px;left:8px;width:calc(100vw - 16px);height:calc(100dvh - 16px);max-width:none;overflow:auto}.g-select-grid{height:calc(100dvh - 145px)}}
</style></head><body class="<?=$show?'group-entry-active':''?>">
<header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></span></header>
<?php require __DIR__.'/includes/main-nav.php'; ?>
<style id="bk-groups-header-visibility-fix">
/* Keep the account header in its own fixed layer above every menu and form. */
html body > header.top{
 position:fixed!important;top:0!important;left:0!important;right:0!important;
 width:100%!important;height:58px!important;min-height:58px!important;
 z-index:100000!important;display:flex!important;visibility:visible!important;
 opacity:1!important;transform:none!important;
}
html body > #bk-main-nav{
 position:fixed!important;top:58px!important;left:0!important;right:0!important;
 width:100%!important;min-height:46px!important;height:46px!important;
 z-index:99999!important;visibility:visible!important;overflow:visible!important;
}
html body{padding-top:104px!important}
html body .form-screen{z-index:80!important}
@media(max-width:820px){
 html body > header.top{position:relative!important;top:auto!important;z-index:100000!important}
 html body > #bk-main-nav{position:relative!important;top:auto!important;z-index:99999!important}
 html body{padding-top:0!important}
}
</style>
<main class="wrap">
 <div class="head"><h1>Groups</h1><div class="scope"><form method="get"><label for="groupBusiness">Business</label><select id="groupBusiness" name="business_id" onchange="this.form.submit()"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></form><span><?=count($rows)?> Groups</span><a class="btn" href="/groups.php?add=1&amp;business_id=<?=$businessId?>"><i class="bi bi-plus-lg"></i>Create Group</a></div></div>
 <?php if($notice!==''):?><div class="notice"><?=bk_e($notice)?></div><?php endif;?><?php if($error!==''&&!$show):?><div class="error"><?=bk_e($error)?></div><?php endif;?>
 <section class="panel"><?php if(!$rows):?><div class="empty">No Groups found. Use Create Group to add the first one.</div><?php else:?><div class="tablewrap"><table><thead><tr><th>Group Name</th><th>Group Under</th><th>Actions</th></tr></thead><tbody>
 <?php foreach($rows as $row):?><tr><td><strong><?=bk_e($row['name'])?></strong></td><td><?=bk_e($row['parent_group'])?></td><td><a class="row-action" href="/groups.php?business_id=<?=$businessId?>&amp;edit=<?=(int)$row['id']?>"><i class="bi bi-pencil"></i>Edit</a></td></tr><?php endforeach;?>
 </tbody></table></div><?php endif;?></section>
</main>
<?php if($show):?><div class="form-screen"><section class="group-window" id="groupWindow" role="dialog" aria-label="Group Creation">
 <div class="g-titlebar" id="groupTitle"><strong>Group Creation</strong><a href="/groups.php?business_id=<?=$businessId?>" aria-label="Close" title="Close"><i class="bi bi-x-lg"></i></a></div>
 <form method="post" id="groupForm" class="g-form" autocomplete="off">
  <input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>"><input type="hidden" name="business_id" value="<?=$businessId?>">
  <?php if($error!==''):?><div class="error" style="margin:5px 7px"><?=bk_e($error)?></div><?php endif;?>
  <div class="g-workspace"><div class="g-main"><div class="g-caption">Group Details</div><div class="g-fields">
   <div class="g-row"><label for="groupName">Group Name</label><input id="groupName" name="name" maxlength="180" required value="<?=bk_e($value('name'))?>"></div>
   <div class="g-row"><label for="groupUnder">Group Under</label><select id="groupUnder" name="group_under" required><option value=""></option><?php foreach($parentOptions as $option):?><option value="<?=bk_e($option['value'])?>" <?=$value('group_under')===$option['value']?'selected':''?>><?=bk_e($option['name'])?><?=((string)$option['parent']!==''?' — '.bk_e((string)$option['parent']):'')?></option><?php endforeach;?></select></div>
  </div></div>
  <aside class="g-side-actions"><button type="button" id="groupEdit"><small>F2</small><i class="bi bi-pencil-fill"></i><span>Edit</span></button></aside>
  </div>
  <div class="g-bottom"><button type="submit" name="save_mode" value="stay" id="groupSave"><small>F10</small><i class="bi bi-floppy-fill"></i><span>Save</span></button><a href="/groups.php?business_id=<?=$businessId?>"><i class="bi bi-door-open-fill"></i><span>Close</span></a></div>
 </form>
</section></div><?php endif;?>

<div class="g-modal-backdrop" id="groupSelectionBackdrop" <?=($showSelection?'':'hidden')?>></div>
<section class="g-modal" id="groupSelection" aria-label="Group Selection" <?=($showSelection?'':'hidden')?>>
 <div class="g-modal-title"><span>Group Selection</span><button type="button" data-group-close>×</button></div>
 <div class="g-modal-body"><input type="search" id="groupSearch" class="g-search" aria-label="Search Group" autocomplete="off"><div class="g-select-grid"><table><thead><tr><th>Group Name</th><th>Parent Group</th></tr></thead><tbody id="groupSelectionRows">
 <?php foreach($rows as $row):?><tr data-search="<?=bk_e(mb_strtolower((string)$row['name'].' '.(string)$row['parent_group']))?>" data-href="/groups.php?business_id=<?=$businessId?>&amp;edit=<?=(int)$row['id']?>"><td><?=bk_e($row['name'])?></td><td><?=bk_e($row['parent_group'])?></td></tr><?php endforeach;?>
 </tbody></table><?php if(!$rows):?><div class="empty">No Groups found.</div><?php endif;?></div></div>
</section>
<script>
(function(){
 const form=document.getElementById('groupForm'),selection=document.getElementById('groupSelection'),backdrop=document.getElementById('groupSelectionBackdrop'),search=document.getElementById('groupSearch'),rows=[...document.querySelectorAll('#groupSelectionRows tr')];
 function openSelection(){selection.hidden=false;backdrop.hidden=false;search?.focus();}
 function closeSelection(){selection.hidden=true;backdrop.hidden=true;}
 document.querySelector('[data-group-close]')?.addEventListener('click',closeSelection);
 if(<?=json_encode($showSelection)?>)openSelection();
 search?.addEventListener('input',()=>{const term=search.value.toLowerCase();rows.forEach(row=>row.hidden=!row.dataset.search.includes(term));});
 rows.forEach(row=>row.addEventListener('click',()=>{rows.forEach(item=>item.style.background='');row.style.background='#ffe5a0';}));
 rows.forEach(row=>row.addEventListener('dblclick',()=>location.href=row.dataset.href));
 // Desktop Group Creation MDI window drag/resize.
 const win=document.getElementById('groupWindow'),title=document.getElementById('groupTitle');
 if(win&&title&&window.matchMedia('(min-width:821px)').matches){
  let mode='',sx=0,sy=0,left=0,top=0,width=0,height=0;
  title.addEventListener('pointerdown',e=>{
   if(e.target.closest('a,button,input,select'))return;
   const r=win.getBoundingClientRect(),p=win.parentElement.getBoundingClientRect();
   mode='move';sx=e.clientX;sy=e.clientY;left=r.left-p.left;top=r.top-p.top;
   title.setPointerCapture(e.pointerId);e.preventDefault();
  });
  title.addEventListener('pointermove',e=>{
   if(mode!=='move')return;
   const p=win.parentElement.getBoundingClientRect();
   win.style.left=Math.max(0,Math.min(Math.max(0,p.width-win.offsetWidth),left+e.clientX-sx))+'px';
   win.style.top=Math.max(0,Math.min(Math.max(0,p.height-win.offsetHeight),top+e.clientY-sy))+'px';
  });
  title.addEventListener('pointerup',()=>mode='');title.addEventListener('pointercancel',()=>mode='');
  ['n','s','e','w','ne','nw','se','sw'].forEach(dir=>{
   const h=document.createElement('div');h.className='g-resize '+dir;h.setAttribute('aria-hidden','true');win.appendChild(h);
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
    const r=win.getBoundingClientRect(),p=win.parentElement.getBoundingClientRect();
    mode=dir;sx=e.clientX;sy=e.clientY;left=r.left-p.left;top=r.top-p.top;width=r.width;height=r.height;
    h.setPointerCapture(e.pointerId);e.preventDefault();e.stopPropagation();
   });
   h.addEventListener('pointermove',e=>{
    if(mode!==dir)return;
    const dx=e.clientX-sx,dy=e.clientY-sy,p=win.parentElement.getBoundingClientRect();
    let nw=width,nh=height,nl=left,nt=top;
    if(dir.includes('e'))nw=Math.min(p.width-left,Math.max(390,width+dx));
    if(dir.includes('s'))nh=Math.min(p.height-top,Math.max(270,height+dy));
    if(dir.includes('w')){nw=Math.min(width+left,Math.max(390,width-dx));nl=left+width-nw;}
    if(dir.includes('n')){nh=Math.min(height+top,Math.max(270,height-dy));nt=top+height-nh;}
    win.style.width=nw+'px';win.style.height=nh+'px';win.style.left=nl+'px';win.style.top=nt+'px';
   });
   h.addEventListener('pointerup',()=>mode='');h.addEventListener('pointercancel',()=>mode='');
  });
 }
 if(!form)return;
 document.getElementById('groupEdit')?.addEventListener('click',openSelection);
 document.addEventListener('keydown',event=>{if(event.altKey||event.ctrlKey||event.metaKey)return;if(event.key==='F10'){event.preventDefault();form.requestSubmit(document.getElementById('groupSave'));}else if(event.key==='F2'){event.preventDefault();openSelection();}else if(event.key==='Escape'&&selection&&!selection.hidden){closeSelection();}else if(event.key==='Enter'&&selection&&!selection.hidden&&event.target===search){const visible=rows.filter(row=>!row.hidden);if(visible.length)location.href=visible[0].dataset.href;}});
})();
</script>
<script src="/includes/analytics.js" defer></script><script src="/assets/js/mobile-nav.js?v=1" defer></script><script src="/assets/js/mobile-cards.js?v=1" defer></script>
</body></html>
