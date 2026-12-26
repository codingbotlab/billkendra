<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login(); $uid=(int)$user['id']; $db=bk_db();
require_once __DIR__ . '/includes/subscriptions.php'; bk_subscription_schema($db);
$error=''; $notice=isset($_GET['saved'])?'Business details saved successfully.':(isset($_GET['deleted'])?'Business deleted successfully.':''); $editId=(int)($_GET['edit']??0); $editing=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $action=(string)($_POST['action']??'save');
 if($action==='delete'){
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
     try{$s=$db->prepare('DELETE FROM bk_branches WHERE business_id=? AND user_id=?');$s->bind_param('ii',$deleteId,$uid);$s->execute();$s->close();$s=$db->prepare('DELETE FROM bk_businesses WHERE id=? AND user_id=?');$s->bind_param('ii',$deleteId,$uid);$s->execute();$s->close();$db->commit();header('Location: /businesses.php?deleted=1',true,303);exit;}catch(Throwable $e){$db->rollback();$error='Business could not be deleted. Please try again.';}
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
  if($error===''){header('Location: /businesses.php?saved=1',true,303);exit;}
 }
 }
}
if($editId){$s=$db->prepare('SELECT * FROM bk_businesses WHERE id=? AND user_id=?');$s->bind_param('ii',$editId,$uid);$s->execute();$editing=$s->get_result()->fetch_assoc();$s->close();if(!$editing)$editId=0;}
$s=$db->prepare('SELECT b.*,COUNT(br.id) branch_count FROM bk_businesses b LEFT JOIN bk_branches br ON br.business_id=b.id AND br.user_id=b.user_id WHERE b.user_id=? GROUP BY b.id ORDER BY b.id');$s->bind_param('i',$uid);$s->execute();$res=$s->get_result();$items=[];while($r=$res->fetch_assoc())$items[]=$r;$s->close();
$show=isset($_GET['add'])||$editId>0||($error!=='' && (string)($_POST['action']??'save')==='save');
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Businesses | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Inter,system-ui,Arial}.top{height:58px;background:#172b25;color:#fff;display:flex;align-items:center;padding:0 22px;gap:24px}.logo{font-size:19px;font-weight:800;color:#fff;text-decoration:none}.logo b{color:#b7e47d}.right{margin-left:auto}.right a{color:#fff;text-decoration:none}.nav{min-height:43px;height:auto;background:#fff;border-bottom:1px solid #e3e9e4;display:flex;align-items:stretch;align-content:flex-start;flex-wrap:wrap;gap:3px;padding:0 20px;overflow:visible}.nav a{display:flex;align-items:center;min-height:43px;flex:0 0 auto;padding:0 14px;color:#536158;text-decoration:none;font-weight:600;white-space:nowrap}.nav a.active{color:#176b4b;border-bottom:2px solid #176b4b}.wrap{width:100%;padding:24px}.head{display:flex;justify-content:space-between;align-items:center;margin-bottom:18px}.head h1{font-size:21px;margin:0 0 5px}.muted{color:#7d8981;font-size:11px}.btn{display:inline-block;border:0;border-radius:5px;padding:10px 14px;font-weight:700;font-size:11px;text-decoration:none;cursor:pointer}.primary{background:#cfe7f4;color:#000;border:1px solid #9fc5da}.primary:hover{background:#b9dced;color:#000;border-color:#7eafc8}.secondary{background:#edf2ed;color:#526057}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:8px;padding:17px;width:100%}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:760px}th,td{text-align:left;padding:12px 9px;border-bottom:1px solid #edf1ed;font-size:11px}th{background:#f8faf8;color:#78847d}td strong{font-size:12px}td a{color:#176b4b;font-weight:700}.address{min-width:200px;max-width:330px;white-space:normal;overflow-wrap:anywhere}.row-actions{display:flex;align-items:center;gap:7px;white-space:nowrap}.row-actions form{display:inline-flex;margin:0}.row-action{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:30px;padding:6px 10px;border:1px solid #dfe8e0;border-radius:5px;background:#fff;color:#176b4b;font:700 11px Inter,system-ui,Arial;text-decoration:none;cursor:pointer;line-height:1.2}.row-action:hover{background:#f3f8f3;border-color:#b9d2bf;color:#145c40}.row-action.delete-action{color:#a33e35;border-color:#f0d9d6;background:#fff}.row-action.delete-action:hover{background:#fff3f1;border-color:#e8bdb7;color:#8f3029}.row-action i{font-size:12px}.empty{text-align:center;padding:35px;color:#87938a}.alert{padding:10px 12px;background:#edf7ed;color:#286443;margin-bottom:12px;border-radius:5px}.alert.err{background:#fff1ef;color:#a33e35}.form-screen{position:fixed;z-index:20;inset:101px 0 0;background:#f3f6f3;padding:22px 24px;overflow:auto}.form-screen .panel{min-height:calc(100% - 50px);padding:24px}.form-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0 18px}.field{margin-bottom:14px}.field label{display:block;font-size:11px;font-weight:700;margin-bottom:6px;color:#526057}.field input,.field select,.field textarea{width:100%;border:1px solid #dce4dd;border-radius:5px;padding:11px;font:12px inherit}.field textarea{min-height:90px}.span2{grid-column:span 2}.actions{display:flex;gap:9px;align-items:end;padding-bottom:14px}@media(max-width:750px){.wrap{padding:15px 12px}.form-screen{padding:12px}.form-grid{grid-template-columns:1fr 1fr}.span2{grid-column:span 2}.top{padding:0 13px}.nav{padding:0 7px}.nav a{min-height:40px;padding:0 11px}}
.nav .menu-group{position:relative;display:flex;align-items:stretch}.nav .menu-parent{display:flex;align-items:center;gap:7px}.nav .menu-parent .bi-chevron-down{font-size:10px;margin-left:2px}.nav .submenu{display:none;position:absolute;z-index:100;top:100%;left:0;min-width:175px;background:#fff;border:1px solid #e3e9e4;border-radius:0 0 6px 6px;box-shadow:0 8px 20px #14251b20;padding:5px}.nav .menu-group:hover .submenu,.nav .menu-group:focus-within .submenu{display:block}.nav .submenu a{display:flex;align-items:center;gap:9px;padding:10px 12px;white-space:nowrap;border-radius:4px}.nav .submenu a:hover{background:#eef5ef;color:#176b4b}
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

/* Eye-friendly Sky Green refresh for Business Master */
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
.row-action{font-size:13px!important;min-height:38px;padding:8px 12px!important;border-radius:7px!important}
.row-action:focus-visible,.btn:focus-visible,a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible{outline:3px solid #087e72!important;outline-offset:3px}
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
.field input:focus,.field select:focus,.field textarea:focus{border-color:#14796e!important;box-shadow:0 0 0 3px rgba(20,121,110,.16)!important;outline:0}
.actions{gap:12px;padding-top:8px}
@media(max-width:750px){
 .wrap{padding:17px 12px!important}
 .head{align-items:flex-start}
 .head h1{font-size:23px!important}
 .panel{padding:14px!important}
 .form-screen{inset:100px 0 0!important;padding:10px!important}
 .form-screen>section.panel{padding:16px!important}
 .form-grid{grid-template-columns:1fr!important}
 .span2{grid-column:auto!important}
 .actions{flex-wrap:wrap}
 .actions .btn{flex:1 1 130px;text-align:center}
 .tablewrap{border-radius:8px}
}
@media(min-width:751px) and (max-width:1050px){.form-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(prefers-reduced-motion:reduce){*{transition:none!important;scroll-behavior:auto!important}}
@media print{html,body{background:#fff!important}.top,.bk-main-nav,.nav,.form-screen{display:none!important}.wrap{padding:0!important}.panel{box-shadow:none!important;border:0!important}}


/* Classic Windows desktop-software layout, retaining the Sky Green palette */
body{background:#dcebe6!important;color:#243a35!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important}
.top{background:#245d55!important;border-bottom:3px solid #9ac9b9!important;min-height:54px!important;padding:0 18px!important}
.logo{font-size:19px!important;letter-spacing:.1px}
.nav{background:#edf4f1!important;border-bottom:1px solid #9eafa9!important;box-shadow:0 1px 2px #29483c18}
.nav>a,.nav>.menu-group>.menu-parent{min-height:38px!important;font-size:13px!important}
.wrap{max-width:1500px!important;padding:18px 22px!important}
.head{background:linear-gradient(#f9fcfb,#e8f1ee)!important;border:1px solid #aebfb8!important;border-bottom-color:#8ea69c!important;padding:13px 15px!important;margin-bottom:12px!important;box-shadow:inset 0 1px #fff,0 1px 2px #244c3c12!important}
.head h1{font:600 21px "Segoe UI",Tahoma,Arial,sans-serif!important;color:#214f47!important;margin:0 0 3px!important}
.muted{font-size:12px!important;color:#536a62!important}
.panel{border:1px solid #aebfb8!important;border-radius:3px!important;background:#f8fbfa!important;padding:12px!important;box-shadow:inset 0 1px #fff,0 1px 3px #29483c18!important}
.tablewrap{border:1px solid #b7c8c1!important;background:#fff!important}
table{min-width:900px!important;border-collapse:separate!important;border-spacing:0!important}
th{background:linear-gradient(#f4f8f6,#dce9e4)!important;color:#294d43!important;border-right:1px solid #c4d2cc!important;border-bottom:1px solid #aabdb4!important;font:600 13px "Segoe UI",Tahoma,Arial,sans-serif!important;padding:9px 10px!important;white-space:nowrap}
td{background:#fff!important;border-right:1px solid #edf1ef!important;border-bottom:1px solid #dce5e1!important;color:#263c35!important;font:13px "Segoe UI",Tahoma,Arial,sans-serif!important;padding:9px 10px!important}
tbody tr:nth-child(even) td{background:#f5f9f7!important}
tbody tr:hover td{background:#e8f5ef!important}
td strong{font-size:13px!important;color:#174d40!important}
.btn,.row-action{font-family:"Segoe UI",Tahoma,Arial,sans-serif!important;font-size:13px!important;font-weight:600!important;border-radius:3px!important;min-height:34px!important;padding:7px 13px!important;box-shadow:inset 0 1px rgba(255,255,255,.7),0 1px 1px #173e301c!important}
.primary{background:linear-gradient(#268b76,#176b59)!important;border:1px solid #145847!important;color:#fff!important}
.secondary,.row-action{background:linear-gradient(#fff,#e7efeb)!important;border:1px solid #aabdb4!important;color:#294b40!important}
.row-action.delete-action{background:linear-gradient(#fff,#f8eae8)!important;border-color:#d7b5b0!important;color:#963c35!important}
.row-actions{gap:5px!important}
.form-screen{inset:96px 0 0!important;background:rgba(31,57,49,.22)!important;padding:24px!important}
.form-screen>div:first-child{max-width:1050px!important;background:linear-gradient(#f9fcfb,#e7f0ec)!important;border:1px solid #9eafa8!important;border-bottom:0!important;padding:12px 14px!important;margin:0 auto!important}
.form-screen>section.panel{max-width:1050px!important;min-height:0!important;padding:18px!important;border-radius:0 0 3px 3px!important;border-color:#9eafa8!important}
.form-screen h2{font:600 20px "Segoe UI",Tahoma,Arial,sans-serif!important;color:#214f47!important}
.form-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:5px 18px!important}
.field{margin-bottom:12px!important}
.field label{font:600 13px "Segoe UI",Tahoma,Arial,sans-serif!important;color:#344f46!important;margin-bottom:5px!important}
.field input,.field select,.field textarea{font:14px "Segoe UI",Tahoma,Arial,sans-serif!important;min-height:36px!important;padding:7px 9px!important;border:1px solid #9eafa8!important;border-radius:2px!important;background:#fff!important;box-shadow:inset 0 1px 2px #203c3010!important;color:#243a35!important}
.field textarea{min-height:76px!important}
.field input:focus,.field select:focus,.field textarea:focus{outline:2px solid #278b75!important;outline-offset:1px!important}
.span2{grid-column:span 2!important}
.actions{align-items:center!important;padding:5px 0 2px!important}
.alert{border-radius:3px!important;border:1px solid #b6d6c5!important;font-size:13px!important}
.alert.err{border-color:#dfb6b1!important}
button:focus-visible,a:focus-visible,select:focus-visible{outline:2px solid #14796e!important;outline-offset:2px!important}
@media(max-width:750px){
 .wrap{padding:12px!important}
 .head{align-items:flex-start!important;flex-direction:column!important}
 .form-screen{inset:94px 0 0!important;padding:8px!important}
 .form-screen>div:first-child{padding:10px!important}
 .form-screen>section.panel{padding:12px!important}
 .form-grid{grid-template-columns:1fr!important}
 .span2{grid-column:auto!important}
 .actions{flex-wrap:wrap!important}
}
@media print{body{background:#fff!important}.top,.nav,.form-screen,.btn,.row-actions{display:none!important}.wrap{padding:0!important}.panel,.head{box-shadow:none!important;border:0!important}}


/* Business Master: use full available desktop width */
.wrap{width:100%!important;max-width:none!important;margin:0!important;padding-left:20px!important;padding-right:20px!important}
.form-screen>div:first-child,.form-screen>section.panel{width:100%!important;max-width:none!important}
@media(max-width:750px){.wrap{padding-left:12px!important;padding-right:12px!important}}


/* Darker Sky Green page background */
html,body{background:#c5e2da!important;color:#183b36!important}
.wrap{background:#c5e2da!important}
.form-screen{background:#c5e2da!important}
.head{background:linear-gradient(#f4faf7,#d9ece5)!important;border-color:#91b9aa!important}
.panel{background:#fbfefd!important;border-color:#91b9aa!important}
.nav{background:#e1eee8!important}
.nav>a,.nav>.menu-group>.menu-parent{color:#294d43!important}
.nav .submenu{background:#f7fcf9!important;border-color:#9ebcaf!important}
@media(prefers-reduced-motion:reduce){*{transition:none!important}}


/* Business Master — dark Sky Green background, readable light work panels */
html,body{background:#477f68!important;color:#173d30!important}
body{background-image:linear-gradient(135deg,#568d75 0%,#3d765f 48%,#2e654f 100%)!important;background-attachment:fixed!important}
.wrap{background:transparent!important}
.head{background:linear-gradient(180deg,#f8fcf9,#e2f0e8)!important;border:1px solid #9abbaa!important;box-shadow:0 2px 7px #173e3028!important}
.panel{background:#fbfefd!important;border:1px solid #91b5a2!important;box-shadow:0 3px 10px #173e3030!important}
.form-screen{background:rgba(20,55,40,.62)!important;backdrop-filter:blur(2px)}
.form-screen>div:first-child{background:linear-gradient(180deg,#f8fcf9,#dfede5)!important}
.form-screen>section.panel{background:#fbfefd!important}
.tablewrap{background:#fff!important}
thead th{background:linear-gradient(180deg,#e1f0e8,#cfe5d9)!important;color:#214b3a!important}
tbody tr:nth-child(even) td{background:#f0f7f3!important}
tbody tr:hover td{background:#dcefe4!important}

/* Deeper dark Sky Green background; keep work panels light for readability */
html,body{
 background:linear-gradient(180deg,#315b49 0%,#244a3a 52%,#183b2d 100%)!important;
 background-attachment:fixed!important;
}
body{background-image:linear-gradient(180deg,#315b49 0%,#244a3a 52%,#183b2d 100%)!important}
.wrap{background:transparent!important}

/* FINAL Business Master dark-green page treatment, including the full-screen add/edit view */
html,html body,body{
 background:#173d2d!important;
 background-image:linear-gradient(145deg,#315b49 0%,#244a3a 48%,#173d2d 100%)!important;
 background-attachment:fixed!important;
}
body .wrap,body main.wrap{background:transparent!important}
body .form-screen{
 background:linear-gradient(145deg,#315b49 0%,#244a3a 48%,#173d2d 100%)!important;
 color:#fff!important;
}
body .form-screen h2,body .form-screen .muted{color:#fff!important}
body .form-screen .panel,body .panel{background:#f8fcf9!important;color:#183b2d!important}

/* Full-viewport height for Business Master dark-green canvas */
html,body{min-height:100vh!important;height:100%!important}
body{min-height:100vh!important;display:flex!important;flex-direction:column!important}
body>.top{flex:0 0 58px}
body>.bk-main-nav,body>nav{flex:0 0 auto}
body>main.wrap{
 flex:1 0 auto!important;
 min-height:calc(100vh - 101px)!important;
 width:100%!important;
}
body .form-screen{
 top:180px!important;
 bottom:0!important;
 min-height:calc(100vh - 180px)!important;
 height:auto!important;
}
@media(max-width:760px){
 body{display:block!important;min-height:100vh!important}
 body>main.wrap{min-height:calc(100vh - 58px)!important}
 body .form-screen{top:0!important;bottom:0!important;min-height:100vh!important}
}

/* C# desktop-style separate Add/Edit window */
body .form-screen{
 position:fixed!important;
 inset:0!important;
 z-index:9999!important;
 display:flex!important;
 flex-direction:column!important;
 align-items:center!important;
 justify-content:center!important;
 gap:0!important;
 padding:28px 18px!important;
 min-height:100vh!important;
 height:100vh!important;
 overflow:auto!important;
 background:rgba(12,31,24,.68)!important;
 backdrop-filter:blur(2px)!important;
}
body .form-screen>div:first-child{
 width:min(920px,100%)!important;
 max-width:920px!important;
 min-height:54px!important;
 margin:0!important;
 padding:11px 14px!important;
 flex:0 0 auto!important;
 display:flex!important;
 align-items:center!important;
 justify-content:space-between!important;
 gap:12px!important;
 background:linear-gradient(180deg,#f8fcfa 0%,#dceae4 100%)!important;
 border:1px solid #829f92!important;
 border-bottom:1px solid #9eb5aa!important;
 border-radius:5px 5px 0 0!important;
 box-shadow:0 14px 36px rgba(0,0,0,.28)!important;
}
body .form-screen>div:first-child h2{
 margin:0 0 2px!important;
 color:#204d40!important;
 font:600 18px "Segoe UI",Tahoma,Arial,sans-serif!important;
}
body .form-screen>div:first-child .muted{
 color:#526b60!important;
 font:12px "Segoe UI",Tahoma,Arial,sans-serif!important;
}
body .form-screen>div:first-child .btn{
 min-height:30px!important;
 padding:5px 12px!important;
}
body .form-screen>section.panel{
 width:min(920px,100%)!important;
 max-width:920px!important;
 max-height:calc(100vh - 112px)!important;
 min-height:0!important;
 margin:0!important;
 padding:20px 22px!important;
 overflow:auto!important;
 background:#f7faf8!important;
 border:1px solid #829f92!important;
 border-top:0!important;
 border-radius:0 0 5px 5px!important;
 box-shadow:0 14px 36px rgba(0,0,0,.28)!important;
}
body .form-screen .form-grid{
 grid-template-columns:repeat(2,minmax(0,1fr))!important;
 gap:4px 18px!important;
}
body .form-screen .field{margin-bottom:12px!important}
body .form-screen .field input,
body .form-screen .field select,
body .form-screen .field textarea{
 min-height:37px!important;
 padding:7px 9px!important;
 font:14px "Segoe UI",Tahoma,Arial,sans-serif!important;
}
body .form-screen .field textarea{min-height:76px!important}
body .form-screen .actions{padding:5px 0 0!important}
@media(max-width:650px){
 body .form-screen{padding:10px!important;justify-content:center!important}
 body .form-screen>div:first-child,
 body .form-screen>section.panel{width:100%!important;max-width:100%!important}
 body .form-screen>section.panel{
  max-height:calc(100vh - 82px)!important;
  padding:14px!important;
 }
 body .form-screen .form-grid{grid-template-columns:1fr!important}
 body .form-screen .span2{grid-column:auto!important}
}


/* Separate C#-style Business form window — green work surface */
body .form-screen>div:first-child{
 background:linear-gradient(180deg,#34785e 0%,#245d49 100%)!important;
 border-color:#174b39!important;
 border-bottom-color:#174b39!important;
}
body .form-screen>div:first-child h2,
body .form-screen>div:first-child .muted{color:#fff!important}
body .form-screen>div:first-child .btn.secondary{
 background:linear-gradient(#f7fbf8,#dcebe2)!important;
 border:1px solid #9bb9a8!important;
 color:#244b3a!important;
}
body .form-screen>section.panel{
 background:linear-gradient(180deg,#e2f1e8 0%,#cfe6d8 100%)!important;
 border-color:#789f89!important;
 color:#1f4031!important;
}
body .form-screen .field label{color:#244b38!important}
body .form-screen .field input,
body .form-screen .field select,
body .form-screen .field textarea{
 background:#fbfefc!important;
 border-color:#91b5a0!important;
 color:#183b2d!important;
}
body .form-screen .field input:focus,
body .form-screen .field select:focus,
body .form-screen .field textarea:focus{
 border-color:#247653!important;
 box-shadow:0 0 0 2px rgba(36,118,83,.18)!important;
}


/* Dark green C# form window surface; keep entry controls high-contrast */
body .form-screen>section.panel{
 background:linear-gradient(145deg,#285b45 0%,#1d4937 55%,#173d2d 100%)!important;
 border-color:#638b73!important;
 color:#f4fbf6!important;
}
body .form-screen .field label{color:#f1faf4!important}
body .form-screen>section.panel .muted{color:#d5e9dc!important}
body .form-screen .field input,
body .form-screen .field select,
body .form-screen .field textarea{
 background:#f8fcf9!important;
 border-color:#8eb69a!important;
 color:#183b2d!important;
}
body .form-screen .actions .secondary{
 background:linear-gradient(#f7fbf8,#dcebe2)!important;
 border-color:#9bb9a8!important;
 color:#244b3a!important;
}


/* Business Master: slightly larger, easier-to-read text throughout */
body{font-size:14px!important}
.top .right a{font-size:14px!important}
.nav>a,.nav>.menu-group>.menu-parent{font-size:14px!important}
.nav .submenu a{font-size:13px!important}
.head h1{font-size:23px!important}
.muted{font-size:13px!important}
th{font-size:14px!important}
td{font-size:14px!important}
td strong{font-size:14px!important}
.btn,.row-action{font-size:14px!important}
.empty{font-size:16px!important}
.alert{font-size:14px!important}
.form-screen>div:first-child h2{font-size:20px!important}
.form-screen>div:first-child .muted{font-size:13px!important}
.form-screen .field label{font-size:14px!important}
.form-screen .field input,
.form-screen .field select,
.form-screen .field textarea{font-size:15px!important}
@media(max-width:650px){
 .nav>a,.nav>.menu-group>.menu-parent{font-size:13px!important}
 .head h1{font-size:21px!important}
}

/* Business Master: black text throughout, with light surfaces for readability */
body,body *{color:#000!important}
body .top{background:linear-gradient(#edf7f1,#d6e9dd)!important;border-bottom:2px solid #8eae9b!important}
body .top .logo,body .top .right a{color:#000!important}
body .nav{background:#edf5f0!important}
body .nav>a,body .nav>.menu-group>.menu-parent,body .nav .submenu a{color:#000!important}
body .nav .submenu{background:#f8fcf9!important}
body .head h1,body .head .muted{color:#000!important}
body .panel,body .panel *,body .tablewrap,body table,body th,body td{color:#000!important}
body .primary,body .secondary,body .row-action{color:#000!important}
body .form-screen>div:first-child{
 background:linear-gradient(#edf7f1,#d6e9dd)!important;
 border-color:#8eae9b!important;
}
body .form-screen>div:first-child h2,
body .form-screen>div:first-child .muted{color:#000!important}
body .form-screen>section.panel,
body .form-screen>section.panel *{color:#000!important}
body .form-screen .field input,
body .form-screen .field select,
body .form-screen .field textarea{color:#000!important}
body .alert,body .alert.err{color:#000!important}

/* Business Master: white navigation menu icons and labels */
body .nav>a,
body .nav>.menu-group>.menu-parent,
body .nav>a i,
body .nav>.menu-group>.menu-parent i,
body .nav .submenu a,
body .nav .submenu a i{
 color:#fff!important;
}
body .nav{
 background:#245d49!important;
 border-bottom-color:#174b39!important;
}
body .nav>a:hover,
body .nav>.menu-group>.menu-parent:hover,
body .nav .submenu a:hover{
 color:#fff!important;
 background:#34785e!important;
}
body .nav .submenu{
 background:#245d49!important;
 border-color:#174b39!important;
}
body .nav .submenu a.active{
 color:#fff!important;
 background:#34785e!important;
}

/* Business Master heading banner background */
body .head{
 background:linear-gradient(180deg,#d9eee4 0%,#bcdccc 100%)!important;
 border:1px solid #7fae96!important;
 border-left:5px solid #34785e!important;
 box-shadow:inset 0 1px #f7fffa,0 2px 6px rgba(0,35,20,.18)!important;
}
body .head h1,body .head .muted{color:#000!important}


/* Business Master page background — light Sky Green */
html,body{
 background:linear-gradient(135deg,#d9eee4 0%,#c5e2d5 52%,#b7d9c9 100%)!important;
 background-attachment:fixed!important;
}
body .wrap{background:transparent!important}
body .form-screen{
 background:rgba(35,83,62,.42)!important;
}


/* Business Master page background — requested solid CFE5D9 */
html,body,body .wrap{
 background:#cfe5d9!important;
 background-image:none!important;
}

/* Business Master: force the main content wrap to the exact requested shade */
html body main.wrap,
body main.wrap,
body > main.wrap{
  background:#cfe5d9!important;
  background-image:none!important;
}

/* Business Master buttons — requested light Sky Green */
body .btn,
body .row-action,
body .form-screen .btn{
  background:#e4f1e9!important;
  background-image:none!important;
  border:1px solid #9abbaa!important;
  color:#000!important;
  box-shadow:inset 0 1px #fff,0 1px 2px rgba(25,65,45,.12)!important;
}
body .btn:hover,
body .row-action:hover,
body .form-screen .btn:hover{
  background:#d6e9de!important;
  color:#000!important;
}

/* Business Master — complete Sky Blue color theme */
html,body,body .wrap,body main.wrap{
  background:#dceef7!important;
  background-image:none!important;
  color:#000!important;
}
body .head,
body .panel,
body .form-screen>div:first-child,
body .form-screen>section.panel,
body .tablewrap{
  background:#eaf5fb!important;
  background-image:none!important;
  border-color:#9fc5da!important;
  color:#000!important;
}
body .form-screen{
  background:rgba(72,139,177,.30)!important;
  backdrop-filter:blur(2px)!important;
}
body .nav,body .nav .submenu{
  background:#cfe7f4!important;
  border-color:#9fc5da!important;
}
body .nav>a,body .nav>.menu-group>.menu-parent,
body .nav .submenu a,body .nav i{
  color:#000!important;
}
body .nav>a:hover,body .nav>.menu-group>.menu-parent:hover,
body .nav .submenu a:hover,body .nav .submenu a.active{
  background:#b9dced!important;
  color:#000!important;
}
body .top{
  background:#cfe7f4!important;
  border-color:#9fc5da!important;
}
body .top .logo,body .top .right a{color:#000!important}
body .head h1,body .head .muted,
body .panel *,body .form-screen>div:first-child *,
body .form-screen>section.panel *{color:#000!important}
body thead th,body th{
  background:#c5e2f1!important;
  color:#000!important;
  border-color:#9fc5da!important;
}
body tbody tr td{background:#eaf5fb!important;color:#000!important}
body tbody tr:nth-child(even) td{background:#dceef8!important}
body tbody tr:hover td{background:#cfe7f4!important}
body .btn,body .row-action,body .form-screen .btn{
  background:#cfe7f4!important;
  background-image:none!important;
  border:1px solid #8fb9d1!important;
  color:#000!important;
  box-shadow:inset 0 1px #fff,0 1px 2px rgba(30,75,100,.12)!important;
}
body .btn:hover,body .row-action:hover,body .form-screen .btn:hover{
  background:#b9dced!important;color:#000!important;
}
body .field input,body .field select,body .field textarea{
  background:#f5fbff!important;
  border-color:#9fc5da!important;
  color:#000!important;
}
body .field label{color:#000!important}
body .alert,body .alert.err{
  background:#d7ecf7!important;
  border-color:#9fc5da!important;
  color:#000!important;
}


/* Business Master: keep the full page wrapper sky blue */
html,body,body .wrap,body main.wrap{
  background:#dceef7!important;
  background-color:#dceef7!important;
  color:#000!important;
}


/* Business Master list: larger, easy-to-read table text */
body .tablewrap table{
  font-size:18px!important;
}
body .tablewrap thead th{
  font-size:17px!important;
  font-weight:750!important;
  padding:13px 12px!important;
  line-height:1.5!important;
}
body .tablewrap tbody td{
  font-size:17px!important;
  padding:13px 12px!important;
  line-height:1.55!important;
  vertical-align:middle!important;
}
body .tablewrap tbody td strong{
  font-size:18px!important;
  font-weight:750!important;
}
body .tablewrap .row-action{
  font-size:16px!important;
  min-height:42px!important;
  padding:8px 12px!important;
}
@media(max-width:760px){
  body .tablewrap table{font-size:16px!important}
  body .tablewrap thead th{font-size:16px!important}
  body .tablewrap tbody td{font-size:16px!important;padding:11px 10px!important}
  body .tablewrap tbody td strong{font-size:17px!important}
}

/* Business Master form: full-screen workspace and larger readable controls */
body .form-screen{
  position:fixed!important;inset:0!important;width:100vw!important;height:100dvh!important;
  min-height:100dvh!important;padding:0!important;gap:0!important;
  align-items:stretch!important;justify-content:flex-start!important;
  overflow:auto!important;background:#dceef7!important;backdrop-filter:none!important;
}
body .form-screen>div:first-child{
  width:100%!important;max-width:none!important;min-height:76px!important;
  flex:0 0 auto!important;margin:0!important;padding:16px 28px!important;
  border:0!important;border-bottom:2px solid #8fb9d1!important;border-radius:0!important;
  box-shadow:none!important;background:#cfe7f4!important;
}
body .form-screen>div:first-child h2{font-size:26px!important}
body .form-screen>div:first-child .muted{font-size:17px!important}
body .form-screen>div:first-child .btn{font-size:17px!important;min-height:44px!important;padding:9px 18px!important}
body .form-screen>section.panel{
  width:100%!important;max-width:none!important;max-height:none!important;min-height:calc(100dvh - 76px)!important;
  flex:1 0 auto!important;margin:0!important;padding:32px clamp(20px,4vw,64px)!important;
  overflow:visible!important;border:0!important;border-radius:0!important;box-shadow:none!important;
  background:#eaf5fb!important;
}
body .form-screen .form-grid{
  width:100%!important;max-width:1500px!important;margin:0 auto!important;
  grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:18px 28px!important;
}
body .form-screen .field{margin-bottom:18px!important}
body .form-screen .field label{font-size:18px!important;font-weight:750!important;margin-bottom:10px!important}
body .form-screen .field input,
body .form-screen .field select,
body .form-screen .field textarea{
  width:100%!important;min-height:54px!important;padding:13px 16px!important;
  font:18px system-ui,Arial,sans-serif!important;border:1px solid #82b2cc!important;border-radius:7px!important;
}
body .form-screen .field textarea{min-height:140px!important}
body .form-screen .actions{gap:14px!important;padding-top:8px!important}
body .form-screen .actions .btn{font-size:18px!important;min-height:50px!important;padding:12px 24px!important}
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
}
</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=3">
<style id="business-master-primary-button-sky-blue">
/* Final override: Business Master primary actions must stay Sky Blue. */
body a.btn.primary,
body button.btn.primary,
body .form-screen a.btn.primary,
body .form-screen button.btn.primary {
  background: #cfe7f4 !important;
  background-color: #cfe7f4 !important;
  background-image: none !important;
  border: 1px solid #8fb9d1 !important;
  color: #000 !important;
  box-shadow: inset 0 1px #fff, 0 1px 2px rgba(30,75,100,.12) !important;
}
body a.btn.primary:hover,
body button.btn.primary:hover,
body .form-screen a.btn.primary:hover,
body .form-screen button.btn.primary:hover {
  background: #b9dced !important;
  background-color: #b9dced !important;
  background-image: none !important;
  color: #000 !important;
  border-color: #7eafc8 !important;
}
</style>
</head><body><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></span></header><?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap"><div class="head"><div><h1>Business Master</h1></div><div><span class="muted"><?=count($items)?> businesses</span> &nbsp; <a class="btn primary" href="/businesses.php?add=1"><i class="bi bi-plus-lg"></i> Add Business</a></div></div>
<?php if($notice):?><div class="alert"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="alert err"><?=bk_e($error)?></div><?php endif;?>
<section class="panel"><?php if(!$items):?><div class="empty">No businesses found. Add your first business.</div><?php else:?><div class="tablewrap"><table><thead><tr><th>Business Name</th><th>Business Type</th><th>Phone</th><th>Email</th><th>GSTIN</th><th>Address</th><th>Branches</th><th>Actions</th></tr></thead><tbody><?php foreach($items as $it):?><tr><td><strong><?=bk_e($it['business_name'])?></strong></td><td><?=bk_e($it['business_type']?:'—')?></td><td><?=bk_e($it['phone']?:'—')?></td><td><?=bk_e($it['email']?:'—')?></td><td><?=bk_e($it['gstin']?:'—')?></td><td class="address"><?=bk_e($it['address']?:'—')?></td><td><?= (int)$it['branch_count']?></td><td><div class="row-actions"><a class="row-action edit-action" href="/businesses.php?edit=<?=(int)$it['id']?>"><i class="bi bi-pencil"></i><span>Edit</span></a><form method="post" onsubmit="return confirm('Are you sure you want to delete this business? Linked records will be kept safe and may block deletion.');"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$it['id']?>"><button class="row-action delete-action" type="submit"><i class="bi bi-trash3"></i><span>Delete</span></button></form></div></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section></main>
<?php if($show):?><div class="form-screen"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px"><div><h2 style="margin:0 0 5px"><?= $editing?'Edit Business':'Add Business'?></h2><div class="muted">Business details</div></div><a class="btn secondary" href="/businesses.php">Close</a></div><section class="panel"><form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>"><input type="hidden" name="action" value="save"><div class="form-grid">
<div class="field span2"><label>Business Name *</label><input name="business_name" required maxlength="180" value="<?=bk_e($editing['business_name']??$_POST['business_name']??'')?>"></div>
<div class="field"><label>Business Type *</label><select name="business_type" required>
<?php $businessTypes=['Retail / General Store','Clothing / Garments','Grocery / Food Store','Restaurant / Cafe','Electronics / Electrical','Hardware / Sanitary','Mobile / Computer','Medical / Pharmacy','Wholesale / Distribution','Manufacturing','Service / Repair','Other']; $currentType=$editing['business_type']??$_POST['business_type']??''; ?>
<option value="">Select Business Type</option><?php foreach($businessTypes as $bt):?><option value="<?=bk_e($bt)?>" <?=($currentType===$bt?'selected':'')?>><?=bk_e($bt)?></option><?php endforeach;?>
</select></div>
<div class="field"><label>Phone</label><input name="phone" maxlength="25" value="<?=bk_e($editing['phone']??$_POST['phone']??'')?>"></div>
<div class="field"><label>Email</label><input type="email" name="email" maxlength="190" value="<?=bk_e($editing['email']??$_POST['email']??'')?>"></div>
<div class="field"><label>GSTIN</label><input name="gstin" maxlength="15" value="<?=bk_e($editing['gstin']??$_POST['gstin']??'')?>"></div>
<div class="field span2"><label>Business Address</label><textarea name="address" maxlength="255"><?=bk_e($editing['address']??$_POST['address']??'')?></textarea></div>
<div class="actions"><button class="btn primary" type="submit"><?= $editing?'Update Business':'Save Business'?></button><a class="btn secondary" href="/businesses.php">Cancel</a></div></div></form></section></div><?php endif;?>
<script src="/includes/analytics.js" defer></script><script src="/assets/js/mobile-nav.js?v=1" defer></script><script src="/assets/js/mobile-cards.js?v=1" defer></script>

</body></html>