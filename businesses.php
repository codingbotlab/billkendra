<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login(); $uid=(int)$user['id']; $db=bk_db();
require_once __DIR__ . '/includes/subscriptions.php'; bk_subscription_schema($db);
$businessExtraColumns=['contact_person'=>'VARCHAR(120) DEFAULT NULL','alternate_phone'=>'VARCHAR(25) DEFAULT NULL','website'=>'VARCHAR(190) DEFAULT NULL','address_line2'=>'VARCHAR(255) DEFAULT NULL','city'=>'VARCHAR(100) DEFAULT NULL','district'=>'VARCHAR(100) DEFAULT NULL','state'=>'VARCHAR(100) DEFAULT NULL','pincode'=>'VARCHAR(12) DEFAULT NULL','landmark'=>'VARCHAR(180) DEFAULT NULL','country'=>"VARCHAR(100) DEFAULT 'India'",'logo_path'=>'VARCHAR(255) DEFAULT NULL','is_active'=>'TINYINT(1) NOT NULL DEFAULT 1'];
foreach($businessExtraColumns as $column=>$definition){$check=$db->query("SHOW COLUMNS FROM bk_businesses LIKE '".$db->real_escape_string($column)."'");if($check&&$check->num_rows===0){$db->query("ALTER TABLE bk_businesses ADD COLUMN ".$column." ".$definition);}}

