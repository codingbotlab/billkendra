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

/* Eye-friendly Sky Green refresh for Branch Master */
:root{color-scheme:light}
html,body{background:#eaf7f5!important;color:#183b38!important}
body{font-size:15px!important;line-height:1.55!important}
.top{background:#176b63!important;min-height:62px;height:auto}
.logo{font-size:21px}
.wrap{padding:26px clamp(14px,2.5vw,34px)!important;max-width:1600px;margin:0 auto}
.head{gap:16px;align-items:center;flex-wrap:wrap;margin-bottom:22px}
.head h1{font-size:26px!important;line-height:1.25;color:#174c46!important}
.muted{color:#405f5a!important;font-size:14px!important}
.panel{background:#fff!important;border:1px solid #c5e1da!important;border-radius:12px!important;padding:22px!important;box-shadow:0 5px 18px rgba(24,75,68,.07)!important}
table{min-width:900px}
th,td{font-size:14px!important;padding:14px 12px!important;line-height:1.45}
th{background:#e5f5f1!important;color:#244f49!important;font-weight:750}
td{color:#24433f}
td strong{font-size:15px!important;color:#173f39}
tbody tr:nth-child(even){background:#f5fbf9}
tbody tr:hover{background:#eaf7f3}
.btn{font-size:14px!important;min-height:42px;padding:10px 16px!important;border-radius:8px!important}
.primary{background:#14796e!important;color:#fff!important}
.secondary{background:#edf7f4!important;color:#244f49!important;border:1px solid #c5e1da!important}
.select{font-size:15px!important;min-height:46px!important;padding:10px 14px!important;border:1px solid #a9cec5!important;border-radius:8px!important;color:#183b38!important;background:#fff!important}
.picker label{font-size:14px!important;color:#244f49!important}
.alert{font-size:14px!important;padding:13px 15px!important;border:1px solid #b9dfc7}
.alert.err{border-color:#e6b8b2;color:#8a2d25}
.empty{font-size:16px!important;color:#405f5a!important;padding:44px 18px}
.form-screen{inset:105px 0 0!important;background:#eaf7f5!important;padding:24px clamp(12px,3vw,38px)!important}
.form-screen>div:first-child{max-width:1180px;margin-left:auto;margin-right:auto}
.form-screen>section.panel{max-width:1180px;margin:0 auto;min-height:0!important;padding:28px!important}
.form-screen h2{font-size:24px!important;color:#174c46!important}
.form-grid{gap:8px 22px!important}
.field{margin-bottom:18px!important}
.field label{font-size:15px!important;color:#244f49!important;font-weight:750!important;margin-bottom:8px!important}
.field input,.field select,.field textarea{font:16px system-ui,Arial!important;color:#183b38!important;background:#fff!important;border:1px solid #a9cec5!important;border-radius:8px!important;min-height:48px!important;padding:12px 14px!important;width:100%}
.field textarea{min-height:110px!important}
.field input:focus,.field select:focus,.field textarea:focus,.select:focus{border-color:#14796e!important;box-shadow:0 0 0 3px rgba(20,121,110,.16)!important;outline:0}
.actions{gap:12px;padding-top:8px}
a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible{outline:3px solid #087e72!important;outline-offset:3px}
@media(max-width:750px){
 .wrap{padding:17px 12px!important}
 .head{align-items:flex-start}
 .head>div:last-child{width:100%;display:flex;flex-direction:column;align-items:stretch!important}
 .head h1{font-size:23px!important}
 .panel{padding:14px!important}
 .form-screen{inset:100px 0 0!important;padding:10px!important}
 .form-screen>section.panel{padding:16px!important}
 .form-grid{grid-template-columns:1fr!important}
 .span2{grid-column:auto!important}
 .actions{flex-wrap:wrap}
 .actions .btn{flex:1 1 130px;text-align:center}
 .tablewrap{border-radius:8px}
 .picker{width:100%;align-items:stretch;flex-direction:column}
 .select{width:100%;min-width:0}
}
@media(min-width:751px) and (max-width:1050px){.form-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(prefers-reduced-motion:reduce){*{transition:none!important;scroll-behavior:auto!important}}
@media print{html,body{background:#fff!important}.top,.bk-main-nav,.nav,.form-screen{display:none!important}.wrap{padding:0!important}.panel{box-shadow:none!important;border:0!important}}


/* Branch Master — separate C#-style window with dark Sky Green form */
body .form-screen{
 position:fixed!important;inset:0!important;z-index:9999!important;
 display:flex!important;flex-direction:column!important;align-items:center!important;
 justify-content:center!important;gap:0!important;padding:28px 18px!important;
 min-height:100vh!important;height:100vh!important;overflow:auto!important;
 background:rgba(12,31,24,.72)!important;backdrop-filter:blur(2px)!important;
}
body .form-screen>div:first-child{
 width:min(920px,100%)!important;max-width:920px!important;min-height:54px!important;
 margin:0!important;padding:11px 14px!important;flex:0 0 auto!important;
 display:flex!important;align-items:center!important;justify-content:space-between!important;gap:12px!important;
 background:linear-gradient(180deg,#34785e 0%,#1d4937 100%)!important;
 border:1px solid #638b73!important;border-bottom:1px solid #638b73!important;
 border-radius:5px 5px 0 0!important;box-shadow:0 14px 36px rgba(0,0,0,.28)!important;
}
body .form-screen>div:first-child h2{margin:0 0 2px!important;color:#fff!important;font:600 18px "Segoe UI",Tahoma,Arial,sans-serif!important}
body .form-screen>div:first-child .muted{color:#e0f0e6!important;font:12px "Segoe UI",Tahoma,Arial,sans-serif!important}
body .form-screen>div:first-child .btn{min-height:30px!important;padding:5px 12px!important;background:linear-gradient(#f7fbf8,#dcebe2)!important;border:1px solid #9bb9a8!important;color:#244b3a!important}
body .form-screen>section.panel{
 width:min(920px,100%)!important;max-width:920px!important;
 max-height:calc(100vh - 112px)!important;min-height:0!important;
 margin:0!important;padding:20px 22px!important;overflow:auto!important;
 background:linear-gradient(145deg,#285b45 0%,#1d4937 55%,#173d2d 100%)!important;
 border:1px solid #638b73!important;border-top:0!important;border-radius:0 0 5px 5px!important;
 box-shadow:0 14px 36px rgba(0,0,0,.28)!important;color:#f4fbf6!important;
}
body .form-screen .field label{color:#f1faf4!important}
body .form-screen .field input,
body .form-screen .field select,
body .form-screen .field textarea{
 min-height:37px!important;padding:7px 9px!important;
 font:14px "Segoe UI",Tahoma,Arial,sans-serif!important;
 background:#f8fcf9!important;border:1px solid #8eb69a!important;color:#183b2d!important;
}
body .form-screen .field textarea{min-height:76px!important}
body .form-screen .field input:focus,
body .form-screen .field select:focus,
body .form-screen .field textarea:focus{outline:2px solid #76bd91!important;outline-offset:1px!important}
body .form-screen .actions{align-items:center!important;padding:5px 0 2px!important}
body .form-screen .actions .secondary{background:linear-gradient(#f7fbf8,#dcebe2)!important;border:1px solid #9bb9a8!important;color:#244b3a!important}
@media(max-width:650px){
 body .form-screen{padding:10px!important;justify-content:center!important}
 body .form-screen>div:first-child,body .form-screen>section.panel{width:100%!important;max-width:100%!important}
 body .form-screen>section.panel{max-height:calc(100vh - 82px)!important;padding:14px!important}
 body .form-screen .form-grid{grid-template-columns:1fr!important}
 body .form-screen .span2{grid-column:auto!important}
 body .form-screen .actions{flex-wrap:wrap!important}
}


/* Branch Master page canvas — match the dark Sky Green form window */
html,html body,body{
 background:#173d2d!important;
 background-image:linear-gradient(145deg,#315b49 0%,#244a3a 48%,#173d2d 100%)!important;
 background-attachment:fixed!important;
 color:#f3faf5!important;
}
body .wrap,body main.wrap{background:transparent!important}
body .head{
 background:linear-gradient(180deg,#34785e 0%,#245d49 100%)!important;
 border:1px solid #638b73!important;
 box-shadow:0 2px 8px rgba(0,0,0,.2)!important;
}
body .head h1,body .head .muted{color:#fff!important}
body .head .picker label{color:#f1faf4!important}
body .panel:not(.form-screen .panel){
 background:#f8fcf9!important;color:#183b2d!important;
 border:1px solid #91b5a2!important;
 box-shadow:0 3px 10px rgba(0,0,0,.2)!important;
}
body .panel:not(.form-screen .panel) th{
 background:linear-gradient(180deg,#e1f0e8,#cfe5d9)!important;color:#214b3a!important;
}
body .panel:not(.form-screen .panel) td{color:#263c35!important}
body .panel:not(.form-screen .panel) tbody tr:nth-child(even) td{background:#f0f7f3!important}
body .panel:not(.form-screen .panel) tbody tr:hover td{background:#dcefe4!important}
body .panel:not(.form-screen .panel) .empty{color:#405f5a!important}


/* Branch Master — classic C# desktop page, full viewport height */
html,body{min-height:100vh!important;height:100%!important}
body{min-height:100vh!important;display:flex!important;flex-direction:column!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important}
body>.top{flex:0 0 58px!important}
body>main.wrap{
 flex:1 0 auto!important;width:100%!important;max-width:none!important;
 min-height:calc(100vh - 101px)!important;margin:0!important;
 display:flex!important;flex-direction:column!important;
}
body>main.wrap>section.panel{flex:0 0 auto!important;min-height:0!important;height:auto!important;align-self:stretch!important}
body .head{
 background:linear-gradient(#34785e,#245d49)!important;
 border:1px solid #638b73!important;border-bottom-color:#174b39!important;
 padding:13px 15px!important;border-radius:3px!important;
 box-shadow:inset 0 1px rgba(255,255,255,.18),0 1px 3px rgba(0,0,0,.2)!important;
}
body .head h1{font:600 21px "Segoe UI",Tahoma,Arial,sans-serif!important;color:#fff!important}
body .head .muted{font:12px "Segoe UI",Tahoma,Arial,sans-serif!important;color:#e0f0e6!important}
body .panel:not(.form-screen .panel){
 border:1px solid #8ca99a!important;border-radius:3px!important;
 background:#f5faf7!important;padding:12px!important;
 box-shadow:inset 0 1px #fff,0 1px 3px rgba(0,0,0,.18)!important;
}
body .panel:not(.form-screen .panel) .tablewrap{border:1px solid #a8beb2!important;background:#fff!important}
body .panel:not(.form-screen .panel) table{border-collapse:separate!important;border-spacing:0!important}
body .panel:not(.form-screen .panel) th{
 background:linear-gradient(#f4f8f6,#dce9e4)!important;
 color:#294d43!important;border-right:1px solid #c4d2cc!important;
 border-bottom:1px solid #aabdb4!important;
 font:600 13px "Segoe UI",Tahoma,Arial,sans-serif!important;padding:9px 10px!important;
}
body .panel:not(.form-screen .panel) td{
 background:#fff!important;color:#263c35!important;
 border-right:1px solid #edf1ef!important;border-bottom:1px solid #dce5e1!important;
 font:13px "Segoe UI",Tahoma,Arial,sans-serif!important;padding:9px 10px!important;
}
body .panel:not(.form-screen .panel) tbody tr:nth-child(even) td{background:#f1f7f4!important}
body .panel:not(.form-screen .panel) tbody tr:hover td{background:#e2f1e9!important}
body .picker .select{font:13px "Segoe UI",Tahoma,Arial,sans-serif!important;border:1px solid #9eafa8!important;border-radius:2px!important;min-height:34px!important}
body .btn{font:600 13px "Segoe UI",Tahoma,Arial,sans-serif!important;border-radius:3px!important;min-height:34px!important;padding:7px 13px!important;box-shadow:inset 0 1px rgba(255,255,255,.6),0 1px 1px rgba(0,0,0,.12)!important}
body .primary{background:linear-gradient(#268b76,#176b59)!important;border:1px solid #145847!important;color:#fff!important}
body .secondary{background:linear-gradient(#fff,#e7efeb)!important;border:1px solid #aabdb4!important;color:#294b40!important}
@media(max-width:750px){
 body{display:block!important;min-height:100vh!important}
 body>main.wrap{min-height:calc(100vh - 58px)!important;display:block!important}
 body>main.wrap>section.panel{min-height:0!important;height:auto!important;flex:0 0 auto!important}
}


/* Branch Master: match Business Master Sky Blue full-screen form and larger typography */
html,body,body .wrap,body main.wrap{
 background:#dceef7!important;background-image:none!important;color:#000!important;
}
body .head,body .panel:not(.form-screen .panel),body .tablewrap{
 background:#eaf5fb!important;border-color:#9fc5da!important;color:#000!important;
}
body .head h1,body .head .muted,body .panel:not(.form-screen .panel) *{color:#000!important}
body .head{border:1px solid #9fc5da!important;box-shadow:0 2px 7px rgba(30,75,100,.10)!important}
body .top{background:#cfe7f4!important;border-color:#9fc5da!important}
body .top .logo,body .top .right a{color:#000!important}
body .nav,body .nav .submenu{background:#cfe7f4!important;border-color:#9fc5da!important}
body .nav>a,body .nav>.menu-group>.menu-parent,body .nav .submenu a,body .nav i{color:#000!important}
body .nav>a:hover,body .nav>.menu-group>.menu-parent:hover,body .nav .submenu a:hover{background:#b9dced!important;color:#000!important}
body .panel:not(.form-screen .panel) thead th{background:#c5e2f1!important;color:#000!important;border-color:#9fc5da!important}
body .panel:not(.form-screen .panel) tbody tr td{background:#eaf5fb!important;color:#000!important}
body .panel:not(.form-screen .panel) tbody tr:nth-child(even) td{background:#dceef8!important}
body .panel:not(.form-screen .panel) tbody tr:hover td{background:#cfe7f4!important}
body .panel:not(.form-screen .panel) .select{background:#f5fbff!important;color:#000!important;border-color:#9fc5da!important}
body .btn,body .panel .btn{font-size:16px!important;min-height:42px!important;padding:9px 15px!important}
body .head h1{font-size:25px!important}
body .picker label,body .muted{font-size:15px!important}
body .select{font-size:16px!important;min-height:48px!important;padding:11px 14px!important}
body .panel:not(.form-screen .panel) th{font-size:17px!important;padding:13px 12px!important;line-height:1.5!important}
body .panel:not(.form-screen .panel) td{font-size:17px!important;padding:13px 12px!important;line-height:1.55!important;vertical-align:middle!important}
body .panel:not(.form-screen .panel) td strong{font-size:18px!important}
body .form-screen{
 position:fixed!important;inset:0!important;width:100vw!important;height:100dvh!important;
 min-height:100dvh!important;padding:0!important;gap:0!important;align-items:stretch!important;
 justify-content:flex-start!important;overflow:auto!important;background:#dceef7!important;
 backdrop-filter:none!important;z-index:9999!important;
}
body .form-screen>div:first-child{
 width:100%!important;max-width:none!important;min-height:76px!important;flex:0 0 auto!important;
 margin:0!important;padding:16px 28px!important;border:0!important;
 border-bottom:2px solid #8fb9d1!important;border-radius:0!important;box-shadow:none!important;
 background:#cfe7f4!important;
}
body .form-screen>div:first-child h2{font-size:26px!important;color:#000!important}
body .form-screen>div:first-child .muted{font-size:17px!important;color:#000!important}
body .form-screen>div:first-child .btn{font-size:17px!important;min-height:44px!important;padding:9px 18px!important}
body .form-screen>section.panel{
 width:100%!important;max-width:none!important;max-height:none!important;
 min-height:calc(100dvh - 76px)!important;flex:1 0 auto!important;
 margin:0!important;padding:32px clamp(20px,4vw,64px)!important;overflow:visible!important;
 border:0!important;border-radius:0!important;box-shadow:none!important;background:#eaf5fb!important;color:#000!important;
}
body .form-screen>section.panel *{color:#000!important}
body .form-screen .form-grid{
 width:100%!important;max-width:1500px!important;margin:0 auto!important;
 grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:18px 28px!important;
}
body .form-screen .field{margin-bottom:18px!important}
body .form-screen .field label{font-size:18px!important;font-weight:750!important;margin-bottom:10px!important}
body .form-screen .field input,body .form-screen .field select,body .form-screen .field textarea{
 width:100%!important;min-height:54px!important;padding:13px 16px!important;
 font:18px system-ui,Arial,sans-serif!important;border:1px solid #82b2cc!important;
 border-radius:7px!important;background:#f5fbff!important;color:#000!important;
}
body .form-screen .field textarea{min-height:140px!important}
body .form-screen .actions{gap:14px!important;padding-top:8px!important}
body .form-screen .actions .btn{font-size:18px!important;min-height:50px!important;padding:12px 24px!important}
body .alert,body .alert.err{font-size:16px!important;color:#000!important}
@media(max-width:700px){
 body .form-screen>div:first-child{padding:12px 14px!important;min-height:66px!important}
 body .form-screen>div:first-child h2{font-size:22px!important}
 body .form-screen>section.panel{min-height:calc(100dvh - 66px)!important;padding:20px 14px!important}
 body .form-screen .form-grid{grid-template-columns:1fr!important;gap:4px!important}
 body .form-screen .span2{grid-column:auto!important}
 body .form-screen .field label{font-size:17px!important}
 body .form-screen .field input,body .form-screen .field select,body .form-screen .field textarea{font-size:17px!important;min-height:50px!important}
 body .form-screen .actions{flex-wrap:wrap!important}
 body .form-screen .actions .btn{flex:1 1 140px;text-align:center}
 body .panel:not(.form-screen .panel) th{font-size:16px!important}
 body .panel:not(.form-screen .panel) td{font-size:16px!important;padding:11px 10px!important}
 body .panel:not(.form-screen .panel) td strong{font-size:17px!important}
}
/* Final override: Branch Master primary actions stay Sky Blue */
body a.btn.primary,
body button.btn.primary,
body .form-screen a.btn.primary,
body .form-screen button.btn.primary{
 background:#cfe7f4!important;
 background-color:#cfe7f4!important;
 background-image:none!important;
 border:1px solid #8fb9d1!important;
 color:#000!important;
 box-shadow:inset 0 1px #fff,0 1px 2px rgba(30,75,100,.12)!important;
}
body a.btn.primary:hover,
body button.btn.primary:hover,
body .form-screen a.btn.primary:hover,
body .form-screen button.btn.primary:hover{
 background:#b9dced!important;
 background-color:#b9dced!important;
 background-image:none!important;
 border-color:#7eafc8!important;
 color:#000!important;
}

/* Branch Master row actions — match Business Master Edit/Delete controls */
.row-actions{display:flex;align-items:center;gap:7px;white-space:nowrap}
.row-actions form{display:inline-flex;margin:0}
.row-action{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:30px;padding:6px 10px;border:1px solid #dfe8e0;border-radius:5px;background:#fff;color:#176b4b;font:700 11px Inter,system-ui,Arial;text-decoration:none;cursor:pointer;line-height:1.2}
.row-action:hover{background:#f3f8f3;border-color:#b9d2bf;color:#145c40}
.row-action.edit-action{color:#176b4b;border-color:#dfe8e0;background:#fff}
.row-action.delete-action{color:#a33e35;border-color:#f0d9d6;background:#fff}
.row-action.delete-action:hover{background:#fff3f1;border-color:#e8bdb7;color:#8f3029}
.row-action i{font-size:12px}
body .tablewrap .row-action{font-size:16px!important;min-height:42px!important;padding:8px 12px!important}
@media(max-width:760px){body .tablewrap .row-action{font-size:15px!important;min-height:40px!important;padding:7px 10px!important}}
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