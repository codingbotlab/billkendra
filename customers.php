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
*{box-sizing:border-box}
html,body{min-height:100%;margin:0;background:#dceef7;color:#000;font:14px/1.45 Tahoma,"Segoe UI",Arial,sans-serif}
body{min-height:100vh;display:flex;flex-direction:column}
.top{height:58px;flex:0 0 58px;display:flex;align-items:center;padding:0 22px;background:#cfe7f4;border-bottom:1px solid #9fc5da}
.logo{font-size:19px;font-weight:800;color:#111;text-decoration:none}.logo b{color:#176b4b}
.nav{min-height:43px;background:#cfe7f4;border-bottom:1px solid #9fc5da;display:flex;align-items:stretch;flex-wrap:wrap;padding:0 20px;gap:3px;overflow:visible}
.nav>a,.nav>.menu-group>.menu-parent,.nav a{display:flex;align-items:center;gap:8px;min-height:43px;padding:0 13px;color:#111;text-decoration:none;font-weight:600;white-space:nowrap}
.nav a:hover{background:#b9dced;color:#111}.nav .menu-group,.nav .group{position:relative;display:flex;align-items:stretch}
.nav .menu-parent{cursor:pointer}.nav .submenu,.nav .sub{display:none;position:absolute;z-index:100;top:100%;left:0;min-width:190px;padding:5px;background:#f7fbfe;border:1px solid #9fc5da;box-shadow:0 8px 20px #14251b20}
.nav .menu-group:hover .submenu,.nav .menu-group:focus-within .submenu,.nav .group:hover .sub,.nav .group:focus-within .sub{display:block}
.nav .submenu a,.nav .sub a{display:flex;align-items:center;gap:9px;padding:10px 12px;color:#111;font-size:12px;font-weight:600;text-decoration:none;white-space:nowrap}
.nav .submenu a:hover,.nav .sub a:hover{background:#dceef7;color:#111}
.wrap{flex:1 0 auto;width:100%;max-width:none;min-height:calc(100vh - 101px);margin:0;padding:18px 20px;background:#dceef7}
.head{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:12px 15px;margin:0 0 14px;background:linear-gradient(#fafdff,#d8ebf6);border:1px solid #9fc5da;border-radius:4px}
.head h1{margin:0;color:#102b3b;font:700 23px Tahoma,"Segoe UI",Arial,sans-serif}.muted{color:#405968;font-size:13px}
.panel{width:100%;height:auto;min-height:0;margin-bottom:14px;padding:13px;background:#f7fbfe;color:#111;border:1px solid #9fc5da;border-radius:4px}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:38px;padding:8px 13px;border:1px solid #8fb9d1;border-radius:4px;background:#cfe7f4;color:#000;text-decoration:none;font:700 13px Tahoma,"Segoe UI",Arial,sans-serif;cursor:pointer;white-space:nowrap}
.btn:hover{background:#b9dced;border-color:#5796b8}.btn.alt{background:#e1eff7;border-color:#9fc5da;color:#000}.btn.danger{background:#fde2e0;border-color:#e4a09a;color:#a32620}
.btn i,body .bi{color:#111!important}
.customer-tools{display:flex;gap:9px;align-items:center;flex-wrap:wrap}
.customer-tools input{flex:1;min-width:190px}.customer-tools input,.customer-tools select,.field input,.field textarea,.field select{min-height:40px;padding:9px 11px;background:#fff;border:1px solid #8fb6ca;border-radius:4px;color:#111;font:14px Tahoma,"Segoe UI",Arial,sans-serif}
.customer-tools select{min-width:145px}.customer-tools .btn{flex:0 0 auto}
.stats-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-bottom:14px}
.stat-card{padding:13px;background:#f5fbff;border:1px solid #b9d5e4;border-radius:4px}.stat-card small{display:block;margin-bottom:7px;color:#405968;font-size:12px}.stat-card strong{font-size:20px;color:#174b68}
.customer-list{display:grid;gap:7px}
.customer-row{display:grid;grid-template-columns:minmax(150px,1.2fr) minmax(120px,1fr) minmax(115px,.8fr) minmax(135px,1fr) auto;gap:12px;align-items:center;padding:12px 14px;border:1px solid #c8dfea;border-radius:4px;background:#f5fbff;color:#111}
.customer-row .customer-name{font-weight:700;color:#111}.customer-row .customer-phone{color:#174b68;font-weight:600}
.customer-row .customer-date,.customer-row .customer-total{color:#405968;font-size:12px}.customer-row .customer-total{font-weight:700}
.customer-row .customer-actions{display:flex;gap:7px;align-items:center;flex-wrap:wrap}.customer-row .customer-actions .btn{min-height:34px;padding:6px 9px;font-size:12px}
.customer-empty{padding:22px;text-align:center;background:#f5fbff;color:#405968}
.msg{padding:11px 13px;margin-bottom:10px;background:#eaf5fb;color:#111;border:1px solid #9fc5da;border-radius:4px}.msg.err{background:#fff1ef;border-color:#e6b8b2;color:#8a2d25}
.field label{display:block;margin:0 0 7px;color:#17384a;font:700 14px Tahoma,"Segoe UI",Arial,sans-serif}
.customer-edit-panel{position:fixed!important;inset:0!important;z-index:99999!important;width:100vw!important;height:100vh!important;height:100dvh!important;min-height:100vh!important;margin:0!important;padding:0!important;overflow:auto!important;background:#dceef7!important;border:0!important;border-radius:0!important}
.customer-edit-heading{display:flex;align-items:center;justify-content:space-between;min-height:70px;padding:12px 22px;background:#cfe7f4;border-bottom:1px solid #9fc5da}
.customer-edit-heading h2{margin:0;color:#102b3b;font:700 22px Tahoma,"Segoe UI",Arial,sans-serif}
.customer-edit-panel form{max-width:none;margin:0;padding:24px;background:#eaf5fb;min-height:calc(100dvh - 70px)}
.customer-edit-panel .grid{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:16px!important;max-width:1500px;margin:0 auto}
.customer-edit-panel .field{min-width:0}.customer-edit-panel .field label{font-size:15px}
.customer-edit-panel .field input{width:100%;min-height:46px;padding:10px 12px;background:#f5fbff;border:1px solid #8fb8ce;border-radius:4px;color:#000;font:15px Tahoma,"Segoe UI",Arial,sans-serif}
.customer-edit-panel .btn{min-height:42px}
a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible{outline:2px solid #438eb8;outline-offset:2px}
@media(max-width:900px){.customer-tools{display:grid;grid-template-columns:1fr 1fr}.customer-tools input{grid-column:1/-1;min-width:0}.customer-tools .btn{width:100%}}
@media(max-width:750px){
 body{display:block}.top{padding:0 13px}.nav{padding:0 7px}.nav>a,.nav>.menu-group>.menu-parent,.nav a{min-height:40px;padding:0 10px}
 .wrap{min-height:calc(100vh - 58px);padding:10px}.head{align-items:flex-start;padding:10px}.head h1{font-size:21px}.head>.btn{width:100%}
 .panel{padding:10px}.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
 .customer-tools{display:grid;grid-template-columns:1fr 1fr;gap:7px}.customer-tools input{grid-column:1/-1}.customer-tools .btn{width:100%;padding:8px 5px;font-size:12px}
 .customer-row{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:7px 10px;padding:10px;margin-bottom:8px}
 .customer-row>div:nth-child(1){grid-column:1/-1}.customer-row>div:nth-child(2){grid-column:1}.customer-row>div:nth-child(3){grid-column:2}.customer-row>div:nth-child(4){grid-column:1}.customer-row>div:nth-child(5){grid-column:2}
 .customer-row[style]{display:none!important}.customer-row .customer-name{font-size:15px}.customer-row .customer-phone,.customer-row .customer-date,.customer-row .customer-total{font-size:13px}
 .customer-row .customer-actions{grid-column:1/-1;flex-direction:row}.customer-edit-heading{min-height:62px;padding:10px 12px}.customer-edit-heading h2{font-size:19px}
 .customer-edit-panel form{padding:14px 12px}.customer-edit-panel .grid{grid-template-columns:1fr!important;gap:10px!important}
 .customer-edit-panel .field input{min-height:43px;font-size:14px}
}
@media print{html,body{background:#fff!important}.top,.nav,.btn,.customer-edit-panel{display:none!important}.wrap{padding:0}.panel{box-shadow:none;border:0}}
</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=3">
</head><body><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a></header><?php require __DIR__.'/includes/main-nav.php'; ?>
<main class="wrap"><div class="head"><div><h1>Customer Master</h1></div><a class="btn primary" href="/customers.php?add=1&amp;business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>"><i class="bi bi-plus-lg"></i> Add Customer</a></div><?php if($notice):?><div class="msg"><?=bk_e($notice)?></div><?php endif;?><?php if($error):?><div class="msg err"><?=bk_e($error)?></div><?php endif;?>

<section class="panel"><form method="get" class="customer-tools"><select name="business_id" id="customerBusiness" aria-label="Business"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select><select name="branch_id" id="customerBranch" aria-label="Branch"><?php foreach($branches as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$branchId?'selected':'')?>><?=bk_e($b['branch_name'])?></option><?php endforeach;?></select><input name="q" value="<?=bk_e($search)?>" placeholder="Search customer name or mobile number"><input type="date" name="date_from" value="<?=bk_e($dateFrom)?>" aria-label="From date" title="From date"><input type="date" name="date_to" value="<?=bk_e($dateTo)?>" aria-label="To date" title="To date"><select name="bill_status"><option value="all" <?=$billFilter==='all'?'selected':''?>>All Customers</option><option value="billed" <?=$billFilter==='billed'?'selected':''?>>With Bills</option><option value="new" <?=$billFilter==='new'?'selected':''?>>Without Bills</option></select><button type="submit" class="btn"><i class="bi bi-search"></i> Search</button><a class="btn alt" href="/customers.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>"><i class="bi bi-arrow-counterclockwise"></i> Reset</a><a class="btn alt" href="/customers.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>&q=<?=urlencode($search)?>&bill_status=<?=urlencode($billFilter)?>&export=csv"><i class="bi bi-file-earmark-spreadsheet"></i> Export CSV</a></form></section>
<?php if(isset($_GET['add'])||$editing||($error!==''&&!isset($_POST['delete_id'])&&!isset($_GET['delete_error']))):?><section class="panel customer-edit-panel"><div class="customer-edit-heading"><h2><?=!empty($editing['id'])?'Edit Customer':'Add Customer'?></h2><a class="btn alt" href="/customers.php?business_id=<?=$businessId?>&amp;branch_id=<?=$branchId?>">Close</a></div><form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="branch_id" value="<?=$branchId?>"><input type="hidden" name="id" value="<?=(int)($editing['id']??0)?>"><div class="grid" style="grid-template-columns:repeat(3,minmax(0,1fr))"><div class="field"><label>Customer Name *</label><input name="customer_name" required value="<?=bk_e($editing['customer_name']??$_POST['customer_name']??'')?>"></div><div class="field"><label>Mobile Number</label><input name="phone" inputmode="numeric" value="<?=bk_e($editing['phone']??$_POST['phone']??'')?>"></div><div style="align-self:end"><button type="submit" class="btn"><i class="bi bi-check-circle"></i> <?=!empty($editing['id'])?'Update Customer':'Save Customer'?></button> <a class="btn alt" href="/customers.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>"><i class="bi bi-x-circle"></i> Cancel</a></div></div></form></section><?php endif;?>

<section class="panel"><div class="customer-list"><div class="customer-row" style="background:#f4f8f4;font-weight:700;color:#536158"><div>Customer Name</div><div>Mobile Number</div><div>Last Bill Date</div><div>Total Bill Amount</div><div>Action</div></div><?php foreach($filteredRows as $x):?><div class="customer-row"><div class="customer-name"><?=bk_e($x['customer_name'])?></div><div class="customer-phone"><i class="bi bi-telephone"></i> <?=bk_e($x['phone']?:'—')?></div><div class="customer-date"><?=!empty($x['last_bill_date'])?bk_e(date('d-m-Y',strtotime((string)$x['last_bill_date']))):'—'?></div><div class="customer-total">₹<?=number_format((float)($x['total_bill_amount']??0),2)?></div><div class="customer-actions"><?php if((int)$x['id']>0):?><a class="btn alt" href="/customers.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>&edit=<?=(int)$x['id']?>"><i class="bi bi-pencil-square"></i> Edit</a><?php endif;?></div></div><?php endforeach;?><?php if(!$filteredRows):?><div class="customer-empty">No customers match this search. Clear filters or add a customer.</div><?php endif;?></div></section></main>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
  <script src="/assets/js/mobile-cards.js?v=1" defer></script>
<script>(function(){const b=document.getElementById("customerBusiness"),br=document.getElementById("customerBranch");if(b)b.addEventListener("change",function(){const u=new URL(window.location.href);u.searchParams.set("business_id",this.value);u.searchParams.delete("branch_id");u.searchParams.delete("add");u.searchParams.delete("edit");window.location.href=u.toString();});if(br)br.addEventListener("change",function(){const u=new URL(window.location.href);u.searchParams.set("branch_id",this.value);u.searchParams.delete("add");u.searchParams.delete("edit");window.location.href=u.toString();});})();</script>
</body></html>