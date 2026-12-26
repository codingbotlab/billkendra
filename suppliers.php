<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login(); $uid=(int)$user['id']; $db=bk_db();
// Supplier records are user-owned; never create shared-looking demo suppliers automatically.
$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name,id');$q->bind_param('i',$uid);$q->execute();$rs=$q->get_result();while($r=$rs->fetch_assoc())$businesses[]=$r;$q->close();
if(!$businesses) bk_redirect('/businesses.php?add=1');
$businessId=(int)($_POST['business_id']??$_GET['business_id']??($_SESSION['bk_business_id']??$businesses[0]['id']));$businessNames=[];foreach($businesses as $b)$businessNames[(int)$b['id']]=$b['business_name'];if(!isset($businessNames[$businessId]))$businessId=(int)$businesses[0]['id'];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name,id');$q->bind_param('ii',$uid,$businessId);$q->execute();$rs=$q->get_result();while($r=$rs->fetch_assoc())$branches[]=$r;$q->close();$branchNames=[];foreach($branches as $b)$branchNames[(int)$b['id']]=$b['branch_name'];
$branchId=(int)($_POST['branch_id']??$_GET['branch_id']??($_SESSION['bk_branch_id']??($branches[0]['id']??0)));if(!isset($branchNames[$branchId]))$branchId=(int)($branches[0]['id']??0);$business=['business_name'=>$businessNames[$businessId]];$branch=['branch_name'=>$branchNames[$branchId]??'No branch available'];
$error='';$notice=isset($_GET['saved'])?'Supplier saved successfully.':(isset($_GET['deleted'])?'Supplier deleted successfully.':'');$editId=(int)($_GET['edit']??0);$editing=null;if($editId&&$branchId){$q=$db->prepare('SELECT * FROM bk_suppliers WHERE id=? AND user_id=? AND business_id=? AND branch_id=?');$q->bind_param('iiii',$editId,$uid,$businessId,$branchId);$q->execute();$editing=$q->get_result()->fetch_assoc();$q->close();if(!$editing)$editId=0;}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $action=(string)($_POST['action']??'save');
 if($action==='delete'){
  $deleteId=(int)($_POST['id']??0);
  $used=0;$check=$db->prepare('SELECT COUNT(*) n FROM bk_purchases WHERE supplier_id=? AND user_id=? AND business_id=? AND branch_id=?');
  if($check){$check->bind_param('iiii',$deleteId,$uid,$businessId,$branchId);$check->execute();$used=(int)($check->get_result()->fetch_assoc()['n']??0);$check->close();}
  if($used){$error='Supplier has purchase history and cannot be deleted. Keep the history and edit supplier details instead.';}
  else{$del=$db->prepare('DELETE FROM bk_suppliers WHERE id=? AND user_id=? AND business_id=? AND branch_id=?');$del->bind_param('iiii',$deleteId,$uid,$businessId,$branchId);if($del->execute()&&$del->affected_rows){$del->close();bk_redirect('/suppliers.php?business_id='.$businessId.'&branch_id='.$branchId.'&deleted=1');}else{$error='Supplier could not be deleted.';$del->close();}}
 } else {
 $businessId=(int)($_POST['business_id']??0);$branchId=(int)($_POST['branch_id']??0);if(!isset($businessNames[$businessId]))$error='Select a valid business.';elseif(!isset($branchNames[$branchId])||!$branchId)$error='Select a branch for the selected business.';else{$ownBranch=$db->prepare('SELECT id FROM bk_branches WHERE id=? AND user_id=? AND business_id=? LIMIT 1');$ownBranch->bind_param('iii',$branchId,$uid,$businessId);$ownBranch->execute();$validBranch=(bool)$ownBranch->get_result()->fetch_assoc();$ownBranch->close();if(!$validBranch)$error='Selected branch does not belong to this user and business.';}
 $id=(int)($_POST['id']??0);$name=trim((string)($_POST['supplier_name']??''));$person=trim((string)($_POST['contact_person']??''));
 $phone=trim((string)($_POST['phone']??''));$email=trim((string)($_POST['email']??''));$gstin=strtoupper(trim((string)($_POST['gstin']??'')));
 $address=trim((string)($_POST['address']??''));$state=trim((string)($_POST['state']??''));$balance=(float)($_POST['opening_balance']??0);
 if(!$error && $name==='')$error='Supplier name is required.';
 elseif(!$error && $email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))$error='Enter a valid email address.';
 elseif(!$error && $gstin!==''&&!preg_match('/^[0-9A-Z]{15}$/',$gstin))$error='GSTIN must contain 15 letters/numbers.';
 elseif(!$error){
  if($id){$q=$db->prepare('UPDATE bk_suppliers SET supplier_name=?,contact_person=?,phone=?,email=?,gstin=?,address=?,state=?,opening_balance=?,updated_at=NOW() WHERE id=? AND user_id=? AND business_id=? AND branch_id=?');$q->bind_param('sssssssdiiii',$name,$person,$phone,$email,$gstin,$address,$state,$balance,$id,$uid,$businessId,$branchId);if(!$q->execute()){$error='Supplier update failed. Please check the selected Business and Branch.';}else{$notice='Supplier updated.';}$q->close();}
  else{$q=$db->prepare('INSERT INTO bk_suppliers (user_id,business_id,branch_id,supplier_name,contact_person,phone,email,gstin,address,state,opening_balance) VALUES (?,?,?,?,?,?,?,?,?,?,?)');$q->bind_param('iiisssssssd',$uid,$businessId,$branchId,$name,$person,$phone,$email,$gstin,$address,$state,$balance);if(!$q->execute()){$error='Supplier could not be saved. Please verify the selected Business and Branch, then try again.';}else{$notice='Supplier added.';}$q->close();}
  if(!$error){$_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;bk_redirect('/suppliers.php?business_id='.$businessId.'&branch_id='.$branchId.'&saved=1');}
 }
 }
}
$show=isset($_GET['add'])||$editId>0||($error!==''&&(string)($_POST['action']??'save')!=='delete');
$q=$db->prepare('SELECT id,supplier_name,contact_person,phone,email,gstin,address,state,opening_balance FROM bk_suppliers WHERE user_id=? AND business_id=? AND branch_id=? ORDER BY supplier_name,id');
$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$rs=$q->get_result();$rows=[];while($r=$rs->fetch_assoc())$rows[]=$r;$q->close();
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Suppliers | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Inter,system-ui,Arial}.top{height:58px;background:#172b25;color:#fff;display:flex;align-items:center;padding:0 22px}.logo{font-size:19px;font-weight:800;color:#fff;text-decoration:none}.logo b{color:#b7e47d}.right{margin-left:auto;color:#fff;text-decoration:none}.nav{min-height:43px;height:auto;background:#fff;border-bottom:1px solid #e3e9e4;display:flex;align-items:stretch;align-content:flex-start;flex-wrap:wrap;padding:0 20px;gap:3px;overflow:visible}.nav a{display:flex;align-items:center;min-height:43px;flex:0 0 auto;padding:0 14px;color:#536158;text-decoration:none;font-weight:600;white-space:nowrap}.nav a.active{color:#176b4b;border-bottom:2px solid #176b4b}.wrap{width:100%;padding:24px}.head{display:flex;justify-content:space-between;align-items:center;gap:15px;margin-bottom:18px}.head h1{font-size:21px;margin:0 0 5px}.muted{font-size:11px;color:#7d8981}.btn{display:inline-block;border:0;border-radius:5px;padding:10px 14px;font-size:11px;font-weight:700;text-decoration:none;cursor:pointer}.primary{background:#176b4b;color:#fff}.secondary{background:#edf2ed;color:#526057}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:8px;padding:17px;width:100%}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:900px}th,td{text-align:left;padding:11px 9px;border-bottom:1px solid #edf1ed;font-size:11px}th{background:#f8faf8;color:#78847d}td strong{font-size:12px}td a{color:#176b4b;font-weight:700}.empty{text-align:center;padding:35px;color:#87938a}.alert{padding:10px 12px;background:#edf7ed;color:#286443;border-radius:5px;margin-bottom:12px}.alert.err{background:#fff1ef;color:#a33e35}.form-screen{position:fixed;z-index:20;inset:101px 0 0;background:#f3f6f3;padding:22px 24px;overflow:auto}.form-screen .panel{min-height:calc(100% - 50px);padding:24px}.form-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0 18px}.field{margin-bottom:14px}.field label{display:block;font-size:11px;font-weight:700;margin-bottom:6px;color:#526057}.field input,.field textarea{width:100%;border:1px solid #dce4dd;border-radius:5px;padding:11px;font:12px Arial}.field textarea{min-height:85px}.span2{grid-column:span 2}.actions{display:flex;gap:9px;align-items:end;padding-bottom:14px}@media(max-width:750px){.wrap{padding:15px 12px}.head{align-items:flex-start;flex-direction:column}.form-screen{padding:12px}.form-grid{grid-template-columns:1fr 1fr}.span2{grid-column:span 2}.top{padding:0 13px}.nav{padding:0 7px}.nav a{min-height:40px;padding:0 11px}}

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

/* Supplier Master — accessible Sky Green appearance */
body{background:#eaf6ef;color:#18372a;font-size:15px;line-height:1.5}
.top{background:#176b4b;min-height:62px}
.logo{font-size:21px}
.wrap{padding:26px;max-width:1600px;margin:0 auto}
.head h1{font-size:26px;color:#173f2d}
.muted{font-size:13px;color:#526b5c}
.btn{font-size:14px;min-height:44px;padding:11px 17px;border-radius:7px}
.primary{background:#176b4b;color:#fff}
.primary:hover{background:#10583d}
.secondary{background:#edf5ef;color:#294c38;border:1px solid #cbded0}
.panel{background:#fff;border:1px solid #cfe2d4;border-radius:12px;padding:21px;box-shadow:0 3px 12px rgba(25,75,48,.05)}
th{background:#e6f3e9;color:#244b35;font-size:13px;font-weight:800}
td{font-size:14px;color:#263d30;padding:13px 10px}
td strong{font-size:15px;color:#173f2d}
td a{font-size:14px}
.field label{font-size:14px;color:#294c38}
.field input,.field textarea,.field select,
#supplierScope select{min-height:48px;width:100%;border:1px solid #b9d3c1;border-radius:7px;padding:11px 13px;background:#fff;color:#18372a;font:16px Arial,sans-serif}
.field textarea{min-height:100px}
.field input:focus,.field textarea:focus,.field select:focus,#supplierScope select:focus{outline:3px solid rgba(36,130,82,.2);border-color:#247f50}
.form-screen{background:#eaf6ef;inset:105px 0 0;padding:24px}
.form-screen .panel{min-height:calc(100% - 50px);padding:26px}
.form-screen h2{font-size:24px;color:#173f2d}
.alert{font-size:14px;padding:13px 15px}
.alert.err{color:#8d2923}
.empty{font-size:16px;padding:48px 20px}
button:focus-visible,a:focus-visible,select:focus-visible{outline:3px solid #176b4b;outline-offset:3px}
@media(max-width:750px){
 .wrap{padding:16px 12px}
 .head h1{font-size:23px}
 .panel{padding:15px;border-radius:10px}
 .form-screen{inset:100px 0 0;padding:12px}
 .form-screen .panel{padding:16px;min-height:auto}
 .form-grid{grid-template-columns:1fr}
 .span2{grid-column:auto}
 .form-grid>div:empty{display:none}
 #supplierScope{grid-template-columns:1fr!important}
 .tablewrap{overflow:visible}
 table{min-width:0;width:100%}
 table thead{display:none}
 table,tbody,tr,td{display:block;width:100%}
 tbody tr{border:1px solid #d5e5d9;border-radius:9px;padding:8px 12px;margin-bottom:12px;background:#fff}
 td{display:grid;grid-template-columns:minmax(105px,36%) minmax(0,1fr);gap:8px;padding:8px 2px;border-bottom:1px solid #edf3ee;overflow-wrap:anywhere}
 td:last-child{border-bottom:0}
 td:nth-child(1):before{content:"Supplier"}
 td:nth-child(2):before{content:"Contact Person"}
 td:nth-child(3):before{content:"Phone"}
 td:nth-child(4):before{content:"Email"}
 td:nth-child(5):before{content:"GSTIN"}
 td:nth-child(6):before{content:"Address"}
 td:nth-child(7):before{content:"State"}
 td:nth-child(8):before{content:"Opening Balance"}
 td:nth-child(9):before{content:"Actions"}
 td:before{font-size:12px;font-weight:800;color:#52715d}
}
@media print{body{background:#fff!important;color:#000}.top,.nav,.btn,.form-screen{display:none!important}.wrap{padding:0;max-width:none}.panel{box-shadow:none;border:0}}


/* Supplier Master — natural list height; page may fill viewport without stretching panels */
html,body{min-height:100vh!important}
body{min-height:100vh!important;display:flex!important;flex-direction:column!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important}
body>.top{flex:0 0 auto!important}
body>main.wrap{
 flex:1 0 auto!important;width:100%!important;max-width:none!important;
 min-height:calc(100vh - 101px)!important;margin:0!important;
 display:block!important;
}
body>main.wrap>.head{
 background:linear-gradient(#34785e,#245d49)!important;
 border:1px solid #638b73!important;border-radius:3px!important;
 box-shadow:inset 0 1px rgba(255,255,255,.18),0 1px 3px rgba(0,0,0,.2)!important;
}
body>main.wrap>.head h1,body>main.wrap>.head .muted{color:#fff!important}
body>main.wrap>section.panel{
 flex:0 0 auto!important;min-height:0!important;height:auto!important;
 background:#f5faf7!important;color:#263c35!important;
 border:1px solid #8ca99a!important;border-radius:3px!important;
 box-shadow:inset 0 1px #fff,0 1px 3px rgba(0,0,0,.18)!important;
}
body>main.wrap>section.panel th{
 background:linear-gradient(#f4f8f6,#dce9e4)!important;color:#294d43!important;
 border-bottom:1px solid #aabdb4!important;
 font:600 13px "Segoe UI",Tahoma,Arial,sans-serif!important;
}
body>main.wrap>section.panel td{
 background:#fff!important;color:#263c35!important;
 border-bottom:1px solid #dce5e1!important;
 font:13px "Segoe UI",Tahoma,Arial,sans-serif!important;
}
body>main.wrap>section.panel tbody tr:nth-child(even) td{background:#f1f7f4!important}
body>main.wrap>section.panel tbody tr:hover td{background:#e2f1e9!important}
body .btn{font:600 13px "Segoe UI",Tahoma,Arial,sans-serif!important;border-radius:3px!important}
body .primary{background:linear-gradient(#268b76,#176b59)!important;border:1px solid #145847!important;color:#fff!important}
body .secondary{background:linear-gradient(#fff,#e7efeb)!important;border:1px solid #aabdb4!important;color:#294b40!important}
body .form-screen>section.panel{min-height:0!important;height:auto!important;flex:0 0 auto!important}
@media(max-width:750px){
 body{display:block!important}
 body>main.wrap{min-height:calc(100vh - 58px)!important}
 body>main.wrap>section.panel{min-height:0!important;height:auto!important;flex:0 0 auto!important}
}


/* Supplier Master — C# desktop finish, dark-green canvas, compact content-height panels */
html,body{min-height:100vh!important;height:auto!important}
body{min-height:100vh!important;display:flex!important;flex-direction:column!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important;background:#173d2d!important;background-image:linear-gradient(145deg,#315b49 0%,#244a3a 48%,#173d2d 100%)!important;background-attachment:fixed!important;color:#f3faf5!important}
body>.top{flex:0 0 58px!important;min-height:58px!important;background:linear-gradient(#34785e,#245d49)!important}
body>main.wrap{flex:1 0 auto!important;width:100%!important;max-width:none!important;min-height:calc(100vh - 101px)!important;margin:0!important;padding:20px 24px!important;display:block!important;background:transparent!important}
body>main.wrap>.head{background:linear-gradient(#34785e,#245d49)!important;border:1px solid #638b73!important;border-radius:3px!important;padding:13px 15px!important;box-shadow:inset 0 1px rgba(255,255,255,.18),0 1px 3px rgba(0,0,0,.2)!important}
body>main.wrap>.head h1,body>main.wrap>.head .muted{color:#fff!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important}
body>main.wrap>section.panel{flex:0 0 auto!important;min-height:0!important;height:auto!important;margin-bottom:14px!important;padding:13px!important;border:1px solid #8ca99a!important;border-radius:3px!important;background:#f5faf7!important;color:#263c35!important;box-shadow:inset 0 1px #fff,0 1px 3px rgba(0,0,0,.18)!important}
body>main.wrap>section.panel th{background:linear-gradient(#f4f8f6,#dce9e4)!important;color:#294d43!important;border-right:1px solid #c4d2cc!important;border-bottom:1px solid #aabdb4!important;font:600 13px "Segoe UI",Tahoma,Arial,sans-serif!important;padding:9px 10px!important}
body>main.wrap>section.panel td{background:#fff!important;color:#263c35!important;border-right:1px solid #edf1ef!important;border-bottom:1px solid #dce5e1!important;font:13px "Segoe UI",Tahoma,Arial,sans-serif!important;padding:9px 10px!important}
body>main.wrap>section.panel tbody tr:nth-child(even) td{background:#f1f7f4!important}
body>main.wrap>section.panel tbody tr:hover td{background:#e2f1e9!important}
body>main.wrap>section.panel .field label{color:#294c38!important}
body>main.wrap>section.panel select{font:13px "Segoe UI",Tahoma,Arial,sans-serif!important;border:1px solid #9eafa8!important;border-radius:2px!important;min-height:34px!important;background:#fff!important;color:#263c35!important}
body .btn{font:600 13px "Segoe UI",Tahoma,Arial,sans-serif!important;border-radius:3px!important;min-height:34px!important;padding:7px 13px!important;box-shadow:inset 0 1px rgba(255,255,255,.6),0 1px 1px rgba(0,0,0,.12)!important}
body .primary{background:linear-gradient(#268b76,#176b59)!important;border:1px solid #145847!important;color:#fff!important}
body .secondary{background:linear-gradient(#fff,#e7efeb)!important;border:1px solid #aabdb4!important;color:#294b40!important}
/* Separate C#-style Add/Edit dialog */
body .form-screen{position:fixed!important;inset:0!important;z-index:9999!important;display:flex!important;flex-direction:column!important;align-items:center!important;justify-content:center!important;gap:0!important;padding:28px 18px!important;min-height:100vh!important;height:100vh!important;overflow:auto!important;background:rgba(12,31,24,.72)!important;backdrop-filter:blur(2px)!important}
body .form-screen>div:first-child{width:min(920px,100%)!important;max-width:920px!important;min-height:54px!important;margin:0!important;padding:11px 14px!important;flex:0 0 auto!important;display:flex!important;align-items:center!important;justify-content:space-between!important;gap:12px!important;background:linear-gradient(180deg,#34785e 0%,#1d4937 100%)!important;border:1px solid #638b73!important;border-radius:5px 5px 0 0!important;box-shadow:0 14px 36px rgba(0,0,0,.28)!important}
body .form-screen>div:first-child h2{margin:0 0 2px!important;color:#fff!important;font:600 18px "Segoe UI",Tahoma,Arial,sans-serif!important}
body .form-screen>div:first-child .muted{color:#e0f0e6!important;font:12px "Segoe UI",Tahoma,Arial,sans-serif!important}
body .form-screen>section.panel{width:min(920px,100%)!important;max-width:920px!important;max-height:calc(100vh - 112px)!important;min-height:0!important;height:auto!important;flex:0 0 auto!important;margin:0!important;padding:20px 22px!important;overflow:auto!important;background:linear-gradient(145deg,#285b45 0%,#1d4937 55%,#173d2d 100%)!important;border:1px solid #638b73!important;border-top:0!important;border-radius:0 0 5px 5px!important;box-shadow:0 14px 36px rgba(0,0,0,.28)!important;color:#f4fbf6!important}
body .form-screen .field label{color:#f1faf4!important}
body .form-screen .field input,body .form-screen .field select,body .form-screen .field textarea{min-height:37px!important;padding:7px 9px!important;font:14px "Segoe UI",Tahoma,Arial,sans-serif!important;background:#f8fcf9!important;border:1px solid #8eb69a!important;color:#183b2d!important}
body .form-screen .field textarea{min-height:76px!important}
body .form-screen .actions{align-items:center!important;padding:5px 0 2px!important}
@media(max-width:750px){
 body{display:block!important}
 body>main.wrap{min-height:calc(100vh - 58px)!important;padding:15px 12px!important}
 body>main.wrap>section.panel{min-height:0!important;height:auto!important;flex:0 0 auto!important}
 body .form-screen{padding:10px!important;justify-content:center!important}
 body .form-screen>div:first-child,body .form-screen>section.panel{width:100%!important;max-width:100%!important}
 body .form-screen>section.panel{max-height:calc(100vh - 82px)!important;padding:14px!important}
 body .form-screen .form-grid{grid-template-columns:1fr!important}
 body .form-screen .span2{grid-column:auto!important}
 body .form-screen .actions{flex-wrap:wrap!important}
}


/* Force the Supplier Master page canvas itself to green; keep data panels readable */
html,body{background-color:#244a3a!important}
body{background-image:linear-gradient(135deg,#315b49 0%,#244a3a 52%,#173d2d 100%)!important;background-attachment:fixed!important}
body>main.wrap{background:linear-gradient(135deg,#315b49 0%,#244a3a 52%,#173d2d 100%)!important;background-attachment:fixed!important}

/* FINAL OVERRIDE: dark-green page background across the full viewport */
html{min-height:100%!important;background:#173d2d!important}
html body{min-height:100vh!important;background:#173d2d!important;background-image:linear-gradient(135deg,#315b49 0%,#244a3a 48%,#173d2d 100%)!important;background-repeat:no-repeat!important;background-attachment:fixed!important}
html body>main.wrap{min-height:calc(100vh - 101px)!important;background-color:#244a3a!important;background-image:linear-gradient(135deg,#315b49 0%,#244a3a 48%,#173d2d 100%)!important;background-repeat:repeat-y!important}

/* Supplier Master — same accessible full-width Sky Blue design as Business/Branch Master */
html,body{min-height:100%!important;background:#dceef7!important;color:#000!important}
body{min-height:100vh!important;display:flex!important;flex-direction:column!important;background:#dceef7!important;background-image:none!important;color:#000!important;font:16px/1.5 "Segoe UI",Tahoma,Arial,sans-serif!important}
body>.top{flex:0 0 auto!important;background:#cfe7f4!important;color:#000!important}
body>.top .logo,body>.top .right{color:#000!important}
body>main.wrap{flex:1 0 auto!important;width:100%!important;max-width:none!important;min-height:calc(100vh - 101px)!important;margin:0!important;padding:22px 24px!important;background:#dceef7!important;background-image:none!important;color:#000!important}
body>main.wrap>.head{background:#eaf5fb!important;border:1px solid #9fc5da!important;border-radius:5px!important;padding:15px 17px!important;box-shadow:none!important}
body>main.wrap>.head h1{font-size:27px!important;color:#000!important}
body>main.wrap>.head .muted{font-size:16px!important;color:#000!important}
body>main.wrap>section.panel{height:auto!important;min-height:0!important;flex:0 0 auto!important;margin-bottom:15px!important;padding:18px!important;background:#eaf5fb!important;color:#000!important;border:1px solid #9fc5da!important;border-radius:6px!important;box-shadow:none!important}
body>main.wrap>section.panel th{background:#c5e2f1!important;color:#000!important;font:700 17px "Segoe UI",Tahoma,Arial,sans-serif!important;padding:12px 10px!important;border-color:#9fc5da!important}
body>main.wrap>section.panel td{background:#f5fbff!important;color:#000!important;font:16px "Segoe UI",Tahoma,Arial,sans-serif!important;padding:13px 10px!important;border-color:#c8dfea!important}
body>main.wrap>section.panel tbody tr:nth-child(even) td{background:#dceef8!important}
body>main.wrap>section.panel tbody tr:hover td{background:#cfe7f4!important}
body>main.wrap>section.panel td strong{font-size:18px!important;color:#000!important}
body>main.wrap>section.panel td a{font-size:16px!important;color:#064f79!important}
body .btn{font:700 16px "Segoe UI",Tahoma,Arial,sans-serif!important;min-height:46px!important;padding:10px 16px!important;border-radius:5px!important;box-shadow:none!important}
body .primary{background:#287da8!important;border:1px solid #1e668d!important;color:#fff!important}
body .secondary{background:#e1eff7!important;border:1px solid #9fc5da!important;color:#000!important}
body #supplierScope .field label,body .field label{font-size:17px!important;color:#000!important}
body #supplierScope select,body .field input,body .field select,body .field textarea{min-height:52px!important;padding:11px 13px!important;background:#f5fbff!important;border:1px solid #8fb8ce!important;border-radius:5px!important;color:#000!important;font:17px "Segoe UI",Tahoma,Arial,sans-serif!important}
body .field textarea{min-height:130px!important}
body .alert{font-size:16px!important}
body .empty{font-size:18px!important;color:#000!important}
body .form-screen{position:fixed!important;inset:0!important;z-index:99999!important;display:flex!important;flex-direction:column!important;align-items:stretch!important;justify-content:flex-start!important;gap:0!important;width:100vw!important;height:100vh!important;height:100dvh!important;min-height:100vh!important;margin:0!important;padding:0!important;overflow:auto!important;background:#dceef7!important;background-image:none!important;backdrop-filter:none!important}
body .form-screen>div:first-child{width:100%!important;max-width:none!important;min-height:76px!important;margin:0!important;padding:14px 24px!important;flex:0 0 auto!important;display:flex!important;align-items:center!important;justify-content:space-between!important;background:#cfe7f4!important;border:0!important;border-bottom:1px solid #9fc5da!important;border-radius:0!important;box-shadow:none!important}
body .form-screen>div:first-child h2{font:700 26px "Segoe UI",Tahoma,Arial,sans-serif!important;color:#000!important}
body .form-screen>div:first-child .muted{font-size:16px!important;color:#000!important}
body .form-screen>div:first-child .btn{min-height:42px!important}
body .form-screen>section.panel{width:100%!important;max-width:none!important;max-height:none!important;min-height:calc(100dvh - 76px)!important;height:auto!important;flex:1 0 auto!important;margin:0!important;padding:26px 28px!important;overflow:visible!important;background:#eaf5fb!important;border:0!important;border-radius:0!important;box-shadow:none!important;color:#000!important}
body .form-screen .form-grid{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:0 22px!important;max-width:1500px!important;margin:0 auto!important}
body .form-screen .field label{font-size:18px!important;color:#000!important}
body .form-screen .field input,body .form-screen .field select,body .form-screen .field textarea{min-height:54px!important;padding:12px 14px!important;background:#f5fbff!important;border:1px solid #8fb8ce!important;border-radius:5px!important;color:#000!important;font:18px "Segoe UI",Tahoma,Arial,sans-serif!important}
body .form-screen .field textarea{min-height:140px!important}
body .form-screen .actions{align-items:center!important;gap:12px!important;padding:8px 0 18px!important}
body .form-screen .actions .btn{min-height:50px!important;font-size:18px!important}
@media(max-width:750px){
 body{display:block!important}
 body>main.wrap{min-height:calc(100vh - 58px)!important;padding:14px 10px!important}
 body>main.wrap>.head{align-items:flex-start!important}
 body>main.wrap>section.panel{padding:13px!important}
 body #supplierScope{grid-template-columns:1fr!important}
 body .form-screen>div:first-child{min-height:66px!important;padding:10px 13px!important}
 body .form-screen>div:first-child h2{font-size:21px!important}
 body .form-screen>section.panel{min-height:calc(100dvh - 66px)!important;padding:16px 13px!important}
 body .form-screen .form-grid{grid-template-columns:1fr!important;gap:0!important}
 body .form-screen .span2{grid-column:auto!important}
 body .form-screen .field label{font-size:17px!important}
 body .form-screen .field input,body .form-screen .field select,body .form-screen .field textarea{min-height:50px!important;font-size:17px!important}
 body .form-screen .actions{flex-wrap:wrap!important}
 body>main.wrap>section.panel .tablewrap{overflow:visible!important}
 body>main.wrap>section.panel table{min-width:0!important}
 body>main.wrap>section.panel td{font-size:15px!important}
 body>main.wrap>section.panel td:before{color:#000!important;font-size:14px!important}
}


/* Supplier Master row actions — same green Edit and red Delete controls */
.row-actions{display:flex;align-items:center;gap:7px;white-space:nowrap}
.row-actions form{display:inline-flex;margin:0}
.row-action{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:42px;padding:8px 12px;border-radius:5px;font:700 16px "Segoe UI",Tahoma,Arial,sans-serif;text-decoration:none;cursor:pointer;line-height:1.2;box-shadow:none!important}
.row-action.edit-action{background:#d9f0df!important;border:1px solid #83bd91!important;color:#176b35!important}
.row-action.edit-action:hover{background:#c5e8ce!important;border-color:#65a978!important;color:#105629!important}
.row-action.delete-action{background:#fde2e0!important;border:1px solid #e4a09a!important;color:#a32620!important}
.row-action.delete-action:hover{background:#f9ceca!important;border-color:#d77e76!important;color:#861b16!important}
.row-action i{font-size:15px}
@media(max-width:750px){.row-action{min-height:40px;padding:7px 10px;font-size:15px}}


/* Final Supplier Master form polish: Sky Blue Add, Save and Update buttons */
body .btn.primary,
body a.btn.primary,
body button.btn.primary,
body .form-screen .actions .btn.primary{
  background:#cfe7f4!important;
  background-color:#cfe7f4!important;
  background-image:none!important;
  border:1px solid #8fb9d1!important;
  color:#000!important;
  font:700 17px "Segoe UI",Tahoma,Arial,sans-serif!important;
  box-shadow:inset 0 1px #fff,0 1px 2px rgba(30,75,100,.12)!important;
}
body .btn.primary:hover,
body a.btn.primary:hover,
body button.btn.primary:hover,
body .form-screen .actions .btn.primary:hover{
  background:#b9dced!important;
  background-color:#b9dced!important;
  border-color:#7eafc8!important;
  color:#000!important;
}
/* Keep the supplier form spacious and consistently aligned */
body .form-screen>section.panel{background:#eaf5fb!important;color:#000!important}
body .form-screen .form-grid{row-gap:5px!important}
body .form-screen .field{min-width:0!important;margin-bottom:18px!important}
body .form-screen .field label{display:block!important;margin:0 0 8px!important;font-weight:700!important;line-height:1.4!important}
body .form-screen .field input,
body .form-screen .field select,
body .form-screen .field textarea{
  width:100%!important;box-sizing:border-box!important;
}
body .form-screen .actions{align-self:start!important;margin-top:4px!important}
@media(max-width:750px){
 body .form-screen>section.panel{padding:16px 13px!important}
 body .form-screen .field{margin-bottom:15px!important}
}
</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=3">
</head><body><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><a class="right" href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></header><?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap"><div class="head"><div><h1>Supplier Master</h1><div class="muted"><?=count($rows)?> suppliers</div></div><a class="btn primary" href="/suppliers.php?add=1&business_id=<?=$businessId?>&branch_id=<?=$branchId?>"><i class="bi bi-plus-lg"></i> Add Supplier</a></div><section class="panel" style="margin-bottom:15px"><form method="get" id="supplierScope" style="display:grid;grid-template-columns:repeat(2,minmax(220px,320px));gap:14px;align-items:end"><div class="field" style="margin:0"><label>Business</label><select name="business_id" id="scopeBusiness" style="width:100%;padding:11px;border:1px solid #dce4dd;border-radius:5px"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div><div class="field" style="margin:0"><label>Branch</label><select name="branch_id" id="scopeBranch" style="width:100%;padding:11px;border:1px solid #dce4dd;border-radius:5px"><?php foreach($branches as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$branchId?'selected':'')?>><?=bk_e($b['branch_name'])?></option><?php endforeach;?></select></div></form><div class="muted" style="margin-top:10px">Showing suppliers for <?=bk_e($business['business_name'])?> / <?=bk_e($branch['branch_name'])?></div></section>
<?php if($notice):?><div class="alert"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="alert err"><?=bk_e($error)?></div><?php endif;?>
<section class="panel"><?php if(!$rows):?><div class="empty">No suppliers yet. Add your first supplier.</div><?php else:?><div class="tablewrap"><table><thead><tr><th>Supplier Name</th><th>Contact Person</th><th>Phone</th><th>Email</th><th>GSTIN</th><th>Address</th><th>State</th><th>Opening Balance</th><th>Actions</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><strong><?=bk_e($r['supplier_name'])?></strong></td><td><?=bk_e($r['contact_person']?:'—')?></td><td><?=bk_e($r['phone']?:'—')?></td><td><?=bk_e($r['email']?:'—')?></td><td><?=bk_e($r['gstin']?:'—')?></td><td><?=bk_e($r['address']?:'—')?></td><td><?=bk_e($r['state']?:'—')?></td><td>₹<?=number_format((float)$r['opening_balance'],2)?></td><td style="white-space:nowrap"><div class="row-actions"><a class="row-action edit-action" href="/suppliers.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>&edit=<?=(int)$r['id']?>"><i class="bi bi-pencil"></i> Edit</a><form method="post" onsubmit="return confirm('Delete this supplier? Suppliers with purchase history cannot be deleted.')"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="branch_id" value="<?=$branchId?>"><button class="row-action delete-action" type="submit"><i class="bi bi-trash"></i> Delete</button></form></div></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section></main>
<?php if($show):?><div class="form-screen"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px"><div><h2 style="margin:0 0 5px"><?= $editing?'Edit Supplier':'Add Supplier'?></h2><div class="muted"><?=bk_e($business['business_name'])?> / <?=bk_e($branch['branch_name'])?></div></div><a class="btn secondary" href="/suppliers.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>">Close</a></div><section class="panel"><form method="post"><input type="hidden" name="business_id" id="supplierBusinessId" value="<?=$businessId?>"><input type="hidden" name="branch_id" id="supplierBranchId" value="<?=$branchId?>"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>"><div class="form-grid"><div class="field"><label>Business *</label><select id="supplierBusiness" required><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select></div><div class="field"><label>Branch *</label><select id="supplierBranch" required><?php foreach($branches as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$branchId?'selected':'')?>><?=bk_e($b['branch_name'])?></option><?php endforeach;?></select></div><div></div>
<div class="field"><label>Supplier Name *</label><input name="supplier_name" required maxlength="180" value="<?=bk_e($editing['supplier_name']??$_POST['supplier_name']??'')?>"></div><div class="field"><label>Contact Person</label><input name="contact_person" maxlength="120" value="<?=bk_e($editing['contact_person']??$_POST['contact_person']??'')?>"></div><div class="field"><label>Phone</label><input name="phone" maxlength="25" value="<?=bk_e($editing['phone']??$_POST['phone']??'')?>"></div>
<div class="field"><label>Email</label><input type="email" name="email" maxlength="190" value="<?=bk_e($editing['email']??$_POST['email']??'')?>"></div><div class="field"><label>GSTIN</label><input name="gstin" maxlength="15" value="<?=bk_e($editing['gstin']??$_POST['gstin']??'')?>"></div><div class="field"><label>State</label><select name="state"><option value="">Select State / UT</option><option value="Andhra Pradesh" <?=((($editing["state"]??$_POST["state"]??"")==="Andhra Pradesh")?"selected":"")?>>Andhra Pradesh</option><option value="Arunachal Pradesh" <?=((($editing["state"]??$_POST["state"]??"")==="Arunachal Pradesh")?"selected":"")?>>Arunachal Pradesh</option><option value="Assam" <?=((($editing["state"]??$_POST["state"]??"")==="Assam")?"selected":"")?>>Assam</option><option value="Bihar" <?=((($editing["state"]??$_POST["state"]??"")==="Bihar")?"selected":"")?>>Bihar</option><option value="Chhattisgarh" <?=((($editing["state"]??$_POST["state"]??"")==="Chhattisgarh")?"selected":"")?>>Chhattisgarh</option><option value="Goa" <?=((($editing["state"]??$_POST["state"]??"")==="Goa")?"selected":"")?>>Goa</option><option value="Gujarat" <?=((($editing["state"]??$_POST["state"]??"")==="Gujarat")?"selected":"")?>>Gujarat</option><option value="Haryana" <?=((($editing["state"]??$_POST["state"]??"")==="Haryana")?"selected":"")?>>Haryana</option><option value="Himachal Pradesh" <?=((($editing["state"]??$_POST["state"]??"")==="Himachal Pradesh")?"selected":"")?>>Himachal Pradesh</option><option value="Jharkhand" <?=((($editing["state"]??$_POST["state"]??"")==="Jharkhand")?"selected":"")?>>Jharkhand</option><option value="Karnataka" <?=((($editing["state"]??$_POST["state"]??"")==="Karnataka")?"selected":"")?>>Karnataka</option><option value="Kerala" <?=((($editing["state"]??$_POST["state"]??"")==="Kerala")?"selected":"")?>>Kerala</option><option value="Madhya Pradesh" <?=((($editing["state"]??$_POST["state"]??"")==="Madhya Pradesh")?"selected":"")?>>Madhya Pradesh</option><option value="Maharashtra" <?=((($editing["state"]??$_POST["state"]??"")==="Maharashtra")?"selected":"")?>>Maharashtra</option><option value="Manipur" <?=((($editing["state"]??$_POST["state"]??"")==="Manipur")?"selected":"")?>>Manipur</option><option value="Meghalaya" <?=((($editing["state"]??$_POST["state"]??"")==="Meghalaya")?"selected":"")?>>Meghalaya</option><option value="Mizoram" <?=((($editing["state"]??$_POST["state"]??"")==="Mizoram")?"selected":"")?>>Mizoram</option><option value="Nagaland" <?=((($editing["state"]??$_POST["state"]??"")==="Nagaland")?"selected":"")?>>Nagaland</option><option value="Odisha" <?=((($editing["state"]??$_POST["state"]??"")==="Odisha")?"selected":"")?>>Odisha</option><option value="Punjab" <?=((($editing["state"]??$_POST["state"]??"")==="Punjab")?"selected":"")?>>Punjab</option><option value="Rajasthan" <?=((($editing["state"]??$_POST["state"]??"")==="Rajasthan")?"selected":"")?>>Rajasthan</option><option value="Sikkim" <?=((($editing["state"]??$_POST["state"]??"")==="Sikkim")?"selected":"")?>>Sikkim</option><option value="Tamil Nadu" <?=((($editing["state"]??$_POST["state"]??"")==="Tamil Nadu")?"selected":"")?>>Tamil Nadu</option><option value="Telangana" <?=((($editing["state"]??$_POST["state"]??"")==="Telangana")?"selected":"")?>>Telangana</option><option value="Tripura" <?=((($editing["state"]??$_POST["state"]??"")==="Tripura")?"selected":"")?>>Tripura</option><option value="Uttar Pradesh" <?=((($editing["state"]??$_POST["state"]??"")==="Uttar Pradesh")?"selected":"")?>>Uttar Pradesh</option><option value="Uttarakhand" <?=((($editing["state"]??$_POST["state"]??"")==="Uttarakhand")?"selected":"")?>>Uttarakhand</option><option value="West Bengal" <?=((($editing["state"]??$_POST["state"]??"")==="West Bengal")?"selected":"")?>>West Bengal</option><option value="Andaman and Nicobar Islands" <?=((($editing["state"]??$_POST["state"]??"")==="Andaman and Nicobar Islands")?"selected":"")?>>Andaman and Nicobar Islands</option><option value="Chandigarh" <?=((($editing["state"]??$_POST["state"]??"")==="Chandigarh")?"selected":"")?>>Chandigarh</option><option value="Dadra and Nagar Haveli and Daman and Diu" <?=((($editing["state"]??$_POST["state"]??"")==="Dadra and Nagar Haveli and Daman and Diu")?"selected":"")?>>Dadra and Nagar Haveli and Daman and Diu</option><option value="Delhi" <?=((($editing["state"]??$_POST["state"]??"")==="Delhi")?"selected":"")?>>Delhi</option><option value="Jammu and Kashmir" <?=((($editing["state"]??$_POST["state"]??"")==="Jammu and Kashmir")?"selected":"")?>>Jammu and Kashmir</option><option value="Ladakh" <?=((($editing["state"]??$_POST["state"]??"")==="Ladakh")?"selected":"")?>>Ladakh</option><option value="Lakshadweep" <?=((($editing["state"]??$_POST["state"]??"")==="Lakshadweep")?"selected":"")?>>Lakshadweep</option><option value="Puducherry" <?=((($editing["state"]??$_POST["state"]??"")==="Puducherry")?"selected":"")?>>Puducherry</option></select></div>
<div class="field span2"><label>Full Address</label><textarea name="address" maxlength="255"><?=bk_e($editing['address']??$_POST['address']??'')?></textarea></div><div class="field"><label>Opening Balance (₹)</label><input type="number" step="0.01" name="opening_balance" value="<?=bk_e($editing['opening_balance']??$_POST['opening_balance']??'0')?>"></div>
<div class="actions"><button class="btn primary" type="submit"><?= $editing?'Update Supplier':'Save Supplier'?></button><a class="btn secondary" href="/suppliers.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>">Cancel</a></div></div></form></section></div><?php endif;?><script>(function(){const b=document.getElementById("supplierBusiness"),br=document.getElementById("supplierBranch"),bh=document.getElementById("supplierBusinessId"),rh=document.getElementById("supplierBranchId");if(b&&br){b.addEventListener("change",function(){const u=new URL(window.location.href);u.searchParams.set("add","1");u.searchParams.set("business_id",this.value);u.searchParams.delete("branch_id");window.location.href=u.toString();});br.addEventListener("change",function(){if(rh)rh.value=this.value;});if(bh)bh.value=b.value;if(rh)rh.value=br.value;}const sb=document.getElementById("scopeBusiness"),sr=document.getElementById("scopeBranch"),sf=document.getElementById("supplierScope");if(sb&&sf)sb.addEventListener("change",function(){const u=new URL(window.location.href);u.searchParams.set("business_id",this.value);u.searchParams.delete("branch_id");u.searchParams.delete("add");u.searchParams.delete("edit");window.location.href=u.toString();});if(sr&&sf)sr.addEventListener("change",function(){sf.submit();});})();</script><script src="/includes/analytics.js" defer></script>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
  <script src="/assets/js/mobile-cards.js?v=1" defer></script>
</body></html>