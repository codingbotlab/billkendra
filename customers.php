<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();
$db->query("CREATE TABLE IF NOT EXISTS bk_customers(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,customer_name VARCHAR(180) NOT NULL,phone VARCHAR(25) DEFAULT NULL,email VARCHAR(190) DEFAULT NULL,gstin VARCHAR(15) DEFAULT NULL,state VARCHAR(100) DEFAULT NULL,address VARCHAR(255) DEFAULT NULL,opening_balance DECIMAL(14,2) NOT NULL DEFAULT 0,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,INDEX idx_customer_scope(user_id,business_id,branch_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');$q->bind_param('i',$uid);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$businesses[]=$x;$q->close();if(!$businesses)bk_redirect('/businesses.php?add=1');
$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);$owned=array_column($businesses,'business_name','id');if(!isset($owned[$businessId]))$businessId=(int)$businesses[0]['id'];
$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name');$q->bind_param('ii',$uid,$businessId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$branches[]=$x;$q->close();$branchId=(int)($_REQUEST['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));$valid=array_column($branches,'branch_name','id');if(!isset($valid[$branchId]))$branchId=(int)($branches[0]['id']??0);
$_SESSION['bk_business_id']=$businessId;$_SESSION['bk_branch_id']=$branchId;$error='';$notice=isset($_GET['saved'])?'Customer saved successfully.':(isset($_GET['deleted'])?'Customer deleted successfully.':'');$editId=(int)($_GET['edit']??0);$editing=null;
if($editId){$q=$db->prepare('SELECT * FROM bk_customers WHERE id=? AND user_id=? AND business_id=? AND branch_id=?');$q->bind_param('iiii',$editId,$uid,$businessId,$branchId);$q->execute();$editing=$q->get_result()->fetch_assoc();$q->close();if(!$editing)$editId=0;}
// Ensure the POS sales table exists before syncing customer details.
$db->query("CREATE TABLE IF NOT EXISTS bk_sales (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 invoice_no VARCHAR(100) NOT NULL,invoice_date DATE NOT NULL,
 customer_name VARCHAR(180) DEFAULT NULL,customer_phone VARCHAR(30) DEFAULT NULL,
 subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,
 discount_total DECIMAL(14,2) NOT NULL DEFAULT 0,grand_total DECIMAL(14,2) NOT NULL DEFAULT 0,
 notes TEXT DEFAULT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_sales_scope(user_id,business_id,branch_id,invoice_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
if(isset($_GET['delete_error'])){$error='Customer delete nahi ho paya. Agar is customer ka bill nahi hai, to database error check karna hoga.';}
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['delete_id'])){if(!bk_verify_csrf()){http_response_code(419);exit('Session expired.');}$id=(int)$_POST['delete_id'];$customer=null;$q=$db->prepare('SELECT customer_name,phone FROM bk_customers WHERE id=? AND user_id=? AND business_id=? AND branch_id=? LIMIT 1');if(!$q){bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&delete_error=1');}$q->bind_param('iiii',$id,$uid,$businessId,$branchId);if(!$q->execute()){$q->close();bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&delete_error=1');}$customer=$q->get_result()->fetch_assoc();$q->close();if(!$customer){bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&delete_error=1');}$customerName=(string)$customer['customer_name'];$customerPhone=(string)($customer['phone']??'');$q=$db->prepare("SELECT COUNT(*) n FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND LOWER(TRIM(customer_name))=LOWER(TRIM(?)) AND COALESCE(TRIM(customer_phone),'')=COALESCE(TRIM(?),'')");if(!$q){bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&delete_error=1');}$q->bind_param('iiiss',$uid,$businessId,$branchId,$customerName,$customerPhone);if(!$q->execute()){$q->close();bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&delete_error=1');}$used=(int)($q->get_result()->fetch_assoc()['n']??0);$q->close();if($used>0){bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&delete_error=1');}$q=$db->prepare('DELETE FROM bk_customers WHERE id=? AND user_id=? AND business_id=? AND branch_id=?');if(!$q){bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&delete_error=1');}$q->bind_param('iiii',$id,$uid,$businessId,$branchId);$ok=$q->execute();$deleted=$q->affected_rows;$q->close();if(!$ok||$deleted!==1){bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&delete_error=1');}bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&deleted=1');}
if($_SERVER['REQUEST_METHOD']==='POST' && !isset($_POST['delete_id'])){if(!bk_verify_csrf()){http_response_code(419);exit('Session expired.');}
$id=(int)($_POST['id']??0);$name=trim((string)($_POST['customer_name']??''));$phone=trim((string)($_POST['phone']??''));
if($name==='')$error='Customer name is required.';
else{if($id){$q=$db->prepare('UPDATE bk_customers SET customer_name=?,phone=? WHERE id=? AND user_id=? AND business_id=? AND branch_id=?');$q->bind_param('ssiiii',$name,$phone,$id,$uid,$businessId,$branchId);$q->execute();$q->close();$notice='Customer updated.';}else{$q=$db->prepare("SELECT id FROM bk_customers WHERE user_id=? AND business_id=? AND branch_id=? AND LOWER(TRIM(customer_name))=LOWER(TRIM(?)) AND COALESCE(phone,'')=COALESCE(?,'') LIMIT 1");$q->bind_param('iiiss',$uid,$businessId,$branchId,$name,$phone);$q->execute();$exists=$q->get_result()->fetch_assoc();$q->close();if(!$exists){$q=$db->prepare('INSERT INTO bk_customers(user_id,business_id,branch_id,customer_name,phone) VALUES(?,?,?,?,?)');$q->bind_param('iiiss',$uid,$businessId,$branchId,$name,$phone);$q->execute();$q->close();}$notice='Customer saved.';}bk_redirect('/customers.php?business_id='.$businessId.'&branch_id='.$branchId.'&saved=1');}}

