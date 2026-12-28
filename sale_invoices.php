<?php
declare(strict_types=1);require_once __DIR__.'/includes/bootstrap.php';$user=bk_require_login();$uid=(int)$user['id'];$db=bk_db();require_once __DIR__.'/includes/print-runtime.php';
$db->query("CREATE TABLE IF NOT EXISTS bk_staff (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,
 staff_name VARCHAR(180) NOT NULL,phone VARCHAR(25) DEFAULT NULL,email VARCHAR(190) DEFAULT NULL,designation VARCHAR(100) DEFAULT NULL,
 salary DECIMAL(14,2) NOT NULL DEFAULT 0,joining_date DATE DEFAULT NULL,status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT NULL,
 INDEX idx_staff_scope(user_id,business_id,branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS bk_sales(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,invoice_no VARCHAR(100) NOT NULL,invoice_date DATE NOT NULL,customer_name VARCHAR(180) DEFAULT NULL,customer_phone VARCHAR(30) DEFAULT NULL,customer_gstin VARCHAR(15) DEFAULT NULL,customer_state VARCHAR(100) DEFAULT NULL,customer_address VARCHAR(255) DEFAULT NULL,subtotal DECIMAL(14,2) DEFAULT 0,tax_total DECIMAL(14,2) DEFAULT 0,discount_total DECIMAL(14,2) DEFAULT 0,grand_total DECIMAL(14,2) DEFAULT 0,notes TEXT DEFAULT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,INDEX idx_sales_scope(user_id,business_id,branch_id,invoice_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
foreach(["customer_gstin"=>"VARCHAR(15) NULL","customer_state"=>"VARCHAR(100) NULL","customer_address"=>"VARCHAR(255) NULL"] as $cn=>$ct){$ck=$db->query("SHOW COLUMNS FROM bk_sales LIKE '$cn'");if($ck&&$ck->num_rows===0)$db->query("ALTER TABLE bk_sales ADD COLUMN $cn $ct");}$paymentCol=$db->query("SHOW COLUMNS FROM bk_sales LIKE 'payment_mode'");if($paymentCol&&$paymentCol->num_rows===0)$db->query("ALTER TABLE bk_sales ADD COLUMN payment_mode VARCHAR(20) NOT NULL DEFAULT 'Cash' AFTER customer_address");$billedStaffCol=$db->query("SHOW COLUMNS FROM bk_sales LIKE 'billed_by_staff_id'");if($billedStaffCol&&$billedStaffCol->num_rows===0)$db->query("ALTER TABLE bk_sales ADD COLUMN billed_by_staff_id BIGINT UNSIGNED NULL AFTER branch_id");
$db->query("CREATE TABLE IF NOT EXISTS bk_sale_items(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,sale_id BIGINT UNSIGNED NOT NULL,purchase_item_id BIGINT UNSIGNED NOT NULL,product_name VARCHAR(180) NOT NULL,sku VARCHAR(100) DEFAULT NULL,barcode VARCHAR(100) DEFAULT NULL,qty DECIMAL(14,3) DEFAULT 0,sale_rate DECIMAL(14,2) DEFAULT 0,gst_percent DECIMAL(5,2) DEFAULT 0,discount_percent DECIMAL(5,2) DEFAULT 0,line_total DECIMAL(14,2) DEFAULT 0,INDEX idx_sale_item_sale(sale_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$soldStaffCol=$db->query("SHOW COLUMNS FROM bk_sale_items LIKE 'sold_by_staff_id'");if($soldStaffCol&&$soldStaffCol->num_rows===0)$db->query("ALTER TABLE bk_sale_items ADD COLUMN sold_by_staff_id BIGINT UNSIGNED NULL AFTER purchase_item_id");
$db->query("CREATE TABLE IF NOT EXISTS bk_sale_returns(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,business_id BIGINT UNSIGNED NOT NULL,branch_id BIGINT UNSIGNED NOT NULL,sale_id BIGINT UNSIGNED NOT NULL,return_no VARCHAR(100) NOT NULL,return_date DATE NOT NULL,subtotal DECIMAL(14,2) DEFAULT 0,tax_total DECIMAL(14,2) DEFAULT 0,grand_total DECIMAL(14,2) DEFAULT 0,reason VARCHAR(255) DEFAULT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,INDEX idx_sale_return_scope(user_id,business_id,branch_id,return_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->query("CREATE TABLE IF NOT EXISTS bk_sale_return_items(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,return_id BIGINT UNSIGNED NOT NULL,sale_item_id BIGINT UNSIGNED NOT NULL,purchase_item_id BIGINT UNSIGNED NOT NULL,product_name VARCHAR(180) NOT NULL,qty DECIMAL(14,3) DEFAULT 0,sale_rate DECIMAL(14,2) DEFAULT 0,gst_percent DECIMAL(5,2) DEFAULT 0,line_total DECIMAL(14,2) DEFAULT 0,INDEX idx_sale_return_item(return_id),INDEX idx_sale_return_source(sale_item_id),INDEX idx_sale_return_purchase_item(purchase_item_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$businesses=[];$q=$db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');$q->bind_param('i',$uid);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$businesses[]=$x;$q->close();if(!$businesses)bk_redirect('/businesses.php?add=1');$businessId=(int)($_REQUEST['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);$owned=array_column($businesses,'business_name','id');if(!isset($owned[$businessId]))$businessId=(int)$businesses[0]['id'];$branches=[];$q=$db->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY branch_name');$q->bind_param('ii',$uid,$businessId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$branches[]=$x;$q->close();$branchId=(int)($_REQUEST['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));$valid=array_column($branches,'branch_name','id');if(!isset($valid[$branchId]))$branchId=(int)($branches[0]['id']??0);
$seller=[];$sellerQuery=$db->prepare('SELECT b.business_name,b.phone,b.email,b.gstin,b.address,b.address_line2,b.city,b.district,b.state,b.pincode,b.logo_path,br.branch_name,br.phone AS branch_phone,br.gstin AS branch_gstin,br.address AS branch_address,br.address_line2 AS branch_address_line2,br.city AS branch_city,br.district AS branch_district,br.state AS branch_state,br.pincode AS branch_pincode,br.logo_path AS branch_logo_path FROM bk_businesses b LEFT JOIN bk_branches br ON br.business_id=b.id AND br.id=? AND br.user_id=b.user_id WHERE b.id=? AND b.user_id=? LIMIT 1');if($sellerQuery){$sellerQuery->bind_param('iii',$branchId,$businessId,$uid);$sellerQuery->execute();$seller=$sellerQuery->get_result()->fetch_assoc()?:[];$sellerQuery->close();}
$sellerState=trim((string)($seller['branch_state']??''))?:trim((string)($seller['state']??''));$sellerGstin=trim((string)($seller['branch_gstin']??''))?:trim((string)($seller['gstin']??''));$buyerGstin=trim((string)($sale['customer_gstin']??''));$buyerState=trim((string)($sale['customer_state']??''));$sellerStateCode=substr(preg_replace('/\\D/','',$sellerGstin),0,2);$buyerStateCode=substr(preg_replace('/\\D/','',$buyerGstin),0,2);$isInterState=($sellerStateCode!==''&&$buyerStateCode!=='')?($sellerStateCode!==$buyerStateCode):($sellerState!==''&&$buyerState!==''&&strcasecmp($sellerState,$buyerState)!==0);
$taxBreakdown=['cgst'=>0.0,'sgst'=>0.0,'igst'=>0.0];foreach($items as &$taxItem){$gross=(float)$taxItem['line_total'];$gstRate=(float)$taxItem['gst_percent'];$taxable=$gstRate>0?$gross/(1+$gstRate/100):$gross;$itemTax=max(0,$gross-$taxable);$taxItem['taxable_amount']=$taxable;$taxItem['tax_amount']=$itemTax;$taxItem['cgst_amount']=$isInterState?0:$itemTax/2;$taxItem['sgst_amount']=$isInterState?0:$itemTax/2;$taxItem['igst_amount']=$isInterState?$itemTax:0;$taxBreakdown['cgst']+=$taxItem['cgst_amount'];$taxBreakdown['sgst']+=$taxItem['sgst_amount'];$taxBreakdown['igst']+=$taxItem['igst_amount'];}unset($taxItem);
$invoiceColumns=$bkPrintSettings['columns'];foreach(['hsn','sgst','cgst','igst'] as $requiredInvoiceColumn){if(!in_array($requiredInvoiceColumn,$invoiceColumns,true))$invoiceColumns[]=$requiredInvoiceColumn;}

$staffOptions=[];if($branchId){$q=$db->prepare("SELECT id,staff_name,status FROM bk_staff WHERE user_id=? AND business_id=? AND branch_id=? ORDER BY CASE WHEN status='Active' THEN 0 ELSE 1 END,staff_name");$q->bind_param('iii',$uid,$businessId,$branchId);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$staffOptions[]=$x;$q->close();}
$validStaffIds=array_fill_keys(array_map(static fn($x)=>(string)$x['id'],$staffOptions),true);
$view=(int)($_GET['view']??0);$sale=null;$items=[];if($view){$q=$db->prepare('SELECT s.*,st.staff_name AS billed_by_staff_name FROM bk_sales s LEFT JOIN bk_staff st ON st.id=s.billed_by_staff_id AND st.user_id=s.user_id AND st.business_id=s.business_id AND st.branch_id=s.branch_id WHERE s.id=? AND s.user_id=? AND s.business_id=? AND s.branch_id=?');$q->bind_param('iiii',$view,$uid,$businessId,$branchId);$q->execute();$sale=$q->get_result()->fetch_assoc();$q->close();if($sale){$q=$db->prepare('SELECT si.*,pi.hsn,pi.color,pi.size,st.staff_name AS sold_by_staff_name FROM bk_sale_items si LEFT JOIN bk_purchase_items pi ON pi.id=si.purchase_item_id LEFT JOIN bk_staff st ON st.id=si.sold_by_staff_id AND st.user_id=? AND st.business_id=? AND st.branch_id=? WHERE si.sale_id=? ORDER BY si.id');$q->bind_param('iiii',$uid,$businessId,$branchId,$view);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$items[]=$x;$q->close();}}
function bk_sale_amount_words(float $amount): string {
    $ones=['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
    $tens=['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
    $under1000=function(int $n) use ($ones,$tens): string {
        $out='';
        if($n>=100){$out.=$ones[intdiv($n,100)].' Hundred';$n%=100;if($n)$out.=' ';}
        if($n>=20){$out.=$tens[intdiv($n,10)];$n%=10;if($n)$out.=' '.$ones[$n];}
        elseif($n>0){$out.=$ones[$n];}
        return $out;
    };
    $number=max(0,(int)round($amount*100));$rupees=intdiv($number,100);$paise=$number%100;
    if($rupees===0)$words='Zero';else{$parts=[];foreach([[10000000,'Crore'],[100000,'Lakh'],[1000,'Thousand'],[1,'']] as [$div,$label]){$chunk=intdiv($rupees,$div);if($chunk){$parts[]=$under1000($chunk).($label?' '.$label:'');$rupees%=$div;}}$words=implode(' ',$parts);}
    $result='Rupees '.$words;if($paise)$result.=' and '.$under1000($paise).' Paise';return $result.' Only';
}
$search=trim((string)($_GET['q']??''));$dateFrom=trim((string)($_GET['date_from']??''));$dateTo=trim((string)($_GET['date_to']??''));$paymentFilter=trim((string)($_GET['payment_mode']??''));$billedByFilter=trim((string)($_GET['billed_by_staff_id']??''));$soldByFilter=trim((string)($_GET['sold_by_staff_id']??''));
if($billedByFilter!==''&&$billedByFilter!=='0'&&!isset($validStaffIds[$billedByFilter]))$billedByFilter='';
if($soldByFilter!==''&&$soldByFilter!=='0'&&!isset($validStaffIds[$soldByFilter]))$soldByFilter='';
$sql='SELECT s.*,st.staff_name AS billed_by_staff_name,(SELECT GROUP_CONCAT(DISTINCT st2.staff_name ORDER BY st2.staff_name SEPARATOR \', \') FROM bk_sale_items si2 LEFT JOIN bk_staff st2 ON st2.id=si2.sold_by_staff_id AND st2.user_id=s.user_id AND st2.business_id=s.business_id AND st2.branch_id=s.branch_id WHERE si2.sale_id=s.id) AS sold_by_staff_names FROM bk_sales s LEFT JOIN bk_staff st ON st.id=s.billed_by_staff_id AND st.user_id=s.user_id AND st.business_id=s.business_id AND st.branch_id=s.branch_id WHERE s.user_id=? AND s.business_id=? AND s.branch_id=?';$types='iii';$params=[$uid,$businessId,$branchId];
if($search!==''){$sql.=' AND (invoice_no LIKE ? OR customer_name LIKE ? OR customer_phone LIKE ?)';$like='%'.$search.'%';$types.='sss';$params[]=$like;$params[]=$like;$params[]=$like;}
if($dateFrom!==''&&preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$dateFrom)){$sql.=' AND invoice_date>=?';$types.='s';$params[]=$dateFrom;}
if($dateTo!==''&&preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$dateTo)){$sql.=' AND invoice_date<=?';$types.='s';$params[]=$dateTo;}
if($paymentFilter!==''){$sql.=' AND payment_mode=?';$types.='s';$params[]=$paymentFilter;}
if($billedByFilter==='0'){$sql.=' AND (s.billed_by_staff_id IS NULL OR s.billed_by_staff_id=0)';}elseif($billedByFilter!==''){$sql.=' AND s.billed_by_staff_id=?';$types.='i';$params[]=(int)$billedByFilter;}
if($soldByFilter==='0'){$sql.=' AND EXISTS (SELECT 1 FROM bk_sale_items sif WHERE sif.sale_id=s.id AND (sif.sold_by_staff_id IS NULL OR sif.sold_by_staff_id=0))';}elseif($soldByFilter!==''){$sql.=' AND EXISTS (SELECT 1 FROM bk_sale_items sif WHERE sif.sale_id=s.id AND sif.sold_by_staff_id=?)';$types.='i';$params[]=(int)$soldByFilter;}
$sql.=' ORDER BY s.invoice_date DESC,s.id DESC LIMIT 500';$rows=[];$q=$db->prepare($sql);if(!$q)throw new RuntimeException('Sale invoice query failed: '.$db->error);$bindValues=[];$bindValues[]=&$types;foreach($params as &$paramValue)$bindValues[]=&$paramValue;unset($paramValue);call_user_func_array([$q,'bind_param'],$bindValues);$q->execute();$r=$q->get_result();while($x=$r->fetch_assoc())$rows[]=$x;$q->close();
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sale Invoice Register | BillKendra</title><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Arial}.top{height:54px;background:#172b25;color:white;padding:0 20px;display:flex;align-items:center}.logo{font-size:19px;color:white;font-weight:bold;text-decoration:none}.logo b{color:#b7e47d}.nav{display:flex;flex-wrap:wrap;background:white;border-bottom:1px solid #ddd;padding:0 16px}.nav a{padding:14px 12px;text-decoration:none;color:#536158;font-weight:bold}.group{position:relative}.sub{display:none;position:absolute;top:100%;left:0;z-index:5;background:white;min-width:180px;box-shadow:0 5px 15px #0002}.group:hover .sub,.group:focus-within .sub{display:block}.sub a{display:block;padding:10px}.wrap{padding:20px}.head{display:flex;justify-content:space-between;align-items:center;margin-bottom:15px}.head h1{margin:0;font-size:21px}.panel{background:white;border:1px solid #e1e8e2;border-radius:7px;padding:15px;margin-bottom:14px}.btn{display:inline-block;padding:9px 13px;background:#176b4b;color:white;text-decoration:none;border:0;border-radius:4px;cursor:pointer;font-weight:bold}.btn.alt{background:#edf2ed;color:#46564b}.tablewrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:800px}th,td{text-align:left;padding:9px;border-bottom:1px solid #e8eee9;font-size:11px}th{background:#f4f8f4}.muted{font-size:11px;color:#78847d}.right{text-align:right}.invoice{max-width:900px;margin:auto}.invoice h2{text-align:center}.invoice .totals{margin-left:auto;width:280px;line-height:2}.invoice .totals div{display:flex;justify-content:space-between}@media print{.top,.nav,.bk-main-nav,.bk-nav-toggle,.head,.no-print{display:none!important}body{background:white}.wrap{padding:0}.panel{border:0}.invoice{max-width:none}.tablewrap{overflow:visible!important}}
/* Sale Exchange and Back button labels — black */
.invoice.bk-professional-invoice .no-print a.btn.alt,
.invoice.bk-professional-invoice .no-print a.btn.alt:visited,
.invoice.bk-professional-invoice .no-print a.btn.alt:hover,
.invoice.bk-professional-invoice .no-print a.btn.alt:focus {
  color:#000!important;
  -webkit-text-fill-color:#000!important;
}
</style><style id="bk-invoice-print-settings"><?= $bkPrintCss ?></style><style id="bk-professional-tax-invoice">
.invoice.bk-professional-invoice{max-width:1100px!important;padding:26px!important;color:#172b25!important;font-family:Arial,sans-serif!important;border:1px solid #d8e2dc!important;border-radius:8px!important}
.bk-invoice-brand{display:flex;align-items:center;gap:16px;min-height:84px}.bk-invoice-brand img{width:82px;height:70px;object-fit:contain}.bk-invoice-brand>div:first-of-type{flex:1;min-width:0}.bk-invoice-brand h2{margin:0 0 6px;text-align:left;font-size:21px;color:#176b4b}.bk-invoice-brand>div:first-of-type>div{font-size:10px;line-height:1.55;color:#526158}.bk-invoice-title{text-align:right;min-width:150px}.bk-invoice-title strong{display:block;font-size:18px;letter-spacing:1px}.bk-invoice-title span{font-size:9px;color:#64736a}.bk-invoice-parties{display:grid;grid-template-columns:1fr 1fr;gap:18px;padding:12px 0 16px}.bk-invoice-parties>div{display:flex;flex-direction:column;gap:5px;font-size:11px}.bk-invoice-parties>div:last-child{align-items:flex-end}.bk-invoice-parties>div> b:first-child{color:#176b4b;text-transform:uppercase;font-size:10px;letter-spacing:.5px}.bk-invoice-parties strong{font-size:13px}.bk-professional-invoice .tablewrap{overflow-x:auto;border:1px solid #dce5de;border-radius:5px}.bk-professional-invoice .bk-tax-invoice-table{width:100%;min-width:0;border-collapse:collapse}.bk-professional-invoice .bk-tax-invoice-table th{background:#edf5ef;color:#244333;padding:10px 7px;font-size:9px;text-transform:uppercase;letter-spacing:.25px;border-bottom:1px solid #cbd9ce}.bk-professional-invoice .bk-tax-invoice-table td{padding:10px 7px;font-size:10px;vertical-align:top;border-bottom:1px solid #e8eee9}.bk-professional-invoice .bk-tax-invoice-table td strong{display:block;font-size:10px;line-height:1.4}.bk-professional-invoice .bk-product-variant{display:block;margin-top:3px;font-size:9px}.bk-invoice-bottom{display:grid;grid-template-columns:minmax(220px,1fr) minmax(230px,310px);gap:24px;margin:16px 0 8px}.bk-tax-summary{font-size:11px;line-height:2}.bk-tax-summary h3{font-size:11px;margin:0 0 5px;color:#176b4b;text-transform:uppercase}.bk-tax-summary>div,.bk-grand-total>div{display:flex;justify-content:space-between;gap:14px}.bk-grand-total{width:100%!important;line-height:2;font-size:11px}.bk-grand-total>div:last-child{border-top:1px solid #b8c9bd;padding-top:7px;margin-top:5px;font-size:16px;color:#176b4b}.bk-professional-invoice .amount-words{padding:10px;background:#f2f7f3;border:1px solid #dce8df;border-radius:4px;font-size:10px}.bk-professional-invoice .no-print{justify-content:flex-end!important}
@media(max-width:650px){.invoice.bk-professional-invoice{padding:12px!important}.bk-invoice-brand{align-items:flex-start;flex-wrap:wrap}.bk-invoice-brand img{width:58px;height:55px}.bk-invoice-brand h2{font-size:17px}.bk-invoice-title{width:100%;text-align:left;padding:6px 0}.bk-invoice-parties{grid-template-columns:1fr}.bk-invoice-parties>div:last-child{align-items:flex-start}.bk-invoice-bottom{grid-template-columns:1fr}.bk-professional-invoice .bk-tax-invoice-table{min-width:850px}}
@media print{.top,.nav,.bk-main-nav,.bk-nav-toggle,.head,.no-print{display:none!important}.invoice.bk-professional-invoice{max-width:none!important;margin:0!important;padding:8mm!important;border:0!important;border-radius:0!important;box-shadow:none!important}.bk-professional-invoice .tablewrap{overflow:visible!important}.bk-professional-invoice .bk-tax-invoice-table{min-width:0!important;width:100%!important;table-layout:auto!important}.bk-professional-invoice .bk-tax-invoice-table th,.bk-professional-invoice .bk-tax-invoice-table td{font-size:8px!important;padding:5px 4px!important;white-space:normal!important}.bk-invoice-brand{break-inside:avoid}.bk-invoice-parties,.bk-invoice-bottom{break-inside:avoid}}
</style>    <link rel="stylesheet" href="/assets/css/responsive.css?v=3">
<style id="bk-sale-invoice-register-csharp-soft">
/* Sale Invoice Register — Classic C# Soft Sky Blue */
html body{background:#dceef7!important;color:#111!important;font-family:Tahoma,"Segoe UI",Arial,sans-serif!important}
html body main.wrap{width:100%!important;max-width:none!important;padding:14px 18px!important;background:#dceef7!important}
html body main.wrap>.head{padding:11px 14px!important;margin:0 0 11px!important;background:linear-gradient(#fafdff,#d8ebf6)!important;border:1px solid #9fc5da!important;border-radius:5px!important;box-shadow:inset 0 1px #fff,0 1px 3px #365d7020!important}
html body main.wrap>.head h1{font:700 20px Tahoma,"Segoe UI",Arial,sans-serif!important;color:#102b3b!important;margin:0!important}
html body main.wrap>.head .muted{font-size:11px!important;color:#526879!important;margin-top:4px!important}
html body main.wrap .panel{background:#f7fbfe!important;border:1px solid #9fc5da!important;border-radius:5px!important;padding:12px!important;margin-bottom:10px!important;box-shadow:0 2px 5px #31576c18!important}
html body main.wrap .panel form{display:flex!important;align-items:end!important;gap:9px!important;flex-wrap:wrap!important}
html body main.wrap .panel form>input[name="q"]{flex:1 1 220px!important;min-width:180px!important;height:35px!important;padding:6px 9px!important}
html body main.wrap .panel form label{display:flex!important;align-items:center!important;gap:6px!important;font:700 12px Tahoma,Arial,sans-serif!important;color:#17384a!important}
html body main.wrap .panel form input,html body main.wrap .panel form select{height:35px!important;padding:6px 9px!important;background:#fff!important;color:#111!important;border:1px solid #8fb6ca!important;border-radius:3px!important;font:13px Tahoma,Arial,sans-serif!important;box-sizing:border-box!important}
html body main.wrap .btn,html body main.wrap button.btn,html body main.wrap a.btn{min-height:34px!important;padding:7px 12px!important;background:linear-gradient(#fafdff,#cfe7f4)!important;border:1px solid #82afc8!important;border-radius:4px!important;color:#102b3b!important;font:700 12px Tahoma,Arial,sans-serif!important;box-shadow:inset 0 1px #fff,0 1px 2px #254a601c!important;text-decoration:none!important}
html body main.wrap .btn:hover{background:linear-gradient(#fff,#b9dced)!important;border-color:#5796b8!important}
html body main.wrap .tablewrap{width:100%!important;max-height:calc(100vh - 260px)!important;overflow:auto!important;border:1px solid #a9c8d9!important;border-radius:4px!important;background:#fff!important}
html body main.wrap table{width:100%!important;min-width:1150px!important;border-collapse:collapse!important;background:#fff!important;white-space:nowrap!important}
html body main.wrap table thead th{position:sticky!important;top:0!important;z-index:3!important;background:linear-gradient(#e7f3fa,#cfe5f1)!important;color:#102b3b!important;border:1px solid #a9c8d9!important;padding:9px 8px!important;font:700 12px Tahoma,Arial,sans-serif!important}
html body main.wrap table tbody td{background:#fff!important;color:#111!important;border-bottom:1px solid #d5e4ec!important;padding:8px!important;font:12px Tahoma,Arial,sans-serif!important;vertical-align:middle!important}
html body main.wrap table tbody tr:nth-child(even) td{background:#f1f8fc!important}
html body main.wrap table tbody tr:hover td{background:#e2f1f9!important}
html body main.wrap table a{color:#12628b!important;font-weight:700!important}
html body main.wrap .muted{color:#526879!important}
html body main.wrap i.bi,html body main.wrap .bi,html body main.wrap [class^="bi-"],html body main.wrap [class*=" bi-"],html body main.wrap svg{color:#000!important;fill:#000!important;stroke:#000!important}
html body main.wrap .invoice{max-width:1000px!important;background:#fff!important;padding:22px!important}
@media(max-width:760px){html body main.wrap{padding:8px!important}html body main.wrap>.head{align-items:flex-start!important;gap:8px!important;flex-wrap:wrap!important;padding:10px!important}html body main.wrap .panel{padding:8px!important}html body main.wrap .panel form{align-items:stretch!important}html body main.wrap .panel form>*{max-width:100%!important}html body main.wrap .panel form>input[name="q"]{flex-basis:100%!important;width:100%!important}html body main.wrap .panel form label{justify-content:space-between!important;width:100%!important}html body main.wrap .tablewrap{max-height:none!important}}
@media print{html body{background:#fff!important}html body main.wrap{padding:0!important}html body main.wrap .tablewrap{max-height:none!important;overflow:visible!important}html body main.wrap table{min-width:0!important;width:100%!important}html body main.wrap table th,html body main.wrap table td{font-size:8px!important;padding:4px!important;white-space:normal!important}html body main.wrap table thead th{position:static!important}}

/* Sale Invoice Register — responsive invoice cards */
.invoice-register-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,430px),1fr));gap:12px}
.sale-register-card{min-width:0;background:#fff;border:1px solid #a9c8d9;border-radius:7px;padding:14px;box-shadow:0 2px 5px #31576c18}
.sale-card-top{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;padding-bottom:11px;border-bottom:1px solid #dce9f0}
.sale-card-label{display:block;color:#526879;font-size:10px;font-weight:700;letter-spacing:.55px;margin-bottom:4px}
.sale-card-invoice{display:block;color:#123e56;font-size:14px;overflow-wrap:anywhere}
.sale-card-payment{flex:none;padding:5px 9px;background:#e5f2f9;border:1px solid #b7d4e4;border-radius:20px;color:#164d6a;font-size:11px;font-weight:700}
.sale-card-customer{display:grid;grid-template-columns:1.2fr 1fr auto;gap:10px;padding:12px 0;border-bottom:1px solid #e5eef3}
.sale-card-customer strong,.sale-card-staff strong{display:block;color:#172b35;font-size:12px;overflow-wrap:anywhere}
.sale-card-staff{display:grid;grid-template-columns:1fr 1fr;gap:10px;padding:11px 0;border-bottom:1px solid #e5eef3}
.sale-card-amounts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px;padding:12px 0}
.sale-card-amounts>div{display:flex;flex-direction:column;gap:4px;color:#526879;font-size:11px}
.sale-card-amounts strong{color:#172b35;font-size:12px}
.sale-card-amounts .sale-card-grand{grid-column:1/-1;flex-direction:row;justify-content:space-between;align-items:center;padding:10px 11px;background:#eaf4fa;border:1px solid #c5dce9;border-radius:5px;color:#123e56;font-weight:700}
.sale-card-amounts .sale-card-grand strong{font-size:17px;color:#12628b}
.sale-card-actions{display:flex;justify-content:flex-end;padding-top:9px;border-top:1px solid #e5eef3}
.sale-card-actions .btn{display:inline-flex;align-items:center;gap:6px}
.sale-register-empty{grid-column:1/-1;display:flex;flex-direction:column;align-items:center;gap:7px;padding:34px 15px;background:#fff;border:1px dashed #a9c8d9;border-radius:7px;color:#526879}
.sale-register-empty i{font-size:25px;color:#477f9b}
.sale-register-empty strong{color:#17384a}
@media(max-width:520px){.invoice-register-cards{grid-template-columns:minmax(0,1fr);gap:9px}.sale-register-card{padding:11px}.sale-card-customer{grid-template-columns:1fr 1fr}.sale-card-customer>div:first-child{grid-column:1/-1}.sale-card-amounts{gap:7px}.sale-card-amounts>div{font-size:10px}.sale-card-amounts strong{font-size:11px}.sale-card-amounts .sale-card-grand strong{font-size:16px}}


/* Keep every register-card information row on the same column grid */
.sale-card-customer,.sale-card-staff,.sale-card-amounts{grid-template-columns:repeat(3,minmax(0,1fr))!important}
@media(max-width:520px){
 .sale-card-customer,.sale-card-staff,.sale-card-amounts{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 .sale-card-customer>div:first-child{grid-column:1/-1!important}
 .sale-card-amounts .sale-card-grand{grid-column:1/-1!important}
}
/* Refined Sale Invoice Register layout */
html body main.wrap{max-width:1500px!important;margin:0 auto!important;padding:20px 24px!important}
html body main.wrap>.head{min-height:58px!important;padding:14px 18px!important;border-radius:9px!important}
.invoice-register-cards{width:100%;max-width:1400px;margin:0 auto;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));align-items:stretch;gap:16px}
.sale-register-card{display:flex;flex-direction:column;min-width:0;padding:16px;border:1px solid #c4d9e6;border-radius:10px;background:linear-gradient(180deg,#fff 0%,#fafdff 100%);box-shadow:0 3px 12px rgba(27,70,94,.08);transition:box-shadow .18s ease,border-color .18s ease}
.sale-register-card:hover{border-color:#8dbbd2;box-shadow:0 6px 18px rgba(27,70,94,.13)}
.sale-card-top{align-items:center;padding-bottom:13px}
.sale-card-invoice{font-size:15px;line-height:1.35;letter-spacing:.1px}
.sale-card-payment{padding:6px 11px;white-space:nowrap}
.sale-card-customer{grid-template-columns:minmax(0,1.2fr) minmax(0,1fr) minmax(95px,.8fr);gap:12px;padding:14px 0}
.sale-card-customer>div,.sale-card-staff>div{min-width:0}
.sale-card-customer strong,.sale-card-staff strong{font-size:13px;line-height:1.45;overflow-wrap:anywhere}
.sale-card-staff{gap:12px;padding:13px 0}
.sale-card-amounts{gap:10px;padding:14px 0}
.sale-card-amounts>div{min-width:0;font-size:12px}
.sale-card-amounts strong{font-size:13px;font-variant-numeric:tabular-nums}
.sale-card-amounts .sale-card-grand{padding:12px 14px;border-radius:7px}
.sale-card-amounts .sale-card-grand strong{font-size:19px}
.sale-card-actions{margin-top:auto;padding-top:12px}
.sale-card-actions .btn{min-height:38px!important;padding:9px 16px!important;border-radius:6px!important}
html body main.wrap>.panel.no-print{padding:15px!important;border-radius:9px!important}
html body main.wrap>.panel.no-print form{display:grid!important;grid-template-columns:minmax(220px,1.5fr) repeat(2,minmax(145px,.8fr)) repeat(3,minmax(155px,1fr)) auto auto!important;align-items:end!important;gap:10px!important}
html body main.wrap>.panel.no-print form>input[type=hidden]{display:none!important}
html body main.wrap>.panel.no-print form>input[name=q]{width:100%!important;min-width:0!important;height:39px!important}
html body main.wrap>.panel.no-print form>label{display:flex!important;flex-direction:column!important;align-items:stretch!important;gap:5px!important;min-width:0!important}
html body main.wrap>.panel.no-print form>label input{width:100%!important;min-width:0!important}
html body main.wrap>.panel.no-print form>select{width:100%!important;min-width:0!important;height:39px!important}
html body main.wrap>.panel.no-print form>.btn{height:39px!important;white-space:nowrap!important}
.sale-register-empty{min-height:180px;border-radius:10px}
@media(max-width:1250px){
 html body main.wrap>.panel.no-print form{grid-template-columns:repeat(3,minmax(0,1fr))!important}
 html body main.wrap>.panel.no-print form>input[name=q]{grid-column:span 3}
}
@media(max-width:900px){
 html body main.wrap{padding:14px!important}
 .invoice-register-cards{grid-template-columns:minmax(0,1fr);max-width:720px;gap:12px}
 html body main.wrap>.panel.no-print form{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 html body main.wrap>.panel.no-print form>input[name=q]{grid-column:1/-1}
}
@media(max-width:560px){
 html body main.wrap{padding:9px!important}
 html body main.wrap>.head{padding:11px 13px!important}
 html body main.wrap>.head h1{font-size:18px!important}
 html body main.wrap>.panel.no-print{padding:10px!important}
 html body main.wrap>.panel.no-print form{grid-template-columns:minmax(0,1fr)!important;gap:9px!important}
 html body main.wrap>.panel.no-print form>input[name=q]{grid-column:auto!important;height:42px!important}
 html body main.wrap>.panel.no-print form>label{width:100%!important;font-size:11px!important}
 html body main.wrap>.panel.no-print form>label input,html body main.wrap>.panel.no-print form>select{height:40px!important;width:100%!important}
 html body main.wrap>.panel.no-print form>.btn{width:100%!important;height:41px!important;justify-content:center!important}
 .sale-register-card{padding:12px;border-radius:9px}
 .sale-card-top{gap:8px}
 .sale-card-invoice{font-size:13px}
 .sale-card-customer{grid-template-columns:repeat(2,minmax(0,1fr));gap:11px;padding:12px 0}
 .sale-card-customer>div:first-child{grid-column:1/-1}
 .sale-card-staff{grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;padding:11px 0}
 .sale-card-customer strong,.sale-card-staff strong{font-size:12px}
 .sale-card-amounts{grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;padding:11px 0}
 .sale-card-amounts>div{font-size:10px}
 .sale-card-amounts strong{font-size:11px;overflow-wrap:anywhere}
 .sale-card-amounts .sale-card-grand{padding:11px}
 .sale-card-amounts .sale-card-grand strong{font-size:17px}
 .sale-card-actions .btn{width:100%;justify-content:center!important}
}
@media(max-width:360px){
 .sale-card-top{align-items:flex-start}
 .sale-card-invoice{font-size:12px}
 .sale-card-payment{font-size:10px;padding:5px 8px}
 .sale-card-amounts{grid-template-columns:1fr 1fr}
 .sale-card-amounts .sale-card-grand{grid-column:1/-1}
}


/* Fix Sale Invoice Register label/value separation */
.invoice-register-cards .sale-register-card .sale-card-customer>div,
.invoice-register-cards .sale-register-card .sale-card-staff>div{
  display:flex!important;
  flex-direction:column!important;
  align-items:flex-start!important;
  justify-content:flex-start!important;
  gap:5px!important;
  min-width:0!important;
  line-height:1.4!important;
}
.invoice-register-cards .sale-register-card .sale-card-label{
  display:block!important;
  width:100%!important;
  margin:0!important;
  padding:0!important;
  line-height:1.3!important;
  white-space:normal!important;
  overflow-wrap:anywhere!important;
  font-size:10px!important;
  font-weight:700!important;
  letter-spacing:.55px!important;
}
.invoice-register-cards .sale-register-card .sale-card-customer strong,
.invoice-register-cards .sale-register-card .sale-card-staff strong{
  display:block!important;
  width:100%!important;
  margin:0!important;
  padding:0!important;
  line-height:1.45!important;
  white-space:normal!important;
  overflow-wrap:anywhere!important;
}
.invoice-register-cards .sale-register-card .sale-card-amounts>div:not(.sale-card-grand){
  display:flex!important;
  flex-direction:column!important;
  align-items:flex-start!important;
  gap:5px!important;
  min-width:0!important;
  line-height:1.35!important;
}
.invoice-register-cards .sale-register-card .sale-card-amounts>div:not(.sale-card-grand)>span,
.invoice-register-cards .sale-register-card .sale-card-amounts>div:not(.sale-card-grand)>strong{
  display:block!important;
  width:100%!important;
  line-height:1.4!important;
  white-space:normal!important;
  overflow-wrap:anywhere!important;
}
@media(max-width:560px){
  .invoice-register-cards .sale-register-card .sale-card-label{font-size:9px!important}
  .invoice-register-cards .sale-register-card .sale-card-customer,
  .invoice-register-cards .sale-register-card .sale-card-staff{row-gap:13px!important}
}
</style>
<style id="bk-print-only-invoice">
@page{size:auto;margin:8mm}
@media print{
  html,body{margin:0!important;padding:0!important;background:#fff!important;min-height:0!important}
  body *{visibility:hidden!important}
  .invoice.bk-professional-invoice,
  .invoice.bk-professional-invoice *{visibility:visible!important}
  .invoice.bk-professional-invoice{
    position:absolute!important;left:0!important;top:0!important;
    width:100%!important;max-width:none!important;margin:0!important;
    padding:0!important;border:0!important;border-radius:0!important;
    box-shadow:none!important;background:#fff!important;
  }
  .invoice.bk-professional-invoice .no-print,
  .invoice.bk-professional-invoice button,
  .invoice.bk-professional-invoice a{display:none!important}
  .invoice.bk-professional-invoice .tablewrap{overflow:visible!important}
}
</style>
</head><body><header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a></header><?php require __DIR__.'/includes/main-nav.php'; ?><main class="wrap"><div class="head"><div><h1><?= $sale?'Sale Invoice':'Sale Invoice Register' ?></h1></div></div>
<?php if($sale):?><section class="panel invoice bk-professional-invoice"><div class="bk-invoice-brand"><?php $sellerLogo=(string)($seller['branch_logo_path']??'')?: (string)($seller['logo_path']??'');if($sellerLogo!==''):?><img src="<?=bk_e($sellerLogo)?>" alt="Business logo"><?php endif;?><div><h2><?=bk_e($seller['business_name']??$owned[$businessId])?></h2><div><?=bk_e(trim(implode(', ',array_filter([(string)($seller['branch_address']??'')?: (string)($seller['address']??''),(string)($seller['branch_address_line2']??'')?: (string)($seller['address_line2']??''),(string)($seller['branch_city']??'')?: (string)($seller['city']??''),(string)($seller['branch_district']??'')?: (string)($seller['district']??''),(string)($seller['branch_state']??'')?: (string)($seller['state']??''),(string)($seller['branch_pincode']??'')?: (string)($seller['pincode']??'')]))))?></div><div><?php if(!empty($seller['branch_phone']??$seller['phone'])):?>Phone: <?=bk_e($seller['branch_phone']??$seller['phone'])?><?php endif;?> <?php if(!empty($seller['email'])):?> | <?=bk_e($seller['email'])?><?php endif;?></div><?php if($sellerGstin!==''):?><div><b>GSTIN:</b> <?=bk_e($sellerGstin)?></div><?php endif;?></div><div class="bk-invoice-title"><strong>TAX INVOICE</strong><span>Original for Recipient</span></div></div><hr><div class="bk-invoice-parties"><div><b>Bill To</b><strong><?=bk_e($sale['customer_name']?:'Cash Customer')?></strong><?=!empty($sale['customer_phone'])?'<span>'.bk_e($sale['customer_phone']).'</span>':''?><?php if(!empty($sale['customer_gstin'])):?><span><b>GSTIN:</b> <?=bk_e($sale['customer_gstin'])?></span><?php endif;?><?php if(!empty($sale['customer_state'])):?><span><b>State:</b> <?=bk_e($sale['customer_state'])?></span><?php endif;?><?php if(!empty($sale['customer_address'])):?><span><?=bk_e($sale['customer_address'])?></span><?php endif;?></div><div><span><b>Invoice No.</b> <?=bk_e($sale['invoice_no'])?></span><span><b>Date</b> <?=bk_e($sale['invoice_date'])?></span><span><b>Payment</b> <?=bk_e($sale['payment_mode']??'Cash')?></span><span><b>Place of Supply</b> <?=bk_e($buyerState?:'—')?></span></div></div><div class="tablewrap"><table class="bk-tax-invoice-table"><thead><tr><?php foreach($invoiceColumns as $col):?><th class="col-<?=bk_e($col)?>"><?=bk_e(['product'=>'Product / Description','sku'=>'SKU','barcode'=>'Barcode','hsn'=>'HSN / SAC','qty'=>'Qty','rate'=>'Rate','discount'=>'Discount','gst'=>'GST %','sgst'=>'SGST','cgst'=>'CGST','igst'=>'IGST','amount'=>'Amount'][$col]??$col)?></th><?php endforeach;?></tr></thead><tbody><?php foreach($items as $it):?><tr><?php foreach($invoiceColumns as $col):?><td class="col-<?=bk_e($col)?>"><?php switch($col){case 'product':echo '<strong>'.bk_e($it['product_name']).'</strong>';if(!empty($it['color'])||!empty($it['size']))echo '<small class="muted bk-product-variant">'.bk_e(trim(($it['color']??'').' '.($it['size']??''))).'</small>';break;case 'sku':echo bk_e($it['sku']??'');break;case 'barcode':echo bk_e($it['barcode']??'');break;case 'hsn':echo bk_e($it['hsn']??'');break;case 'qty':echo number_format((float)$it['qty'],0);break;case 'rate':echo '₹'.number_format((float)$it['sale_rate'],2);break;case 'discount':echo number_format((float)$it['discount_percent'],2).'%';break;case 'gst':echo number_format((float)$it['gst_percent'],2).'%';break;case 'sgst':echo '₹'.number_format((float)$it['sgst_amount'],2);break;case 'cgst':echo '₹'.number_format((float)$it['cgst_amount'],2);break;case 'igst':echo '₹'.number_format((float)$it['igst_amount'],2);break;case 'amount':echo '₹'.number_format((float)$it['line_total'],2);break;}?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div><div class="bk-invoice-bottom"><div class="bk-tax-summary"><h3>GST Summary</h3><div><span>Taxable Value</span><b>₹<?=number_format(array_sum(array_column($items,'taxable_amount')),2)?></b></div><?php if(!$isInterState):?><div><span>CGST</span><b>₹<?=number_format($taxBreakdown['cgst'],2)?></b></div><div><span>SGST</span><b>₹<?=number_format($taxBreakdown['sgst'],2)?></b></div><?php else:?><div><span>IGST</span><b>₹<?=number_format($taxBreakdown['igst'],2)?></b></div><?php endif;?><div><span>Total GST</span><b>₹<?=number_format((float)$sale['tax_total'],2)?></b></div></div><div class="totals bk-grand-total"><div><span>Subtotal</span><b>₹<?=number_format((float)$sale['subtotal'],2)?></b></div><div><span>Discount</span><b>₹<?=number_format((float)$sale['discount_total'],2)?></b></div><div><span>Grand Total</span><b>₹<?=number_format((float)$sale['grand_total'],2)?></b></div></div></div><p class="amount-words" style="margin:10px 0 4px;font-weight:700">Amount in Words: <?=bk_e(bk_sale_amount_words((float)$sale['grand_total']))?></p><p><?=nl2br(bk_e($sale['notes']))?></p><?php if(trim((string)($bkPrintSettings['terms_conditions']??''))!==''):?><div class="invoice-terms" style="margin-top:14px;font-size:10px;line-height:1.5"><b>Terms &amp; Conditions</b><div style="white-space:pre-line"><?=bk_e($bkPrintSettings['terms_conditions'])?></div></div><?php endif;?><div class="no-print" style="display:flex;gap:8px;justify-content:center;margin-top:20px"><button class="btn" onclick="window.print()">Print Invoice</button><a class="btn alt" href="/sale_return.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>&sale_id=<?=(int)$sale['id']?>">Sale Exchange</a><a class="btn alt" href="/sale_invoices.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>">Back</a></div></section><?php else:?><section class="panel no-print"><form method="get" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><input type="hidden" name="business_id" value="<?=$businessId?>"><input type="hidden" name="branch_id" value="<?=$branchId?>"><input name="q" value="<?=bk_e($search)?>" placeholder="Search invoice no., customer or mobile" style="flex:1;min-width:190px;padding:9px;border:1px solid #d6dfd7;border-radius:4px"><label class="muted">From <input type="date" name="date_from" value="<?=bk_e($dateFrom)?>" style="padding:8px;border:1px solid #d6dfd7;border-radius:4px"></label><label class="muted">To <input type="date" name="date_to" value="<?=bk_e($dateTo)?>" style="padding:8px;border:1px solid #d6dfd7;border-radius:4px"></label><select name="payment_mode" style="padding:9px;border:1px solid #d6dfd7;border-radius:4px;background:#fff"><option value="">All Payment Modes</option><?php foreach(['Cash','UPI','Card','Bank','Credit','Mixed'] as $mode):?><option value="<?=bk_e($mode)?>" <?=$paymentFilter===$mode?'selected':''?>><?=bk_e($mode)?></option><?php endforeach;?></select><select name="billed_by_staff_id" aria-label="Billed By Staff" style="padding:9px;border:1px solid #d6dfd7;border-radius:4px;background:#fff"><option value="">All Billed By Staff</option><option value="0" <?=$billedByFilter==='0'?'selected':''?>>Owner / Admin</option><?php foreach($staffOptions as $staff):?><option value="<?=(int)$staff['id']?>" <?=$billedByFilter===(string)$staff['id']?'selected':''?>><?=bk_e($staff['staff_name'])?><?=($staff['status']??'')==='Inactive'?' (Inactive)':''?></option><?php endforeach;?></select><select name="sold_by_staff_id" aria-label="Sold By Staff" style="padding:9px;border:1px solid #d6dfd7;border-radius:4px;background:#fff"><option value="">All Sold By Staff</option><option value="0" <?=$soldByFilter==='0'?'selected':''?>>Owner / Admin</option><?php foreach($staffOptions as $staff):?><option value="<?=(int)$staff['id']?>" <?=$soldByFilter===(string)$staff['id']?'selected':''?>><?=bk_e($staff['staff_name'])?><?=($staff['status']??'')==='Inactive'?' (Inactive)':''?></option><?php endforeach;?></select><button class="btn" type="submit"><i class="bi bi-search"></i> Filter</button><a class="btn alt" href="/sale_invoices.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>">Reset</a></form></section><section class="invoice-register-cards"><?php foreach($rows as $x):?><article class="sale-register-card"><div class="sale-card-top"><div><span class="sale-card-label">INVOICE</span><strong class="sale-card-invoice"><?=bk_e($x['invoice_no'])?></strong></div><span class="sale-card-payment"><?=bk_e($x['payment_mode']??'Cash')?></span></div><div class="sale-card-customer"><div><span class="sale-card-label">CUSTOMER</span><strong><?=bk_e($x['customer_name']?:'Cash Customer')?></strong></div><div><span class="sale-card-label">PHONE</span><strong><?=bk_e($x['customer_phone']?:'—')?></strong></div><div><span class="sale-card-label">DATE</span><strong><?=bk_e(!empty($x['invoice_date'])?date('d/m/Y',strtotime((string)$x['invoice_date'])):'—')?></strong></div></div><div class="sale-card-staff"><div><span class="sale-card-label">BILLED BY</span><strong><?=bk_e($x['billed_by_staff_name']??'Owner / Admin')?></strong></div><div><span class="sale-card-label">SOLD BY</span><strong><?=bk_e($x['sold_by_staff_names']??'Owner / Admin')?></strong></div></div><div class="sale-card-amounts"><div><span>Subtotal</span><strong>₹<?=number_format((float)$x['subtotal'],2)?></strong></div><div><span>Discount</span><strong>₹<?=number_format((float)$x['discount_total'],2)?></strong></div><div><span>GST</span><strong>₹<?=number_format((float)$x['tax_total'],2)?></strong></div><div class="sale-card-grand"><span>Grand Total</span><strong>₹<?=number_format((float)$x['grand_total'],2)?></strong></div></div><div class="sale-card-actions"><a class="btn" href="/sale_invoices.php?business_id=<?=$businessId?>&branch_id=<?=$branchId?>&view=<?=(int)$x['id']?>"><i class="bi bi-eye"></i> View / Print</a></div></article><?php endforeach;?><?php if(!$rows):?><div class="sale-register-empty"><i class="bi bi-receipt"></i><strong>No sale invoices yet.</strong><span>Invoices will appear here after a sale is saved.</span></div><?php endif;?></section><?php endif;?></main>  <script src="/assets/js/mobile-cards.js?v=1" defer></script><script><?php if($sale && (($_GET['autoprint']??'')==='1')):?>try{localStorage.removeItem('bkSalesCart_u<?=$uid?>_b<?=$businessId?>_br<?=$branchId?>');}catch(e){}window.addEventListener('load',function(){setTimeout(function(){window.print();},450);});<?php endif;?></script>
</body></html>