$error=''; $notice=isset($_GET['saved'])?'Business details saved successfully.':(isset($_GET['deleted'])?'Business deleted successfully.':''); $editId=(int)($_GET['edit']??0); $editing=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf()){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $action=(string)($_POST['action']??'save');
 if($action==='toggle_status'){
  $toggleId=(int)($_POST['id']??0);$newStatus=(int)($_POST['is_active']??0);
  $s=$db->prepare('UPDATE bk_businesses SET is_active=? WHERE id=? AND user_id=?');
  if($s){$s->bind_param('iii',$newStatus,$toggleId,$uid);$ok=$s->execute();$s->close();}else{$ok=false;}
  if($ok && $newStatus===0){$child=$db->prepare('UPDATE bk_branches SET is_active=0 WHERE business_id=? AND user_id=?');if($child){$child->bind_param('ii',$toggleId,$uid);$ok=$child->execute();$child->close();}else{$ok=false;}}
  header('Content-Type: application/json; charset=utf-8');echo json_encode(['success'=>$ok,'is_active'=>$newStatus,'message'=>$ok?'Status updated.':'Could not update status.']);exit;
 }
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
 $contactPerson=trim((string)($_POST['contact_person']??'')); $alternatePhone=trim((string)($_POST['alternate_phone']??'')); $website=trim((string)($_POST['website']??'')); $addressLine2=trim((string)($_POST['address_line2']??'')); $city=trim((string)($_POST['city']??'')); $district=trim((string)($_POST['district']??'')); $state=trim((string)($_POST['state']??'')); $pincode=trim((string)($_POST['pincode']??'')); $landmark=trim((string)($_POST['landmark']??'')); $country=trim((string)($_POST['country']??'India')); $logoPath=''; $oldLogoPath=''; if($id>0){$old=$db->prepare('SELECT logo_path FROM bk_businesses WHERE id=? AND user_id=? LIMIT 1');if($old){$old->bind_param('ii',$id,$uid);$old->execute();$oldRow=$old->get_result()->fetch_assoc();$oldLogoPath=(string)($oldRow['logo_path']??'');$old->close();}}
 if(!empty($_FILES['business_logo']['name'])&&is_uploaded_file($_FILES['business_logo']['tmp_name'])){if((int)$_FILES['business_logo']['size']>2097152){$error='Business logo must be 2 MB or smaller.';}else{$mime=(new finfo(FILEINFO_MIME_TYPE))->file($_FILES['business_logo']['tmp_name']);$extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];if(!isset($extensions[$mime])){$error='Upload logo as JPG, PNG or WEBP.';}else{$dir=__DIR__.'/uploads/business-logos';if(!is_dir($dir)&&!mkdir($dir,0755,true)&&!is_dir($dir)){$error='Could not create logo upload folder.';}else{$fileName='business_'.$uid.'_'.bin2hex(random_bytes(8)).'.'.$extensions[$mime];if(move_uploaded_file($_FILES['business_logo']['tmp_name'],$dir.'/'.$fileName))$logoPath='/uploads/business-logos/'.$fileName;else $error='Business logo upload failed.';}}}}

 if($name==='') $error='Business name is required.';
 elseif($state==='') $error='State / Province is required.';
 elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)) $error='Enter a valid email address.';
 elseif($website!==''&&!filter_var($website,FILTER_VALIDATE_URL)) $error='Enter a valid website URL including https://.';
 elseif($pincode!==''&&!preg_match('/^[0-9]{4,12}$/',$pincode)) $error='Enter a valid PIN code.';
 elseif($gstin!==''&&!preg_match('/^[0-9A-Z]{15}$/',$gstin)) $error='GSTIN must contain 15 letters/numbers.';
 elseif($id===0 && !bk_subscription_limit_status($db,$uid,'branches')['allowed']) $error='Your current plan has reached its branch limit. Upgrade your plan before creating another business or branch.';
 else{
  if($id>0){$sql='UPDATE bk_businesses SET business_name=?,business_type=?,phone=?,email=?,gstin=?,address=?,contact_person=?,alternate_phone=?,website=?,address_line2=?,city=?,district=?,state=?,pincode=?,landmark=?,country=?'.($logoPath!==''?',logo_path=?':'').' WHERE id=? AND user_id=?';$s=$db->prepare($sql);if(!$s){$error='Could not prepare business update.';}else{if($logoPath!=='')$s->bind_param('sssssssssssssssssii',$name,$type,$phone,$email,$gstin,$address,$contactPerson,$alternatePhone,$website,$addressLine2,$city,$district,$state,$pincode,$landmark,$country,$logoPath,$id,$uid);else $s->bind_param('ssssssssssssssssii',$name,$type,$phone,$email,$gstin,$address,$contactPerson,$alternatePhone,$website,$addressLine2,$city,$district,$state,$pincode,$landmark,$country,$id,$uid);if($s->execute()){$notice='Business updated.';if($logoPath!==''&&$oldLogoPath!==''&&$oldLogoPath!==$logoPath&&str_starts_with($oldLogoPath,'/uploads/business-logos/')){$oldFile=__DIR__.'/uploads/business-logos/'.basename($oldLogoPath);if(is_file($oldFile))@unlink($oldFile);}}else{$error='Could not update business. Please try again.';}$s->close();}}
  else{$s=$db->prepare('INSERT INTO bk_businesses (user_id,business_name,business_type,phone,email,gstin,address,contact_person,alternate_phone,website,address_line2,city,district,state,pincode,landmark,country,logo_path) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');if(!$s){$error='Could not prepare business creation.';}else{$s->bind_param('isssssssssssssssss',$uid,$name,$type,$phone,$email,$gstin,$address,$contactPerson,$alternatePhone,$website,$addressLine2,$city,$district,$state,$pincode,$landmark,$country,$logoPath);if($s->execute()){$newId=(int)$db->insert_id;$s->close();$bn=$name.' - Main Branch';$br=$db->prepare('INSERT INTO bk_branches (user_id,business_id,branch_name,phone,email,gstin,address) VALUES (?,?,?,?,?,?,?)');if($br){$br->bind_param('issssss',$uid,$newId,$bn,$phone,$email,$gstin,$address);$br->execute();$br->close();}$notice='Business and its main branch created.';}else{$s->close();$error='Could not create business.';}}}
  if($error===''){header('Location: /businesses.php?saved=1',true,303);exit;}
 }
 }
}
if($editId){$s=$db->prepare('SELECT * FROM bk_businesses WHERE id=? AND user_id=?');$s->bind_param('ii',$editId,$uid);$s->execute();$editing=$s->get_result()->fetch_assoc();$s->close();if(!$editing)$editId=0;}
$s=$db->prepare('SELECT b.*,(SELECT COUNT(*) FROM bk_branches br WHERE br.business_id=b.id AND br.user_id=b.user_id) AS branch_count FROM bk_businesses b WHERE b.user_id=? ORDER BY b.id');$s->bind_param('i',$uid);$s->execute();$res=$s->get_result();$items=[];while($r=$res->fetch_assoc())$items[]=$r;$s->close();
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
.wrap{width:100%;max-width:none;margin:0;padding:18px 20px;background:#dceef7!important}
.head{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:14px;padding:12px 15px;background:linear-gradient(#fafdff,#d8ebf6);border:1px solid #9fc5da;border-radius:4px;box-shadow:inset 0 1px #fff,0 2px 5px #31576c18}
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
 .wrap{padding:10px}.head{align-items:flex-start;padding:10px}.head>div:last-child{width:100%}
 .form-screen>div:first-child{min-height:62px;padding:10px 12px}.form-screen>div:first-child h2{font-size:19px}
 .form-screen>section.panel{min-height:calc(100dvh - 62px);padding:14px}
 .form-grid{grid-template-columns:1fr;gap:2px}.span2{grid-column:auto}
 .field label{font-size:13px}.field input,.field select,.field textarea{font-size:14px;min-height:42px}
 .actions{flex-wrap:wrap}.actions .btn{flex:1 1 130px;text-align:center}
 .row-actions{flex-wrap:wrap}
}
@media print{html,body,.wrap{background:#fff!important}.top,.nav,.form-screen,.btn,.row-actions{display:none!important}.wrap{padding:0}.panel,.head{box-shadow:none;border:0}}

.business-panel{padding:14px}.business-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,360px),1fr));gap:14px}.business-card{min-width:0;background:linear-gradient(#fff,#f4f9fc);border:1px solid #9fc5da;border-radius:6px;box-shadow:inset 0 1px #fff,0 2px 6px #31576c18;overflow:hidden}.business-card.is-inactive{opacity:.48;filter:grayscale(.85);transition:opacity .2s,filter .2s}.business-card-logo{width:100%;height:150px;display:flex;align-items:center;justify-content:center;padding:10px 14px;background:#fff;border-bottom:1px solid #c5dce9;overflow:hidden}.business-card-logo img{display:block;width:100%;height:100%;object-fit:fill}.business-card-head{display:flex;align-items:center;gap:11px;padding:14px 15px;background:linear-gradient(#fafdff,#dceef7);border-bottom:1px solid #c5dce9}.business-mark{width:42px;height:42px;flex:0 0 42px;display:grid;place-items:center;border:1px solid #9fc5da;border-radius:5px;background:#eaf5fb;color:#174b68;font-size:20px;overflow:hidden}.business-mark img{width:100%;height:100%;object-fit:fill;background:#fff}.business-title{display:flex;flex:1;min-width:0;flex-direction:column;gap:4px}.business-title strong{color:#102b3b;font-size:16px;overflow-wrap:anywhere}.business-title span{color:#526b79;font-size:12px}.branch-count{flex:0 0 auto;padding:6px 8px;border:1px solid #a9c8d9;border-radius:4px;background:#fff;color:#174b68;font-size:11px;font-weight:700;white-space:nowrap}.business-details{display:grid;grid-template-columns:1fr 1fr;gap:12px 16px;padding:15px}.business-details[hidden]{display:none!important}.business-detail{display:flex;align-items:flex-start;gap:8px;min-width:0;color:#263f4d;font-size:13px;overflow-wrap:anywhere}.business-detail i{flex:0 0 15px;color:#367493;font-size:14px}.business-detail span{min-width:0}.business-detail small{display:block;margin:0 0 3px;color:#617987;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.35px}.business-detail a{color:#17658b;text-decoration:underline;overflow-wrap:anywhere}.address-detail{grid-column:1/-1}.business-card-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:11px 15px;background:#edf6fb;border-top:1px solid #d2e4ee;justify-content:space-between}.business-card-actions form{display:inline-flex;margin:0}.status-toggle{display:inline-flex;align-items:center;gap:8px;margin-right:auto;cursor:pointer;font-weight:700;color:#24536b;font-size:12px}.status-toggle input{position:absolute;opacity:0;width:1px;height:1px}.status-switch{position:relative;width:38px;height:21px;border-radius:20px;background:#aab8c1;transition:background .18s;flex:0 0 38px}.status-switch:after{content:"";position:absolute;top:3px;left:3px;width:15px;height:15px;border-radius:50%;background:#fff;box-shadow:0 1px 3px #0003;transition:transform .18s}.status-toggle input:checked+.status-switch{background:#198754}.status-toggle input:checked+.status-switch:after{transform:translateX(17px)}.status-toggle input:focus-visible+.status-switch{outline:2px solid #438eb8;outline-offset:2px}.status-toggle.is-saving{opacity:.55;pointer-events:none}.status-toggle.is-error .status-switch{background:#b42318}.business-card-actions .row-action{min-height:33px;padding:6px 10px;font-size:12px}
@media(max-width:520px){.business-panel{padding:9px}.business-grid{grid-template-columns:1fr;gap:10px}.business-card-head{padding:12px}.business-details{grid-template-columns:1fr;gap:10px;padding:12px}.address-detail{grid-column:auto}.business-card-actions{padding:10px 12px}.business-card-actions .row-action{flex:1;justify-content:center}}

/* Responsive Add/Edit Business form */
.form-screen{overflow-x:hidden!important;overflow-y:auto!important;-webkit-overflow-scrolling:touch}
.form-screen>div:first-child{position:sticky;top:0;z-index:5;flex-wrap:wrap;min-width:0}
.form-screen>div:first-child>div{min-width:0}
.form-screen>div:first-child .btn{flex:0 0 auto}
.form-screen>section.panel{min-width:0;overflow:visible}
.form-screen>section.panel form{width:100%;max-width:1500px;margin:0 auto}
.form-grid{grid-template-columns:repeat(2,minmax(0,1fr));column-gap:clamp(12px,2vw,28px);row-gap:8px}
.form-grid>.field{min-width:0}
.form-grid>.field input,.form-grid>.field select,.form-grid>.field textarea{display:block;max-width:100%;min-width:0}
.form-grid>.field input[type=file]{width:100%;padding:7px;background:#fff}
.form-grid>.actions{grid-column:1/-1;flex-wrap:wrap}
@media (min-width:1100px){
 .form-screen>section.panel{padding:24px clamp(24px,4vw,64px)}
 .form-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:12px 22px}
 .form-grid>.field.span2{grid-column:span 2}
 .form-grid>.actions{grid-column:1/-1}
}
@media (max-width:760px){
 .form-screen{position:fixed;inset:0;width:100%;height:100%;height:100dvh;min-height:0;padding:0}
 .form-screen>div:first-child{min-height:58px;padding:9px 12px;gap:8px}
 .form-screen>div:first-child h2{font-size:18px;line-height:1.2}
 .form-screen>div:first-child .muted{font-size:12px}
 .form-screen>section.panel{width:100%;min-height:0;padding:12px 12px 24px}
 .form-screen>section.panel form{max-width:none}
 .form-grid{width:100%;grid-template-columns:minmax(0,1fr);gap:0}
 .form-grid>.field,.form-grid>.field.span2{grid-column:1;min-width:0;margin-bottom:11px}
 .form-grid>.field label{font-size:13px;margin-bottom:5px}
 .form-grid>.field input,.form-grid>.field select,.form-grid>.field textarea{width:100%;min-height:44px;font-size:16px;padding:10px}
 .form-grid>.field textarea{min-height:88px}
 .form-grid>.field input[type=file]{font-size:14px;padding:8px}
 .form-grid>.actions{grid-column:1;display:grid;grid-template-columns:1fr 1fr;gap:8px;padding:10px 0 4px}
 .form-grid>.actions .btn{width:100%;min-height:44px;padding:9px 8px;white-space:normal}
}
@media (max-width:380px){
 .form-screen>div:first-child{align-items:flex-start}
 .form-screen>div:first-child .btn{min-height:34px;padding:6px 9px;font-size:12px}
 .form-grid>.actions{grid-template-columns:1fr}
}

/* Mobile-first override for the Business Add/Edit screen */
@media only screen and (max-width:767px){
 html,body{width:100%!important;max-width:100%!important;overflow-x:hidden!important}
 .form-screen{
  position:fixed!important;inset:0!important;display:flex!important;
  width:100%!important;height:100vh!important;height:100dvh!important;
  min-height:0!important;max-height:100dvh!important;
  padding:0!important;margin:0!important;overflow-y:auto!important;overflow-x:hidden!important;
  align-items:stretch!important;justify-content:flex-start!important;
  -webkit-overflow-scrolling:touch!important;
 }
 .form-screen>div:first-child{
  position:sticky!important;top:0!important;z-index:20!important;
  display:flex!important;width:100%!important;min-height:56px!important;height:auto!important;
  flex:0 0 auto!important;align-items:center!important;justify-content:space-between!important;
  gap:8px!important;padding:8px 10px!important;margin:0!important;box-sizing:border-box!important;
 }
 .form-screen>div:first-child h2{font-size:17px!important;line-height:1.2!important}
 .form-screen>div:first-child .muted{font-size:11px!important}
 .form-screen>div:first-child .btn{min-height:36px!important;padding:6px 10px!important;font-size:12px!important}
 .form-screen>section.panel{
  display:block!important;width:100%!important;min-width:0!important;
  min-height:0!important;height:auto!important;flex:1 0 auto!important;
  padding:12px 10px 26px!important;margin:0!important;overflow:visible!important;
  box-sizing:border-box!important;
 }
 .form-screen>section.panel form{display:block!important;width:100%!important;max-width:none!important;margin:0!important}
 .form-screen .form-grid{
  display:grid!important;width:100%!important;max-width:none!important;
  grid-template-columns:minmax(0,1fr)!important;gap:0!important;margin:0!important;
 }
 .form-screen .form-grid>.field,
 .form-screen .form-grid>.field.span2{
  display:block!important;grid-column:1/-1!important;
  width:100%!important;min-width:0!important;max-width:100%!important;
  margin:0 0 12px!important;padding:0!important;
 }
 .form-screen .form-grid>.field label{
  display:block!important;width:100%!important;margin:0 0 5px!important;
  font-size:13px!important;line-height:1.35!important;
 }
 .form-screen .form-grid>.field input:not([type=file]),
 .form-screen .form-grid>.field select,
 .form-screen .form-grid>.field textarea{
  display:block!important;width:100%!important;min-width:0!important;max-width:100%!important;
  min-height:44px!important;height:auto!important;padding:10px 11px!important;
  margin:0!important;font-size:16px!important;box-sizing:border-box!important;
 }
 .form-screen .form-grid>.field textarea{min-height:88px!important;resize:vertical!important}
 .form-screen .form-grid>.field input[type=file]{
  display:block!important;width:100%!important;max-width:100%!important;
  min-height:44px!important;padding:8px!important;font-size:14px!important;
  white-space:normal!important;box-sizing:border-box!important;
 }
 .form-screen .form-grid>.field small{display:block;overflow-wrap:anywhere}
 .form-screen .form-grid>.actions{
  display:grid!important;grid-column:1/-1!important;
  grid-template-columns:repeat(2,minmax(0,1fr))!important;
  width:100%!important;gap:8px!important;padding:8px 0 0!important;
 }
 .form-screen .form-grid>.actions .btn{
  display:flex!important;width:100%!important;min-width:0!important;
  min-height:46px!important;justify-content:center!important;
  padding:9px 6px!important;white-space:normal!important;text-align:center!important;
 }
}
@media only screen and (max-width:360px){
 .form-screen .form-grid>.actions{grid-template-columns:minmax(0,1fr)!important}
}

/* Keep Update/Save and Cancel permanently reachable on small screens */
@media only screen and (max-width:767px){
 .form-screen>section.panel{padding-bottom:104px!important}
 .form-screen .form-grid>.actions{
  position:fixed!important;left:0!important;right:0!important;bottom:0!important;
  z-index:10050!important;display:grid!important;
  grid-template-columns:repeat(2,minmax(0,1fr))!important;
  width:100%!important;box-sizing:border-box!important;
  margin:0!important;padding:10px 12px calc(10px + env(safe-area-inset-bottom,0px))!important;
  background:#cfe7f4!important;border-top:1px solid #8fb9d1!important;
  box-shadow:0 -4px 14px #23485b24!important;
 }
 .form-screen .form-grid>.actions .btn{
  display:flex!important;width:100%!important;min-width:0!important;
  min-height:46px!important;margin:0!important;justify-content:center!important;
  align-items:center!important;font-size:14px!important;
 }
}
@media only screen and (max-width:360px){
 .form-screen .form-grid>.actions{grid-template-columns:repeat(2,minmax(0,1fr))!important;padding-left:8px!important;padding-right:8px!important}
 .form-screen .form-grid>.actions .btn{font-size:12px!important;padding-left:4px!important;padding-right:4px!important}
}
</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=3">

</head><body><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><span class="right"><a href="/logout.php"><?=bk_e($user['name']??'Account')?> · Logout</a></span></header><?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap"><div class="head"><div><h1>Business Master</h1></div><div><span class="muted"><?=count($items)?> businesses</span> &nbsp; <a class="btn primary" href="/businesses.php?add=1"><i class="bi bi-plus-lg"></i> Add Business</a></div></div>
<?php if($notice):?><div class="alert"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="alert err"><?=bk_e($error)?></div><?php endif;?>
<section class="panel business-panel"><?php if(!$items):?><div class="empty">No businesses found. Add your first business.</div><?php else:?><div class="business-grid"><?php foreach($items as $it):?><article class="business-card <?=((int)($it['is_active']??1)===1?'':'is-inactive')?>"><?php if(!empty($it['logo_path'])):?><div class="business-card-logo"><img src="<?=bk_e($it['logo_path'])?>" alt="<?=bk_e($it['business_name'])?> logo" onerror="this.style.display='none';this.parentElement.innerHTML='<i class=&quot;bi bi-building&quot; style=&quot;font-size:42px;color:#6b8797&quot; aria-label=&quot;Logo unavailable&quot;&gt;</i>'"></div><?php endif;?><div class="business-card-head"><div class="business-mark"><i class="bi bi-building"></i></div><div class="business-title"><strong><?=bk_e($it['business_name'])?></strong><span><?=bk_e($it['business_type']?:'Other')?></span></div><a class="branch-count" href="/branches.php?business_id=<?=(int)$it['id']?>"><i class="bi bi-diagram-3"></i> <?= (int)$it['branch_count']?> Branches</a><label class="status-toggle"><input class="business-status-toggle" type="checkbox" role="switch" data-id="<?=(int)$it['id']?>" <?=((int)($it['is_active']??1)===1?'checked':'')?>><span class="status-switch"></span><span class="status-label"><?=((int)($it['is_active']??1)===1?'Active':'Inactive')?></span></label></div><div class="business-card-actions"><button class="row-action business-view-toggle" type="button" aria-expanded="false"><i class="bi bi-eye"></i><span>View</span></button><a class="row-action edit-action" href="/businesses.php?edit=<?=(int)$it['id']?>"><i class="bi bi-pencil"></i><span>Edit</span></a><form method="post" onsubmit="return confirm('Are you sure you want to delete this business? Linked records will be kept safe and may block deletion.');"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$it['id']?>"><button class="row-action delete-action" type="submit"><i class="bi bi-trash3"></i><span>Delete</span></button></form></div><div class="business-details" hidden>
<div class="business-detail"><i class="bi bi-telephone"></i><span><small>Phone</small><?=bk_e($it['phone']?:'—')?></span></div>
<div class="business-detail"><i class="bi bi-envelope"></i><span><small>Email</small><?=bk_e($it['email']?:'—')?></span></div>
<div class="business-detail"><i class="bi bi-receipt"></i><span><small>GSTIN</small><?=bk_e($it['gstin']?:'Not added')?></span></div>
<div class="business-detail"><i class="bi bi-person"></i><span><small>Contact Person</small><?=bk_e($it['contact_person']?:'—')?></span></div>
<div class="business-detail"><i class="bi bi-phone"></i><span><small>Alternate Phone</small><?=bk_e($it['alternate_phone']?:'—')?></span></div>
<div class="business-detail"><i class="bi bi-globe"></i><span><small>Website</small><?php if(!empty($it['website'])):?><a href="<?=bk_e($it['website'])?>" target="_blank" rel="noopener noreferrer"><?=bk_e($it['website'])?></a><?php else:?>—<?php endif;?></span></div>
<div class="business-detail address-detail"><i class="bi bi-geo-alt"></i><span><small>Business Address</small><?=bk_e($it['address']?:'—')?></span></div>
<div class="business-detail address-detail"><i class="bi bi-signpost"></i><span><small>Address Line 2</small><?=bk_e($it['address_line2']?:'—')?></span></div>
<div class="business-detail"><i class="bi bi-buildings"></i><span><small>City</small><?=bk_e($it['city']?:'—')?></span></div>
<div class="business-detail"><i class="bi bi-map"></i><span><small>District</small><?=bk_e($it['district']?:'—')?></span></div>
<div class="business-detail"><i class="bi bi-pin-map"></i><span><small>State / Province</small><?=bk_e($it['state']?:'—')?></span></div>
<div class="business-detail"><i class="bi bi-mailbox"></i><span><small>PIN Code</small><?=bk_e($it['pincode']?:'—')?></span></div>
<div class="business-detail"><i class="bi bi-signpost-2"></i><span><small>Landmark</small><?=bk_e($it['landmark']?:'—')?></span></div>
<div class="business-detail"><i class="bi bi-globe-asia-australia"></i><span><small>Country</small><?=bk_e($it['country']?:'India')?></span></div>
</div></article><?php endforeach;?></div><?php endif;?></section></main>
<?php if($show):?><div class="form-screen"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px"><div><h2 style="margin:0 0 5px"><?= $editing?'Edit Business':'Add Business'?></h2><div class="muted">Business details</div></div><a class="btn secondary" href="/businesses.php">Close</a></div><section class="panel"><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>"><input type="hidden" name="action" value="save"><div class="form-grid">
<div class="field span2"><label>Business Name *</label><input name="business_name" required maxlength="180" value="<?=bk_e($editing['business_name']??$_POST['business_name']??'')?>"></div>
<div class="field"><label>Business Type *</label><select name="business_type" required>
<?php $businessTypes=['Retail / General Store','Clothing / Garments','Grocery / Food Store','Restaurant / Cafe','Electronics / Electrical','Hardware / Sanitary','Mobile / Computer','Medical / Pharmacy','Wholesale / Distribution','Manufacturing','Service / Repair','Other']; $currentType=$editing['business_type']??$_POST['business_type']??''; ?>
<option value="">Select Business Type</option><?php foreach($businessTypes as $bt):?><option value="<?=bk_e($bt)?>" <?=($currentType===$bt?'selected':'')?>><?=bk_e($bt)?></option><?php endforeach;?>
</select></div>
<div class="field"><label>Phone</label><input name="phone" maxlength="25" value="<?=bk_e($editing['phone']??$_POST['phone']??'')?>"></div>
<div class="field"><label>Email</label><input type="email" name="email" maxlength="190" value="<?=bk_e($editing['email']??$_POST['email']??'')?>"></div>
<div class="field"><label>GSTIN</label><input name="gstin" maxlength="15" value="<?=bk_e($editing['gstin']??$_POST['gstin']??'')?>"></div>
<div class="field span2"><label>Business Address</label><textarea name="address" maxlength="255"><?=bk_e($editing['address']??$_POST['address']??'')?></textarea></div>
<div class="field"><label>Contact Person Name</label><input name="contact_person" maxlength="120" value="<?=bk_e($editing['contact_person']??$_POST['contact_person']??'')?>"></div>
<div class="field"><label>Alternate Phone</label><input name="alternate_phone" maxlength="25" value="<?=bk_e($editing['alternate_phone']??$_POST['alternate_phone']??'')?>"></div>
<div class="field"><label>Website</label><input type="url" name="website" placeholder="https://example.com" maxlength="190" value="<?=bk_e($editing['website']??$_POST['website']??'')?>"></div>
<div class="field"><label>Business Logo (JPG, PNG, WEBP · Max 2 MB)</label><input type="file" name="business_logo" accept="image/jpeg,image/png,image/webp"><?php if(!empty($editing['logo_path'])):?><small>Current logo: <a href="<?=bk_e($editing['logo_path'])?>" target="_blank" rel="noopener">View logo</a></small><?php endif;?></div>
<div class="field span2"><label>Address Line 2</label><input name="address_line2" maxlength="255" value="<?=bk_e($editing['address_line2']??$_POST['address_line2']??'')?>"></div>
<div class="field"><label>City</label><?php $currentCity=$editing['city']??$_POST['city']??''; ?><select id="business-city-select" aria-label="Select city"><option value="">Select City</option></select><input id="business-city-manual" name="city" maxlength="100" placeholder="Enter city" value="<?=bk_e($currentCity)?>" style="display:none"></div>
<div class="field"><label>District</label><?php $currentDistrict=$editing['district']??$_POST['district']??''; ?><select id="business-district-select" aria-label="Select district"><option value="">Select District</option></select><input id="business-district-manual" name="district" maxlength="100" placeholder="Enter district" value="<?=bk_e($currentDistrict)?>" style="display:none"></div>
<div class="field"><label>State / Province</label><?php $currentState=$editing['state']??$_POST['state']??''; ?><select id="business-state-select" aria-label="Select state or province" required><option value="">Select State / Province</option></select><input id="business-state-manual" name="state" maxlength="100" required placeholder="Enter state / province" value="<?=bk_e($currentState)?>" style="display:none"></div>
<div class="field"><label>PIN Code</label><input name="pincode" inputmode="numeric" maxlength="12" value="<?=bk_e($editing['pincode']??$_POST['pincode']??'')?>"></div>
<div class="field"><label>Landmark</label><input name="landmark" maxlength="180" value="<?=bk_e($editing['landmark']??$_POST['landmark']??'')?>"></div>
<div class="field"><label>Country</label><?php $countryOptions=['India','Afghanistan','Albania','Algeria','Argentina','Australia','Austria','Bahrain','Bangladesh','Belgium','Bhutan','Brazil','Canada','China','Denmark','Egypt','Finland','France','Germany','Ghana','Indonesia','Iran','Iraq','Ireland','Israel','Italy','Japan','Kenya','Kuwait','Malaysia','Maldives','Mauritius','Mexico','Nepal','Netherlands','New Zealand','Nigeria','Norway','Oman','Pakistan','Philippines','Poland','Portugal','Qatar','Russia','Saudi Arabia','Singapore','South Africa','South Korea','Spain','Sri Lanka','Sweden','Switzerland','Thailand','Turkey','UAE','United Kingdom','United States','Vietnam']; $selectedCountry=$editing['country']??$_POST['country']??'India'; ?><select name="country"><?php foreach($countryOptions as $countryOption):?><option value="<?=bk_e($countryOption)?>" <?=$selectedCountry===$countryOption?'selected':''?>><?=bk_e($countryOption)?></option><?php endforeach;?></select></div>
<div class="actions"><button class="btn primary" type="submit"><?= $editing?'Update Business':'Save Business'?></button><a class="btn secondary" href="/businesses.php">Cancel</a></div></div></form></section></div><?php endif;?>
<script>
(function(){
 const country=document.querySelector('select[name="country"]');
 const stateSelect=document.getElementById('business-state-select');
 const stateManual=document.getElementById('business-state-manual');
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
 const citySelect=document.getElementById('business-city-select');
 const cityManual=document.getElementById('business-city-manual');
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
 const districtSelect=document.getElementById('business-district-select');
 const districtManual=document.getElementById('business-district-manual');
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
document.querySelectorAll('.business-view-toggle').forEach(function(button){
 button.addEventListener('click',function(){
  const card=this.closest('.business-card');
  const details=card&&card.querySelector('.business-details');
  if(!details)return;
  const opening=details.hidden;
  details.hidden=!opening;
  this.setAttribute('aria-expanded',opening?'true':'false');
  this.innerHTML=opening?'<i class="bi bi-eye-slash"></i><span>Hide</span>':'<i class="bi bi-eye"></i><span>View</span>';
 });
});
</script>
<script>
document.querySelectorAll('.business-status-toggle').forEach(function(toggle){
 toggle.addEventListener('change',async function(){
  const control=this,wrap=control.closest('.status-toggle'),label=wrap.querySelector('.status-label'),previous=!control.checked;
  wrap.classList.add('is-saving');
  const data=new FormData();data.append('csrf_token',<?=json_encode(bk_csrf_token())?>);data.append('action','toggle_status');data.append('id',control.dataset.id);data.append('is_active',control.checked?'1':'0');
  try{
   const response=await fetch('/businesses.php',{method:'POST',body:data,headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'},credentials:'same-origin'});
   const result=await response.json();
   if(!response.ok||!result.success)throw new Error(result.message||'Update failed');
   label.textContent=result.is_active?'Active':'Inactive';
   control.closest('.business-card').classList.toggle('is-inactive',!result.is_active);
   wrap.classList.remove('is-error');
  }catch(error){
   control.checked=previous;label.textContent=previous?'Active':'Inactive';wrap.classList.add('is-error');alert('Status update nahi ho saka. Page refresh karke dobara try karein.');
  }finally{wrap.classList.remove('is-saving');}
 });
});
</script>
<script src="/includes/analytics.js" defer></script><script src="/assets/js/mobile-nav.js?v=1" defer></script><script src="/assets/js/mobile-cards.js?v=1" defer></script>

</body></html>