// Bring customers entered directly while creating POS bills into Customer Master.
$sync=$db->prepare("INSERT INTO bk_customers(user_id,business_id,branch_id,customer_name,phone,email,gstin,state,address,opening_balance)
 SELECT s.user_id,s.business_id,s.branch_id,s.customer_name,s.phone,'','','','',0
 FROM (SELECT DISTINCT user_id,business_id,branch_id,TRIM(customer_name) customer_name,NULLIF(TRIM(customer_phone),'') phone
       FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND TRIM(COALESCE(customer_name,''))<>'') s
 WHERE NOT EXISTS (
   SELECT 1 FROM bk_customers c
   WHERE c.user_id=s.user_id AND c.business_id=s.business_id AND c.branch_id=s.branch_id
     AND LOWER(TRIM(c.customer_name))=LOWER(s.customer_name)
     AND COALESCE(NULLIF(TRIM(c.phone),''),'')=COALESCE(s.phone,'')
 )");
if($sync instanceof mysqli_stmt){$sync->bind_param('iii',$uid,$businessId,$branchId);$sync->execute();$sync->close();}
$rows=[];
$q=$db->prepare('SELECT * FROM bk_customers WHERE user_id=? AND business_id=? AND branch_id=? ORDER BY customer_name');
if(!$q)throw new RuntimeException('Customer query failed: '.$db->error);
$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc()){$x['source']='Master';$rows[]=$x;}$q->close();
$q=$db->prepare("SELECT customer_name,customer_phone FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND TRIM(COALESCE(customer_name,''))<>'' GROUP BY customer_name,customer_phone ORDER BY customer_name");
if(!$q)throw new RuntimeException('POS customer query failed: '.$db->error);
$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$r=$q->get_result();
while($x=$r->fetch_assoc()){
 $found=false;foreach($rows as $existing){if(strcasecmp(trim((string)$existing['customer_name']),trim((string)$x['customer_name']))===0 && preg_replace('/\\D+/','',(string)$existing['phone'])===preg_replace('/\\D+/','',(string)$x['customer_phone'])){$found=true;break;}}
 if(!$found)$rows[]=['id'=>0,'customer_name'=>trim((string)$x['customer_name']),'phone'=>trim((string)$x['customer_phone']),'email'=>'','gstin'=>'','state'=>'','address'=>'','opening_balance'=>0,'source'=>'POS Sale'];
}
$q->close();
usort($rows,static fn($a,$b)=>strcasecmp((string)$a['customer_name'],(string)$b['customer_name']));
$search=trim((string)($_GET['q']??''));$billFilter=(string)($_GET['bill_status']??'all');$dateFrom=trim((string)($_GET['date_from']??''));$dateTo=trim((string)($_GET['date_to']??''));
$filteredRows=array_values(array_filter($rows,static function($x)use($search,$billFilter,$dateFrom,$dateTo,$db,$uid,$businessId,$branchId){
 $match=$search===''||stripos((string)$x['customer_name'],$search)!==false||stripos((string)$x['phone'],$search)!==false;
 if(!$match)return false;
 $hasDateFilter=$dateFrom!==''||$dateTo!=='';
 if($billFilter==='new'&&$hasDateFilter)return false;
 $sql="SELECT COUNT(*) n FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND LOWER(TRIM(customer_name))=LOWER(TRIM(?)) AND COALESCE(customer_phone,'')=COALESCE(?,'')";
 if($billFilter!=='new'&&$dateFrom!=='')$sql.=" AND invoice_date>='".$db->real_escape_string($dateFrom)."'";
 if($billFilter!=='new'&&$dateTo!=='')$sql.=" AND invoice_date<='".$db->real_escape_string($dateTo)."'";
 $st=$db->prepare($sql);if(!$st)return false;
 $st->bind_param('iiiss',$uid,$businessId,$branchId,$x['customer_name'],$x['phone']);$st->execute();$n=(int)($st->get_result()->fetch_assoc()['n']??0);$st->close();
 if($billFilter==='new')return $n===0;
 if($billFilter==='billed')return $n>0;
 return $hasDateFilter?$n>0:true;
}));
// Add each customer's latest invoice date and cumulative bill amount to Customer Master.
$billSummary=[];
$summary=$db->prepare("SELECT customer_name,customer_phone,MAX(invoice_date) last_bill_date,COALESCE(SUM(grand_total),0) total_bill_amount FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND TRIM(COALESCE(customer_name,''))<>'' GROUP BY customer_name,customer_phone");
$summary->bind_param('iii',$uid,$businessId,$branchId);$summary->execute();$sr=$summary->get_result();
while($bill=$sr->fetch_assoc()){
 $key=strtolower(trim((string)$bill['customer_name'])).'|'.preg_replace('/\\D+/','',(string)$bill['customer_phone']);
 $billSummary[$key]=['last_bill_date'=>$bill['last_bill_date'],'total_bill_amount'=>(float)$bill['total_bill_amount']];
}
$summary->close();
foreach($rows as &$customer){
 $key=strtolower(trim((string)$customer['customer_name'])).'|'.preg_replace('/\\D+/','',(string)($customer['phone']??''));
 $customer['last_bill_date']=$billSummary[$key]['last_bill_date']??null;
 $customer['total_bill_amount']=$billSummary[$key]['total_bill_amount']??0;
}
unset($customer);
foreach($filteredRows as &$customer){
 $key=strtolower(trim((string)$customer['customer_name'])).'|'.preg_replace('/\\D+/','',(string)($customer['phone']??''));
 $customer['last_bill_date']=$billSummary[$key]['last_bill_date']??null;
 $customer['total_bill_amount']=$billSummary[$key]['total_bill_amount']??0;
}
unset($customer);
$totalCustomers=count($rows);$shownCustomers=count($filteredRows);
$stats=['bills'=>0,'sales'=>0,'billed_customers'=>0];
$st=$db->prepare("SELECT COUNT(*) bills,COALESCE(SUM(grand_total),0) sales,COUNT(DISTINCT CONCAT(LOWER(TRIM(customer_name)),'|',COALESCE(customer_phone,''))) billed_customers FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND TRIM(COALESCE(customer_name,''))<>''");
$st->bind_param('iii',$uid,$businessId,$branchId);$st->execute();$statsRow=$st->get_result()->fetch_assoc();$st->close();if($statsRow)$stats=$statsRow;
if(isset($_GET['export'])&&$_GET['export']==='csv'){
 header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="billkendra-customers.csv"');$fp=fopen('php://output','w');fwrite($fp,"\\xEF\\xBB\\xBF");fputcsv($fp,['Customer Name','Mobile Number','Last Bill Date','Total Bill Amount']);
 foreach($filteredRows as $x)fputcsv($fp,[$x['customer_name'],$x['phone']??'',$x['last_bill_date']??'',$x['total_bill_amount']??0]);fclose($fp);exit;
}
$viewName=trim((string)($_GET['view_name']??''));$viewPhone=trim((string)($_GET['view_phone']??''));$viewCustomer=null;$customerBills=[];
if($viewName!==''){foreach($rows as $item){if(strcasecmp(trim((string)$item['customer_name']),$viewName)===0&&preg_replace('/\\D+/','',(string)$item['phone'])===preg_replace('/\\D+/','',$viewPhone)){$viewCustomer=$item;break;}}
 if($viewCustomer){$q=$db->prepare("SELECT invoice_no,invoice_date,grand_total,customer_phone FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND LOWER(TRIM(customer_name))=LOWER(TRIM(?)) ORDER BY invoice_date DESC,id DESC");$q->bind_param('iiis',$uid,$businessId,$branchId,$viewCustomer['customer_name']);$q->execute();$r=$q->get_result();while($bill=$r->fetch_assoc()){if(preg_replace('/\\D+/','',(string)$viewCustomer['phone'])===preg_replace('/\\D+/','',(string)$bill['customer_phone']))$customerBills[]=$bill;}$q->close();}
}
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Customers | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Arial}.top{height:54px;background:#172b25;color:#fff;padding:0 20px;display:flex;align-items:center}.logo{font-size:19px;font-weight:bold;color:#fff;text-decoration:none}.logo b{color:#b7e47d}.nav{display:flex;flex-wrap:wrap;gap:3px;background:#fff;border-bottom:1px solid #e3e9e4;padding:0 16px;min-height:43px}.nav a{padding:14px 12px;color:#536158;text-decoration:none;font-weight:bold}.nav .group{position:relative}.nav .sub{display:none;position:absolute;top:100%;left:0;z-index:5;background:white;min-width:190px;box-shadow:0 5px 15px #0002}.nav .group:hover .sub,.nav .group:focus-within .sub{display:block}.nav .sub a{display:block;padding:10px}.nav .active{color:#176b4b}.wrap{padding:20px;width:100%}.head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:15px}.head h1{margin:0;font-size:21px}.muted{color:#7a877e;font-size:11px}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:7px;padding:15px;margin-bottom:14px}.btn{display:inline-block;padding:9px 13px;border:0;border-radius:4px;background:#176b4b;color:#fff;text-decoration:none;font-weight:bold;cursor:pointer}.btn.alt{background:#edf2ed!important;color:#33483a!important;border:1px solid #cbd8cd!important;opacity:1!important}.customer-tools a.btn.alt,.customer-tools button.btn.alt{color:#33483a!important;background:#edf2ed!important;-webkit-text-fill-color:#33483a!important;visibility:visible!important}.customer-tools a.btn.alt i,.customer-tools a.btn.alt{color:#33483a!important;-webkit-text-fill-color:#33483a!important}.btn.danger{background:#b93838;color:#fff}.btn.danger:hover{background:#982b2b}.btn:hover{filter:brightness(.94)}.btn i{margin-right:4px}.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.field label{display:block;font-size:11px;font-weight:bold;margin-bottom:5px}.field input,.field textarea{width:100%;padding:9px;border:1px solid #d6dfd7;border-radius:4px}.tablewrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:850px}th,td{text-align:left;padding:9px;border-bottom:1px solid #e8eee9;font-size:11px}th{background:#f4f8f4;color:#59675e}td a{color:#176b4b;text-decoration:none;font-weight:bold}.msg{padding:9px;background:#edf7ed;margin-bottom:10px}.err{background:#fff0ee;color:#a33}.stats-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-bottom:14px}.stat-card{background:#fff;border:1px solid #e1e8e2;border-radius:7px;padding:13px}.stat-card small{display:block;color:#77847b;margin-bottom:7px}.stat-card strong{font-size:20px;color:#176b4b}.customer-tools{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.customer-tools input{flex:1;min-width:190px;padding:9px;border:1px solid #d6dfd7;border-radius:4px}.customer-tools select{padding:9px;border:1px solid #d6dfd7;border-radius:4px;background:#fff}.customer-tools .btn{white-space:nowrap}@media(max-width:750px){.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.wrap{padding:12px}.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.customer-tools{display:grid;grid-template-columns:1fr 1fr}.customer-tools input{grid-column:1/-1;min-width:0}.customer-tools .btn{width:100%;text-align:center}.head{align-items:flex-start;flex-wrap:wrap}}

/* Customer Master — classic C# desktop styling with full dark-green page canvas */
html{min-height:100%!important;background:#173d2d!important}
html body{min-height:100vh!important;display:flex!important;flex-direction:column!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important;color:#f3faf5!important;background:#173d2d!important;background-image:linear-gradient(135deg,#315b49 0%,#244a3a 48%,#173d2d 100%)!important;background-repeat:no-repeat!important;background-attachment:fixed!important}
body>.top{flex:0 0 58px!important;min-height:58px!important;background:linear-gradient(#34785e,#245d49)!important}
body>main.wrap{flex:1 0 auto!important;width:100%!important;max-width:none!important;min-height:calc(100vh - 101px)!important;margin:0!important;padding:20px 24px!important;background-color:#244a3a!important;background-image:linear-gradient(135deg,#315b49 0%,#244a3a 48%,#173d2d 100%)!important;background-repeat:repeat-y!important}
body>main.wrap>.head{background:linear-gradient(#34785e,#245d49)!important;border:1px solid #638b73!important;border-radius:3px!important;padding:13px 15px!important;margin-bottom:14px!important;box-shadow:inset 0 1px rgba(255,255,255,.18),0 1px 3px rgba(0,0,0,.2)!important}
body>main.wrap>.head h1,body>main.wrap>.head .muted{color:#fff!important;font-family:"Segoe UI",Tahoma,Arial,sans-serif!important}
body>main.wrap>.panel{background:#f5faf7!important;color:#263c35!important;border:1px solid #8ca99a!important;border-radius:3px!important;padding:13px!important;box-shadow:inset 0 1px #fff,0 1px 3px rgba(0,0,0,.18)!important}
body .customer-tools input,body .customer-tools select,body .field input,body .field textarea{font:14px "Segoe UI",Tahoma,Arial,sans-serif!important;min-height:36px!important;border:1px solid #9eafa8!important;border-radius:2px!important;background:#fff!important;color:#263c35!important;padding:7px 9px!important}
body .customer-tools input:focus,body .customer-tools select:focus,body .field input:focus{outline:2px solid rgba(36,130,82,.25)!important;border-color:#247f50!important}
body .btn{font:600 13px "Segoe UI",Tahoma,Arial,sans-serif!important;border-radius:3px!important;min-height:34px!important;padding:7px 13px!important;box-shadow:inset 0 1px rgba(255,255,255,.6),0 1px 1px rgba(0,0,0,.12)!important}
body .btn:not(.alt):not(.danger){background:linear-gradient(#268b76,#176b59)!important;border:1px solid #145847!important;color:#fff!important}
body .btn.alt{background:linear-gradient(#fff,#e7efeb)!important;border:1px solid #aabdb4!important;color:#294b40!important;-webkit-text-fill-color:#294b40!important}
body .btn.danger{background:linear-gradient(#c94b43,#a8322b)!important;border:1px solid #862c27!important;color:#fff!important}
body .stats-grid .stat-card{background:#fff!important;border:1px solid #aabdb4!important;border-radius:3px!important;box-shadow:inset 0 1px #fff!important}
body .stat-card small{color:#526157!important}
body .stat-card strong{color:#176b59!important}
body .customer-row{background:#fff!important;border:1px solid #c4d2cc!important;border-radius:3px!important;color:#263c35!important}
body .customer-row[style]{background:linear-gradient(#f4f8f6,#dce9e4)!important;color:#294d43!important}
body .customer-row .customer-name{color:#263c35!important}
body .customer-row .customer-phone,body .customer-row .customer-total{color:#176b59!important}
body .customer-row .customer-date{color:#526157!important}
body .customer-empty{background:#fff!important;color:#526157!important}
body .msg{border:1px solid #b9d3c1!important;border-radius:3px!important}
@media(max-width:750px){
 body{display:block!important}
 body>main.wrap{min-height:calc(100vh - 58px)!important;padding:15px 12px!important}
 body>main.wrap>.panel{padding:11px!important}
 body .customer-tools{gap:7px!important}
 body .customer-row{border-radius:4px!important}
}

</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=3">
</head><body><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a></header><?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap"><div class="head"><div><h1>Customer Master</h1></div><a class="btn primary" href="/customers.php?add=1&amp;business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><i class="bi bi-plus-lg"></i> Add Customer</a></div><?php if($notice):?><div class="msg"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="msg err"><?=bk_e($error)?></div><?php endif;?>

<section class="panel"><form method="get" class="customer-tools"><select name="business_id" id="customerBusiness" aria-label="Business"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select><select name="branch_id" id="customerBranch" aria-label="Branch"><?php foreach($branches as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$branchId?'selected':'')?>><?=bk_e($b['branch_name'])?></option><?php endforeach;?></select><input name="q" value="<?=bk_e($search)?>" placeholder="Search customer name or mobile number"><input type="date" name="date_from" value="<?=bk_e($dateFrom)?>" aria-label="From date" title="From date"><input type="date" name="date_to" value="<?=bk_e($dateTo)?>" aria-label="To date" title="To date"><select name="bill_status"><option value="all" <?=$billFilter==='all'?'selected':''?>>All Customers</option><option value="billed" <?=$billFilter==='billed'?'selected':''?>>With Bills</option><option value="new" <?=$billFilter==='new'?'selected':''?>>Without Bills</option></select><button type="submit" class="btn"><i class="bi bi-search"></i> Search</button><a class="btn alt" href="/customers.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>"><i class="bi bi-arrow-counterclockwise"></i> Reset</a><a class="btn alt" href="/customers.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>&q=<?=urlencode($search)?>&bill_status=<?=urlencode($billFilter)?>&export=csv"><i class="bi bi-file-earmark-spreadsheet"></i> Export CSV</a></form></section>
<?php if(isset($_GET['add'])||$editing||($error!==''&&!isset($_POST['delete_id'])&&!isset($_GET['delete_error']))):?><section class="panel customer-edit-panel"><div class="customer-edit-heading"><h2><?=!empty($editing['id'])?'Edit Customer':'Add Customer'?></h2><a class="btn alt" href="/customers.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>">Close</a></div><form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="branch_id" value="<?=$branchId?>"><input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>"><div class="grid" style="grid-template-columns:repeat(3,minmax(0,1fr))"><div class="field"><label>Customer Name *</label><input name="customer_name" required value="<?=bk_e($editing['customer_name']??$_POST['customer_name']??'')?>"></div><div class="field"><label>Mobile Number</label><input name="phone" inputmode="numeric" value="<?=bk_e($editing['phone']??$_POST['phone']??'')?>"></div><div style="align-self:end"><button type="submit" class="btn"><i class="bi bi-check-circle"></i> <?=!empty($editing['id'])?'Update Customer':'Save Customer'?></button> <a class="btn alt" href="/customers.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>"><i class="bi bi-x-circle"></i> Cancel</a></div></div></form></section><?php endif;?>
<style>
.customer-list{display:grid;gap:7px}.customer-row{display:grid;grid-template-columns:minmax(150px,1.2fr) minmax(120px,1fr) minmax(115px,.8fr) minmax(135px,1fr) auto;gap:12px;align-items:center;padding:12px 14px;border:1px solid #e1e9e2;border-radius:6px;background:#fff}.customer-row .customer-name{font-weight:700;color:#26372c}.customer-row .customer-phone{color:#176b4b;font-weight:600}.customer-row .customer-date,.customer-row .customer-total{color:#526157;font-size:12px}.customer-row .customer-total{font-weight:700;color:#176b4b}.customer-row .customer-actions{display:flex;gap:7px;align-items:center}.customer-row .customer-actions .btn{font-size:11px;padding:7px 10px}.customer-empty{padding:18px;text-align:center;color:#77847b}
@media(max-width:750px){.customer-row{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:7px;padding:10px}.customer-row .customer-name{grid-column:1}.customer-row .customer-phone{grid-column:2}.customer-row .customer-date{grid-column:1}.customer-row .customer-total{grid-column:2}.customer-row .customer-actions{grid-column:1/-1;grid-row:auto;flex-direction:row;align-items:center}}

/* Customer Master — same accessible full-width Sky Blue design */
html,body{min-height:100%!important;background:#dceef7!important;color:#000!important}
body{min-height:100vh!important;display:flex!important;flex-direction:column!important;background:#dceef7!important;background-image:none!important;color:#000!important;font:16px/1.5 "Segoe UI",Tahoma,Arial,sans-serif!important}
body>.top{flex:0 0 auto!important;background:#cfe7f4!important;color:#000!important}
body>.top .logo{color:#000!important}
body>main.wrap{flex:1 0 auto!important;width:100%!important;max-width:none!important;min-height:calc(100vh - 101px)!important;margin:0!important;padding:22px 24px!important;background:#dceef7!important;background-image:none!important;color:#000!important}
body>main.wrap>.head{background:#eaf5fb!important;border:1px solid #9fc5da!important;border-radius:5px!important;padding:15px 17px!important;box-shadow:none!important}
body>main.wrap>.head h1{font-size:27px!important;color:#000!important}
body>main.wrap>.head .muted{font-size:16px!important;color:#000!important}
body>main.wrap>.panel{background:#eaf5fb!important;color:#000!important;border:1px solid #9fc5da!important;border-radius:6px!important;padding:18px!important;box-shadow:none!important}
body .muted{font-size:15px!important;color:#000!important}
body .stats-grid .stat-card{background:#f5fbff!important;border:1px solid #9fc5da!important;border-radius:5px!important}
body .stat-card small{font-size:15px!important;color:#000!important}
body .stat-card strong{font-size:22px!important;color:#000!important}
body .customer-tools{gap:10px!important}
body .customer-tools input,body .customer-tools select,body .field input,body .field textarea{min-height:50px!important;padding:11px 13px!important;background:#f5fbff!important;border:1px solid #8fb8ce!important;border-radius:5px!important;color:#000!important;font:16px "Segoe UI",Tahoma,Arial,sans-serif!important}
body .customer-tools input::placeholder{color:#4c5960!important;opacity:1!important}
body .customer-tools .btn,body .btn{font:700 16px "Segoe UI",Tahoma,Arial,sans-serif!important;min-height:46px!important;padding:10px 16px!important;border-radius:5px!important;box-shadow:none!important}
body .btn:not(.alt):not(.danger){background:#287da8!important;border:1px solid #1e668d!important;color:#fff!important}
body .btn.alt{background:#e1eff7!important;border:1px solid #9fc5da!important;color:#000!important;-webkit-text-fill-color:#000!important}
body .btn.danger{background:#a8322b!important;border:1px solid #862c27!important;color:#fff!important}
body .customer-row{background:#f5fbff!important;border:1px solid #c8dfea!important;border-radius:5px!important;color:#000!important;padding:14px!important}
body .customer-row[style]{background:#c5e2f1!important;color:#000!important}
body .customer-row .customer-name,body .customer-row .customer-phone,body .customer-row .customer-total,body .customer-row .customer-date{color:#000!important;font-size:16px!important}
body .customer-row .customer-name{font-size:18px!important}
body .customer-row .customer-actions .btn{font-size:15px!important}
body .customer-empty{background:#f5fbff!important;color:#000!important;font-size:17px!important;padding:25px!important}
body .msg{background:#e1f2e8!important;color:#000!important;border:1px solid #9fc5da!important;font-size:16px!important;padding:13px!important}
body .msg.err{background:#fff0ee!important;color:#7d211b!important}
body .field label{font-size:17px!important;color:#000!important}
body .customer-edit-panel{position:fixed!important;inset:0!important;z-index:99999!important;width:100vw!important;height:100vh!important;height:100dvh!important;min-height:100vh!important;margin:0!important;padding:28px!important;overflow:auto!important;background:#eaf5fb!important;border:0!important;border-radius:0!important;box-shadow:none!important}
body .customer-edit-panel form{max-width:1500px!important;margin:20px auto!important}
body .customer-edit-panel .grid{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:18px!important}
body .customer-edit-panel .field label{font-size:18px!important}
body .customer-edit-panel .field input{min-height:54px!important;font-size:18px!important}
body .customer-edit-panel .btn{min-height:50px!important;font-size:18px!important}
@media(max-width:750px){
 body{display:block!important}
 body>main.wrap{min-height:calc(100vh - 58px)!important;padding:14px 10px!important}
 body>main.wrap>.head h1{font-size:23px!important}
 body>main.wrap>.panel{padding:13px!important}
 body .stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 body .customer-tools{display:grid!important;grid-template-columns:1fr 1fr!important}
 body .customer-tools input{grid-column:1/-1!important;min-width:0!important}
 body .customer-tools .btn{width:100%!important;text-align:center!important}
 body .customer-row{background:#f5fbff!important;padding:11px!important}
 body .customer-row .customer-name{font-size:16px!important}
 body .customer-row .customer-phone,body .customer-row .customer-date,body .customer-row .customer-total{font-size:14px!important}
 body .customer-edit-panel{padding:14px!important}
 body .customer-edit-panel form{margin:8px auto!important}
 body .customer-edit-panel .grid{grid-template-columns:1fr!important}
}


/* Customer Master — consistent full-width Sky Blue billing layout */
body{background:#dceef7!important;color:#000!important;font:16px/1.5 "Segoe UI",Tahoma,Arial,sans-serif!important}
body>.top{background:#cfe7f4!important;border-bottom:1px solid #9fc5da!important}
body>.top .logo{color:#000!important}
body>main.wrap{width:100%!important;max-width:none!important;min-height:calc(100vh - 100px)!important;padding:20px 24px!important;background:#dceef7!important}
body>main.wrap>.head{display:flex!important;align-items:center!important;justify-content:space-between!important;background:#eaf5fb!important;border:1px solid #9fc5da!important;border-radius:5px!important;padding:14px 18px!important}
body>main.wrap>.head h1{font-size:26px!important;color:#000!important}
body>main.wrap>.panel{background:#eaf5fb!important;border:1px solid #9fc5da!important;border-radius:5px!important;padding:17px!important;box-shadow:none!important}
body .customer-tools{display:grid!important;grid-template-columns:minmax(170px,220px) minmax(170px,220px) minmax(190px,1fr) minmax(145px,170px) auto auto auto!important;gap:10px!important;align-items:center!important}
body .customer-tools input,body .customer-tools select{width:100%!important;min-width:0!important;min-height:46px!important;padding:9px 12px!important;background:#f5fbff!important;border:1px solid #8fb8ce!important;border-radius:5px!important;color:#000!important;font:16px "Segoe UI",Tahoma,Arial,sans-serif!important}
body .btn{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:6px!important;min-height:44px!important;padding:9px 15px!important;border-radius:5px!important;font:700 16px "Segoe UI",Tahoma,Arial,sans-serif!important;text-decoration:none!important;white-space:nowrap!important;box-shadow:none!important}
body .btn.primary{background:#cfe7f4!important;border:1px solid #8fb9d1!important;color:#000!important}
body .btn.primary:hover{background:#b9dced!important}
body .btn.alt{background:#e1eff7!important;border:1px solid #9fc5da!important;color:#000!important;-webkit-text-fill-color:#000!important}
body .btn.danger{background:#fde2e0!important;border:1px solid #e4a09a!important;color:#a32620!important}
body .customer-list{display:grid!important;gap:0!important}
body .customer-row{display:grid!important;grid-template-columns:minmax(180px,1.2fr) minmax(150px,1fr) minmax(140px,.8fr) minmax(170px,1fr) minmax(100px,auto)!important;gap:12px!important;align-items:center!important;padding:12px 14px!important;border:0!important;border-bottom:1px solid #c7dce8!important;border-radius:0!important;background:#f5fbff!important;color:#000!important}
body .customer-row[style]{background:#c5e2f1!important;border:1px solid #9fc5da!important}
body .customer-row .customer-name,body .customer-row .customer-phone,body .customer-row .customer-date,body .customer-row .customer-total{color:#000!important;font-size:16px!important}
body .customer-row .customer-name{font-weight:700!important}
body .customer-row .customer-actions{display:flex!important;gap:8px!important}
body .customer-empty{padding:28px!important;background:#f5fbff!important;color:#000!important;text-align:center!important}
body .customer-edit-panel{position:fixed!important;inset:0!important;z-index:99999!important;width:100vw!important;height:100vh!important;height:100dvh!important;overflow:auto!important;margin:0!important;padding:0!important;background:#dceef7!important;border:0!important;border-radius:0!important}
body .customer-edit-heading{display:flex!important;align-items:center!important;justify-content:space-between!important;min-height:76px!important;padding:12px 24px!important;background:#cfe7f4!important;border-bottom:1px solid #9fc5da!important}
body .customer-edit-heading h2{margin:0!important;font-size:25px!important;color:#000!important}
body .customer-edit-panel form{max-width:none!important;margin:0!important;padding:28px!important;background:#eaf5fb!important;min-height:calc(100dvh - 76px)!important}
body .customer-edit-panel .grid{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:20px!important;max-width:1500px!important;margin:0 auto!important}
body .customer-edit-panel .field label{display:block!important;margin:0 0 8px!important;font-size:18px!important;font-weight:700!important;color:#000!important}
body .customer-edit-panel .field input{width:100%!important;min-height:54px!important;padding:12px 14px!important;background:#f5fbff!important;border:1px solid #8fb8ce!important;border-radius:5px!important;color:#000!important;font:18px "Segoe UI",Tahoma,Arial,sans-serif!important}
body .customer-edit-panel .btn{min-height:50px!important;font-size:17px!important}
@media(max-width:900px){body .customer-tools{grid-template-columns:1fr 1fr!important}body .customer-tools input{grid-column:1/-1!important}}
@media(max-width:750px){
 body{display:block!important}
 body>main.wrap{padding:13px 10px!important}
 body>main.wrap>.head{padding:12px!important}
 body>main.wrap>.head h1{font-size:23px!important}
 body>main.wrap>.panel{padding:12px!important}
 body .customer-tools{display:grid!important;grid-template-columns:1fr 1fr!important}
 body .customer-tools input{grid-column:1/-1!important}
 body .customer-tools .btn{width:100%!important;padding:8px 6px!important;font-size:14px!important}
 body .customer-row{grid-template-columns:1fr 1fr!important;gap:7px 10px!important;padding:12px!important;border:1px solid #c8dfea!important;margin-bottom:9px!important;border-radius:5px!important}
 body .customer-row>div:nth-child(1){grid-column:1/-1!important}
 body .customer-row>div:nth-child(2){grid-column:1!important}
 body .customer-row>div:nth-child(3){grid-column:2!important}
 body .customer-row>div:nth-child(4){grid-column:1!important}
 body .customer-row>div:nth-child(5){grid-column:2!important}
 body .customer-row[style]{display:none!important}
 body .customer-row .customer-name{font-size:17px!important}
 body .customer-row .customer-phone,body .customer-row .customer-date,body .customer-row .customer-total{font-size:14px!important}
 body .customer-edit-heading{min-height:66px!important;padding:10px 13px!important}
 body .customer-edit-heading h2{font-size:21px!important}
 body .customer-edit-panel form{padding:16px 13px!important}
 body .customer-edit-panel .grid{grid-template-columns:1fr!important;gap:13px!important}
}


/* Final button consistency: Sky Blue primary, soft-blue secondary, green Edit */
body .btn:not(.alt):not(.danger){
  background:#cfe7f4!important;
  border:1px solid #8fb9d1!important;
  color:#000!important;
  -webkit-text-fill-color:#000!important;
  font-weight:700!important;
}
body .btn:not(.alt):not(.danger):hover{background:#b9dced!important}
body .btn.alt{
  background:#e1eff7!important;
  border:1px solid #9fc5da!important;
  color:#000!important;
  -webkit-text-fill-color:#000!important;
}
body .btn.alt:hover{background:#cfe7f4!important}
body .customer-actions .btn{
  background:#dff1e5!important;
  border:1px solid #8db99a!important;
  color:#155b32!important;
  -webkit-text-fill-color:#155b32!important;
}
body .customer-actions .btn:hover{background:#c8e8d2!important}
body .btn.danger{
  background:#fde2e0!important;
  border:1px solid #e4a09a!important;
  color:#a32620!important;
  -webkit-text-fill-color:#a32620!important;
}
body .btn:focus-visible{outline:3px solid #397fa5!important;outline-offset:2px!important}

</style>
<section class="panel"><div class="customer-list"><div class="customer-row" style="background:#f4f8f4;font-weight:700;color:#536158"><div>Customer Name</div><div>Mobile Number</div><div>Last Bill Date</div><div>Total Bill Amount</div><div>Action</div></div><?php foreach($filteredRows as $x):?><div class="customer-row"><div class="customer-name"><?=bk_e($x['customer_name'])?></div><div class="customer-phone"><i class="bi bi-telephone"></i> <?=bk_e($x['phone']?:'—')?></div><div class="customer-date"><?=!empty($x['last_bill_date'])?bk_e(date('d-m-Y',strtotime((string)$x['last_bill_date']))):'—'?></div><div class="customer-total">₹<?=number_format((float)($x['total_bill_amount']??0),2)?></div><div class="customer-actions"><?php if((int)$x['id']>0):?><a class="btn alt" href="/customers.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>&edit=<?=(int)$x['id']?>"><i class="bi bi-pencil-square"></i> Edit</a><?php endif;?></div></div><?php endforeach;?><?php if(!$filteredRows):?><div class="customer-empty">No customers match this search. Clear filters or add a customer.</div><?php endif;?></div></section></main>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
  <script src="/assets/js/mobile-cards.js?v=1" defer></script>
<script>(function(){const b=document.getElementById("customerBusiness"),br=document.getElementById("customerBranch");if(b)b.addEventListener("change",function(){const u=new URL(window.location.href);u.searchParams.set("business_id",this.value);u.searchParams.delete("branch_id");u.searchParams.delete("add");u.searchParams.delete("edit");window.location.href=u.toString();});if(br)br.addEventListener("change",function(){const u=new URL(window.location.href);u.searchParams.set("branch_id",this.value);u.searchParams.delete("add");u.searchParams.delete("edit");window.location.href=u.toString();});})();</script>
</body></html>