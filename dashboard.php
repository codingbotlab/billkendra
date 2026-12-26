<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

// Dashboard shortcuts must always reflect the latest Super Admin tile settings.
if (!headers_sent()) { header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0'); header('Pragma: no-cache'); }

$user = bk_require_login();
$uid = (int)$user['id'];
require_once __DIR__ . '/includes/subscriptions.php';
require_once __DIR__ . '/includes/support.php';
bk_subscription_schema(bk_db());
bk_support_schema(bk_db());
$currentSubscription=bk_subscription_current(bk_db(),$uid);
$currentPlanName=(string)($currentSubscription['plan_name']??'Free');
$currentPlanDescription=(string)($currentSubscription['plan_description']??'');
$currentPlanMonthlyPrice=(int)($currentSubscription['monthly_price_paise']??0);
$planLimitText=static fn($value)=>((int)$value===0?'Unlimited':number_format((int)$value));
$currentPlanFeatures=json_decode((string)($currentSubscription['features_json']??'[]'),true);
if(!is_array($currentPlanFeatures))$currentPlanFeatures=[];

$stmt = bk_db()->prepare('SELECT * FROM bk_businesses WHERE user_id=? ORDER BY id');
$stmt->bind_param('i', $uid); $stmt->execute(); $businessRows=$stmt->get_result(); $businesses=[];
while($row=$businessRows->fetch_assoc()) $businesses[]=$row;
$stmt->close();
if (bk_is_staff_session() && !bk_staff_is_admin()) {
    $allowedBusinessId=(int)($_SESSION['staff_session']['business_id']??0);
    $businesses=array_values(array_filter($businesses,static fn(array $row): bool => (int)$row['id']===$allowedBusinessId));
}
if (!$businesses) bk_redirect('/onboarding.php');
if (is_array($_SESSION['bk_pending_checkout'] ?? null)) {
    $pending=$_SESSION['bk_pending_checkout'];unset($_SESSION['bk_pending_checkout']);
    $pendingPlan=(string)($pending['plan']??'pro');$pendingPeriod=(string)($pending['period']??'monthly');
    if(preg_match('/^[a-z0-9_-]{2,30}$/',$pendingPlan) && in_array($pendingPeriod,['monthly','half_yearly','yearly'],true))
        bk_redirect('/checkout.php?plan='.rawurlencode($pendingPlan).'&period='.rawurlencode($pendingPeriod));
}
$businessId=(int)($_GET['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);
$business=null; foreach($businesses as $row){if((int)$row['id']===$businessId){$business=$row;break;}}
if(!$business){$business=$businesses[0];$businessId=(int)$business['id'];}
$_SESSION['bk_business_id']=$businessId;
$branchStmt=bk_db()->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY id');
$branchStmt->bind_param('ii',$uid,$businessId);$branchStmt->execute();$branchRows=$branchStmt->get_result();$branches=[];
while($row=$branchRows->fetch_assoc())$branches[]=$row;$branchStmt->close();
if (bk_is_staff_session() && !bk_staff_is_admin()) {
    $allowedBranchId=(int)($_SESSION['staff_session']['branch_id']??0);
    $branches=array_values(array_filter($branches,static fn(array $row): bool => (int)$row['id']===$allowedBranchId));
}
$branchId=(int)($_GET['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));
$branchValid=false;foreach($branches as $row){if((int)$row['id']===$branchId){$branchValid=true;break;}}
if(!$branchValid)$branchId=(int)($branches[0]['id']??0);
$_SESSION['bk_branch_id']=$branchId;
$branchName='';foreach($branches as $row){if((int)$row['id']===$branchId)$branchName=$row['branch_name'];}

$name = trim((string)($user['name'] ?? ''));
$businessName = (string)($business['business_name'] ?? 'My Business');
$initials = strtoupper(substr($name !== '' ? $name : 'B', 0, 1));
$today = date('d M Y');
$db = bk_db();
$scope = [$uid, $businessId, $branchId];
$hasTable = static function(string $table) use ($db): bool {
    $safe = $db->real_escape_string($table);
    $r = $db->query("SHOW TABLES LIKE '{$safe}'");
    return $r instanceof mysqli_result && $r->num_rows > 0;
};
$runScalar = static function(string $sql, string $types, array $params) use ($db): float {
    $st = $db->prepare($sql);
    if (!$st) return 0;
    if ($types !== '') $st->bind_param($types, ...$params);
    if (!$st->execute()) { $st->close(); return 0; }
    $row = $st->get_result()->fetch_row();
    $st->close();
    return (float)($row[0] ?? 0);
};
$todaySales = $hasTable('bk_sales') ? $runScalar('SELECT COALESCE(SUM(grand_total),0) FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND invoice_date=CURDATE()', 'iii', $scope) : 0;
$todayPurchase = $hasTable('bk_purchases') ? $runScalar('SELECT COALESCE(SUM(grand_total),0) FROM bk_purchases WHERE user_id=? AND business_id=? AND branch_id=? AND invoice_date=CURDATE()', 'iii', $scope) : 0;
$monthSales = $hasTable('bk_sales') ? $runScalar('SELECT COALESCE(SUM(grand_total),0) FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND invoice_date>=DATE_FORMAT(CURDATE(),"%Y-%m-01") AND invoice_date<=CURDATE()', 'iii', $scope) : 0;
$monthPurchase = $hasTable('bk_purchases') ? $runScalar('SELECT COALESCE(SUM(grand_total),0) FROM bk_purchases WHERE user_id=? AND business_id=? AND branch_id=? AND invoice_date>=DATE_FORMAT(CURDATE(),"%Y-%m-01") AND invoice_date<=CURDATE()', 'iii', $scope) : 0;
$salesBillsToday = $hasTable('bk_sales') ? (int)$runScalar('SELECT COUNT(*) FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND invoice_date=CURDATE()', 'iii', $scope) : 0;
$purchaseBillsToday = $hasTable('bk_purchases') ? (int)$runScalar('SELECT COUNT(*) FROM bk_purchases WHERE user_id=? AND business_id=? AND branch_id=? AND invoice_date=CURDATE()', 'iii', $scope) : 0;
$customerCount = 0;
if ($hasTable('bk_customers') && $hasTable('bk_sales')) {
    $customerCount = (int)$runScalar("SELECT COUNT(*) FROM (SELECT LOWER(TRIM(customer_name)) customer_key,COALESCE(TRIM(phone),'') phone_key FROM bk_customers WHERE user_id=? AND business_id=? AND branch_id=? UNION SELECT LOWER(TRIM(customer_name)),COALESCE(TRIM(customer_phone),'') FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND COALESCE(customer_name,'')<>'') customers_union", 'iiiiii', [$uid,$businessId,$branchId,$uid,$businessId,$branchId]);
} elseif ($hasTable('bk_customers')) {
    $customerCount = (int)$runScalar('SELECT COUNT(*) FROM bk_customers WHERE user_id=? AND business_id=? AND branch_id=?', 'iii', $scope);
} elseif ($hasTable('bk_sales')) {
    $customerCount = (int)$runScalar("SELECT COUNT(*) FROM (SELECT DISTINCT LOWER(TRIM(customer_name)),COALESCE(TRIM(customer_phone),'') FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND COALESCE(customer_name,'')<>'') pos_customers", 'iii', $scope);
}
$productCount = $hasTable('bk_purchase_items') && $hasTable('bk_purchases') ? (int)$runScalar('SELECT COUNT(DISTINCT CONCAT(LOWER(TRIM(i.product_name)), "|", COALESCE(i.sku,""))) FROM bk_purchase_items i JOIN bk_purchases p ON p.id=i.purchase_id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=?', 'iii', $scope) : 0;
$recent = [];
if ($hasTable('bk_sales')) {
    $st = $db->prepare("SELECT invoice_no AS ref_no, invoice_date AS entry_date, COALESCE(NULLIF(customer_name,''),'Cash Customer') AS party, grand_total AS amount, 'Sale' AS entry_type FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? ORDER BY invoice_date DESC,id DESC LIMIT 8");
    if ($st) { $st->bind_param('iii', ...$scope); if ($st->execute()) { $rr=$st->get_result(); while($x=$rr->fetch_assoc()) $recent[]=$x; } $st->close(); }
}
if ($hasTable('bk_purchases')) {
    $st = $db->prepare("SELECT p.invoice_no AS ref_no,p.invoice_date AS entry_date,s.supplier_name AS party,p.grand_total AS amount,'Purchase' AS entry_type FROM bk_purchases p LEFT JOIN bk_suppliers s ON s.id=p.supplier_id WHERE p.user_id=? AND p.business_id=? AND p.branch_id=? ORDER BY p.invoice_date DESC,p.id DESC LIMIT 8");
    if ($st) { $st->bind_param('iii', ...$scope); if ($st->execute()) { $rr=$st->get_result(); while($x=$rr->fetch_assoc()) $recent[]=$x; } $st->close(); }
}
usort($recent, static fn($a,$b) => strcmp((string)$b['entry_date'], (string)$a['entry_date']));
$recent = array_slice($recent, 0, 8);
$weekSales = array_fill(0, 7, 0.0);
if ($hasTable('bk_sales')) {
    $st = $db->prepare('SELECT invoice_date,COALESCE(SUM(grand_total),0) total FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND invoice_date>=DATE_SUB(CURDATE(),INTERVAL 6 DAY) AND invoice_date<=CURDATE() GROUP BY invoice_date');
    if ($st) { $st->bind_param('iii', ...$scope); if ($st->execute()) { $rr=$st->get_result(); while($x=$rr->fetch_assoc()) { $idx=(int)((strtotime($x['invoice_date'])-strtotime(date('Y-m-d',strtotime('-6 days'))))/86400); if($idx>=0&&$idx<7)$weekSales[$idx]=(float)$x['total']; } } $st->close(); }
}
$weekMax = max($weekSales) ?: 1;
$monthSalesBills = $hasTable('bk_sales') ? (int)$runScalar('SELECT COUNT(*) FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND invoice_date>=DATE_FORMAT(CURDATE(),"%Y-%m-01") AND invoice_date<=CURDATE()', 'iii', $scope) : 0;
$monthPurchaseBills = $hasTable('bk_purchases') ? (int)$runScalar('SELECT COUNT(*) FROM bk_purchases WHERE user_id=? AND business_id=? AND branch_id=? AND invoice_date>=DATE_FORMAT(CURDATE(),"%Y-%m-01") AND invoice_date<=CURDATE()', 'iii', $scope) : 0;
$yesterdaySales = $hasTable('bk_sales') ? $runScalar('SELECT COALESCE(SUM(grand_total),0) FROM bk_sales WHERE user_id=? AND business_id=? AND branch_id=? AND invoice_date=DATE_SUB(CURDATE(),INTERVAL 1 DAY)', 'iii', $scope) : 0;
$todayVsYesterday = $yesterdaySales > 0 ? (($todaySales - $yesterdaySales) / $yesterdaySales) * 100 : null;
$monthSalesPurchaseGap = $monthSales - $monthPurchase;

$weekSalesTotal = array_sum($weekSales);
$averageBillToday = $salesBillsToday > 0 ? $todaySales / $salesBillsToday : 0;
$weekSalesDays = count(array_filter($weekSales, static fn($v): bool => $v > 0));

// Global dashboard tiles: visibility can be changed only from Super Admin.
$db->query("CREATE TABLE IF NOT EXISTS bk_app_tile_settings (tile_key VARCHAR(60) NOT NULL PRIMARY KEY,is_enabled TINYINT(1) NOT NULL DEFAULT 1,updated_by BIGINT UNSIGNED DEFAULT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$tileCatalog=[
 'sale_pos'=>['Sale POS','Create customer bill','calculator','/sales.php'],
 'exchange_pos'=>['Exchange POS','Process sale exchange','arrow-left-right','/sale_return.php'],
 'new_purchase'=>['New Purchase','Add supplier invoice','cart-plus','/purchase.php?add=1'],
 'sale_register'=>['Sale Register','View sales invoices','receipt','/sale_invoices.php'],
 'products'=>['Products & Stock','Product master and stock','boxes','/products.php'],
 'customers'=>['Customer Master','Manage customers','people','/customers.php'],
 'businesses'=>['Business Master','Manage businesses','building','/businesses.php'],
 'branches'=>['Branch Master','Manage business branches','diagram-3','/branches.php'],
 'suppliers'=>['Supplier Master','Manage suppliers','truck','/suppliers.php'],
 'purchase_register'=>['Purchase Register','View purchase invoices','journal-text','/purchase.php'],
 'purchase_return_invoice'=>['Purchase Return Invoice','Create supplier return','reply','/purchase_return.php?add=1'],
 'purchase_return_products'=>['Purchase Return Products','Return individual products','box-arrow-up','/purchase_return_products.php'],
 'purchase_return_register'=>['Purchase Return Register','View purchase returns','journal-minus','/purchase_return.php'],
 'purchase_report'=>['Purchase Report','Purchase summary and GST','bar-chart','/reports.php?type=purchase'],
 'sales_report'=>['Sales Report','Sales summary and GST','graph-up','/reports.php?type=sales'],
 'purchase_return_report'=>['Purchase Return Report','Purchase return summary','clipboard2-data','/reports.php?type=purchase-returns'],
 'sale_return'=>['Sale Return','Record customer return','arrow-return-left','/sale_return.php'],
 'sale_exchanges'=>['Sale Exchanges','View exchange records','arrow-left-right','/sale_exchanges.php'],
 'exchange_report'=>['Exchange Report','Exchange summary','clipboard-data','/reports.php?type=exchanges'],
 'expenses_add'=>['Add Expense','Record a new expense','cash-coin','/expenses.php?add=1'],
 'expenses'=>['Expense Register','View expenses','wallet2','/expenses.php'],
 'expense_categories'=>['Expense Categories','Manage expense heads','tags','/expense-categories.php'],
 'expense_report'=>['Expense Report','Expense summary','pie-chart','/reports.php?type=expenses'],
 'inventory'=>['Inventory Summary','Current stock overview','boxes','/inventory.php?view=summary'],
 'stock_audit'=>['Stock Verification','Verify physical stock','clipboard-check','/stock-audit.php'],
 'barcode_qr'=>['Barcode & QR','Print product codes','upc-scan','/barcode-qr.php'],
 'barcode_settings'=>['Barcode Settings','Configure barcode labels','sliders','/barcode-settings.php'],
 'customer_ledger'=>['Customer Ledger','Customer account statements','person-lines-fill','/reports.php?type=customer-ledger'],
 'supplier_ledger'=>['Supplier Ledger','Supplier account statements','truck-flatbed','/reports.php?type=supplier-ledger'],
 'party_report'=>['Party Report','Customer and supplier summary','people','/reports.php?type=parties'],
 'staff'=>['Staff Master','Manage staff members','person-badge','/staff.php'],
 'staff_attendance'=>['Staff Attendance','Attendance register','calendar-check','/staff_management.php?tab=attendance'],
 'staff_leave'=>['Staff Leave','Manage staff leave','calendar2-week','/staff_management.php?tab=leave'],
 'staff_advance'=>['Staff Advance','Staff advance records','cash-stack','/staff_management.php?tab=advance'],
 'staff_salary'=>['Staff Salary','Salary records','currency-rupee','/staff_management.php?tab=salary'],
 'staff_access'=>['Staff Access','Staff permissions','shield-lock','/staff_management.php?tab=access'],
 'gst_report'=>['GST Report','GST summary and details','file-earmark-spreadsheet','/reports.php?type=gst'],
 'themes'=>['Appearance & Themes','Change app appearance','palette','/themes.php'],
 'print_settings'=>['Print Settings','Configure invoice printing','printer','/print-settings.php'],
 'subscription'=>['Subscription','Plan and billing details','credit-card','/subscription.php'],
 'devices'=>['My Devices','Manage signed-in devices','laptop','/devices.php'],
 'help_assistant'=>['Help Assistant','Get help using BillKendra','question-circle','/help-assistant.php'],
 'new_ticket'=>['New Support Ticket','Contact BillKendra support','chat-square-text','/new-ticket.php'],
 'my_requests'=>['My Requests','Track support requests','inbox','/my-requests.php'],
 'feedback'=>['Feedback','Share app feedback','chat-left-dots','/feedback.php'],
 'user_manual'=>['User Manual','Read app instructions','book','/user-manual.php'],
 'about'=>['About BillKendra','App information','info-circle','/about.php']
];
foreach($tileCatalog as $tileKey=>$tile){$st=$db->prepare("INSERT IGNORE INTO bk_app_tile_settings (tile_key,is_enabled) VALUES (?,1)");if($st){$st->bind_param('s',$tileKey);$st->execute();$st->close();}}
$enabledTiles=[];$tileResult=$db->query("SELECT tile_key,is_enabled FROM bk_app_tile_settings");if($tileResult){while($tileRow=$tileResult->fetch_assoc())$enabledTiles[(string)$tileRow['tile_key']]=(int)$tileRow['is_enabled'];}

?>
<!doctype html>
<html lang="en">
<head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard | BillKendra</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root{--navy:#172b25;--green:#176b4b;--green2:#eaf4ed;--ink:#202b25;--muted:#78847d;--line:#e3e9e4;--bg:#f3f6f3;--white:#fff}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:13px Inter,system-ui,-apple-system,Segoe UI,sans-serif}
a{color:inherit;text-decoration:none}.appbar{height:58px;background:var(--navy);color:#fff;display:flex;align-items:center;padding:0 22px;gap:26px;box-shadow:0 2px 7px #12251d22}
.logo{font-size:19px;font-weight:800;letter-spacing:-.6px;white-space:nowrap}.logo b{color:#b7e47d}.company{font-size:12px;color:#d5e1d9;border-left:1px solid #ffffff2b;padding-left:22px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.switcher{display:flex;gap:6px;align-items:center}.switcher select{max-width:170px;background:#243b32;color:#fff;border:1px solid #587064;border-radius:4px;padding:6px;font-size:11px}
.bar-right{margin-left:auto;display:flex;align-items:center;gap:17px}.date{color:#d5e1d9;font-size:12px}.user-menu{display:flex;align-items:center;gap:9px;color:#fff;font-weight:600}.avatar{width:30px;height:30px;border-radius:50%;background:#d5edbd;color:#254b35;display:grid;place-items:center;font-weight:800}
.menubar{min-height:43px;height:auto;background:#fff;border-bottom:1px solid var(--line);display:flex;align-items:stretch;align-content:flex-start;flex-wrap:wrap;padding:0 20px;gap:3px;overflow:visible;white-space:normal}.menu{min-height:43px;flex:0 0 auto}
.menu{display:flex;align-items:center;gap:8px;padding:0 15px;color:#536158;font-weight:600;border-bottom:2px solid transparent}.menu i{font-size:14px}.menu.active{color:var(--green);border-bottom-color:var(--green);background:#f8fbf8}.menu.disabled{color:#a4ada7;cursor:default}
.menu-group{position:relative;display:flex;align-items:stretch}.menu-parent{cursor:pointer}.menu-parent .bi-chevron-down{font-size:10px;margin-left:2px}.submenu{display:none;position:absolute;z-index:50;top:100%;left:0;min-width:175px;background:#fff;border:1px solid var(--line);border-radius:0 0 6px 6px;box-shadow:0 8px 20px #14251b20;padding:5px}.menu-group:hover .submenu,.menu-group:focus-within .submenu{display:block}.submenu a{display:flex;align-items:center;gap:9px;padding:10px 12px;color:#536158;font-size:12px;font-weight:600;border-radius:4px;white-space:nowrap}.submenu a:hover{background:#eef5ef;color:var(--green)}
.page{width:100%;max-width:none;margin:0;padding:25px 28px 38px}.heading{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:21px}.heading h1{font-size:25px;letter-spacing:-.8px;margin:5px 0 6px;font-weight:800}.eyebrow{font-size:9px;letter-spacing:1.4px;font-weight:800;color:var(--green);display:flex;align-items:center;gap:6px}.heading-meta{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.branch-chip{display:flex;align-items:center;gap:7px;background:#eaf4ed;color:#236344;border:1px solid #d6e8d9;border-radius:6px;padding:9px 12px;font-size:11px;font-weight:700}.sub{color:var(--muted);font-size:12px}.period{display:flex;align-items:center;gap:8px;background:#fff;border:1px solid var(--line);border-radius:6px;padding:9px 12px;color:#526057;font-size:12px}
.stats{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:11px}.stat{position:relative;background:#fff;border:1px solid var(--line);border-radius:7px;padding:14px 13px;min-height:106px;box-shadow:0 2px 8px #19332608;transition:transform .15s ease,box-shadow .15s ease}.stat:hover{transform:translateY(-2px);box-shadow:0 7px 18px #19332612}.stat-sales{border-left:3px solid #268354}.stat-purchase{border-left:3px solid #d49a42}.stat-top{display:flex;align-items:center;justify-content:space-between;color:#718078;font-size:11px;font-weight:600}.stat-icon{width:29px;height:29px;border-radius:7px;background:#eef5ef;color:var(--green);display:grid;place-items:center;font-size:15px}.stat-value{font-size:22px;font-weight:800;letter-spacing:-.6px;margin-top:12px}.stat-note{font-size:10px;color:#9aa49d;margin-top:3px}
.content-grid{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(320px,.85fr);gap:14px;margin-top:14px}.panel{background:#fff;border:1px solid var(--line);border-radius:7px;padding:16px;box-shadow:0 2px 8px #19332607}.panel-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px}.panel h2{font-size:13px;margin:0;font-weight:800}.panel-sub{font-size:11px;color:var(--muted);margin-top:4px}.soft-link{color:var(--green);font-size:11px;font-weight:700}
.week-chart{height:190px;display:flex;align-items:stretch;gap:12px;padding:10px 8px 0;border-bottom:1px solid #edf1ed}.week-col{flex:1;min-width:0;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;gap:6px}.week-value{height:15px;font-size:9px;color:#7c8980;white-space:nowrap}.week-track{height:130px;width:min(34px,70%);background:#f1f5f1;border-radius:5px 5px 0 0;display:flex;align-items:flex-end;overflow:hidden}.week-bar{width:100%;min-height:3px;background:#36845c;border-radius:5px 5px 0 0}.week-day{font-size:10px;color:#78847d;padding-bottom:8px}.chart-foot{font-size:10px;color:#98a39b;margin-top:9px}.recent-table{width:100%;border-collapse:collapse;font-size:11px}.recent-table th{text-align:left;color:#859188;font-weight:700;background:#fafcf9;padding:9px 7px;white-space:nowrap}.recent-table td{padding:10px 7px;border-top:1px solid #edf1ed;white-space:nowrap}.tx-type{font-size:10px;font-weight:700;padding:4px 7px;border-radius:4px}.tx-type.sale{background:#eaf5ed;color:#23734a}.tx-type.purchase{background:#fff4e6;color:#a7651b}.tablewrap{width:100%;overflow:auto}.pulse-strip{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:13px}.pulse-strip>div{background:#f7faf7;border:1px solid #e8eee8;border-radius:6px;padding:9px 10px;min-width:0}.pulse-strip span{display:block;color:#849087;font-size:10px;margin-bottom:5px}.pulse-strip strong{display:block;color:#263b2e;font-size:13px;font-weight:800;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}..chart-empty{height:190px;border:1px dashed #dbe4dc;border-radius:6px;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;color:#87938b;gap:7px}.chart-empty i{font-size:25px;color:#9bb7a2}.chart-empty strong{color:#536158;font-size:12px}.chart-empty span{font-size:11px}
.actions{display:grid;grid-template-columns:1fr 1fr;gap:9px}.action{border:1px solid var(--line);border-radius:7px;padding:12px 10px;display:flex;align-items:center;gap:9px;color:#59675e;background:#fff}.action .ico{width:30px;height:30px;border-radius:6px;background:#edf5ee;color:var(--green);display:grid;place-items:center;font-size:15px}.action strong{display:block;font-size:11px;color:#34443a}.action small{font-size:10px;color:#929d95}.action:hover{border-color:#9fc4a9;background:#fbfefb;transform:translateY(-1px)}.action{transition:.15s ease}

.business-pulse{margin-top:14px;background:#fff;border:1px solid var(--line);border-radius:7px;padding:16px;box-shadow:0 2px 8px #19332607}.pulse-title{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:13px}.pulse-title h2{font-size:14px;margin:6px 0 3px}.pulse-title p{font-size:11px;color:var(--muted);margin:0}.pulse-live{font-size:10px;color:#42805a;background:#edf6ef;border-radius:20px;padding:6px 9px;white-space:nowrap}.pulse-live i{font-size:7px;margin-right:4px}.pulse-metrics{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:9px}.pulse-metric{min-width:0;padding:12px;border:1px solid #e8eee8;background:#fbfcfb;border-radius:6px}.pulse-metric span{display:block;font-size:10px;color:#78847d;min-height:26px}.pulse-metric strong{display:block;font-size:17px;font-weight:800;color:#263b2e;overflow-wrap:anywhere;margin:5px 0}.pulse-metric small{display:block;font-size:9px;color:#929d95;line-height:1.4}.pulse-metric .positive{color:#24754a}.pulse-metric .negative{color:#b45c45}
.bottom-grid{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(300px,.85fr);gap:14px;margin-top:14px}.empty-row{padding:19px 4px;text-align:center;color:#929d95;font-size:11px;border-top:1px solid #eef1ed}
.setup{margin-top:14px;background:#f4f9f3;border:1px solid #dcebdc;border-radius:8px;padding:14px 16px;display:flex;align-items:center;gap:12px}.setup i{font-size:20px;color:var(--green)}.setup strong{font-size:12px}.setup span{display:block;color:#718078;font-size:11px;margin-top:3px}
.footer{padding:19px 2px;color:#98a39b;font-size:10px;display:flex;justify-content:space-between}
@media(max-width:1250px){.stats{grid-template-columns:repeat(3,minmax(0,1fr))}}\n@media(max-width:1000px){.pulse-metrics{grid-template-columns:repeat(3,minmax(0,1fr))}.stats{grid-template-columns:repeat(2,minmax(0,1fr))}.content-grid,.bottom-grid{grid-template-columns:1fr}.company{display:none}}
@media(max-width:560px){.pulse-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.pulse-title{align-items:flex-start;flex-direction:column}.stats{grid-template-columns:repeat(2,minmax(0,1fr))}.appbar{height:auto;min-height:58px;padding:9px 13px;gap:10px;flex-wrap:wrap}.switcher{order:3;width:100%;padding-bottom:2px}.switcher select{flex:1;min-width:0;max-width:none}.bar-right{margin-left:auto}.heading{flex-direction:column}.heading-meta{width:100%}.branch-chip{flex:1}.bar-right{gap:9px}.date{display:none}.page{padding:19px 13px}.heading{align-items:flex-start}.heading h1{font-size:19px}.period{font-size:10px;padding:8px}.stats{gap:8px}.stat{padding:12px;min-height:96px}.stat-top{font-size:10px}.stat-note{font-size:9px}.stat-value{font-size:19px}.bottom-grid{grid-template-columns:1fr}.menubar{padding:0 7px}.menu{padding:0 11px;min-height:40px}.panel{padding:13px}.recent-table{min-width:560px}.pulse-strip{gap:5px}.pulse-strip>div{padding:8px 7px}.pulse-strip strong{font-size:11px}}
</style>
    <link rel="stylesheet" href="/assets/css/responsive.css?v=3">
</head>
<body>
<header class="appbar">
  <a class="logo" href="/dashboard.php"><b>B</b>illKendra</a>
  <div class="company"><i class="bi bi-building"></i>&nbsp; <?=bk_e($businessName)?></div>
  <form class="switcher" method="get"><label for="businessSelect" style="font-size:10px;color:#d5e1d9">Business</label><select id="businessSelect" name="business_id" aria-label="Select business" onchange="this.form.branch_id.value='';this.form.submit()"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select><label for="branchSelect" style="font-size:10px;color:#d5e1d9">Branch</label><select id="branchSelect" name="branch_id" aria-label="Select branch" onchange="this.form.submit()"><?php foreach($branches as $br):?><option value="<?=(int)$br['id']?>" <?=((int)$br['id']===$branchId?'selected':'')?>><?=bk_e($br['branch_name'])?></option><?php endforeach;?></select></form>
  <div class="bar-right">
    <span class="date"><i class="bi bi-calendar3"></i>&nbsp; <?=bk_e($today)?></span>
    <a class="user-menu" href="/logout.php" title="Logout"><span class="avatar"><?=bk_e($initials)?></span><span><?=bk_e($name ?: 'Account')?></span><i class="bi bi-box-arrow-right"></i></a>
  </div>
</header>
<?php require __DIR__.'/includes/main-nav.php'; ?>

<main class="page">
  <div class="heading">
    <div><div class="eyebrow"><i class="bi bi-speedometer2"></i> DASHBOARD</div><h1>Good <?=((int)date('G')<12?'morning':((int)date('G')<17?'afternoon':'evening'))?>, <?=bk_e($name ?: 'there')?>!</h1></div>
    <div class="heading-meta"><span class="period"><i class="bi bi-calendar3"></i> <?=bk_e($today)?></span><span class="branch-chip"><i class="bi bi-geo-alt"></i> <?=bk_e($branchName ?: 'No branch selected')?></span></div>
  </div>

  <section class="stats" aria-label="Business summary">
    <div class="stat stat-sales"><div class="stat-top"><span>Today's Sales</span><span class="stat-icon"><i class="bi bi-graph-up-arrow"></i></span></div><div class="stat-value">₹<?=number_format($todaySales,2)?></div><div class="stat-note">This month: ₹<?=number_format($monthSales,2)?></div></div>
    <div class="stat stat-purchase"><div class="stat-top"><span>Today's Purchase</span><span class="stat-icon"><i class="bi bi-cart3"></i></span></div><div class="stat-value">₹<?=number_format($todayPurchase,2)?></div><div class="stat-note">This month: ₹<?=number_format($monthPurchase,2)?></div></div>
    <div class="stat"><div class="stat-top"><span>Total Customers</span><span class="stat-icon"><i class="bi bi-people"></i></span></div><div class="stat-value"><?=number_format($customerCount)?></div><div class="stat-note">Selected branch</div></div>
    <div class="stat"><div class="stat-top"><span>Purchase Products</span><span class="stat-icon"><i class="bi bi-box-seam"></i></span></div><div class="stat-value"><?=number_format($productCount)?></div><div class="stat-note">Distinct product variants</div></div>
    <div class="stat"><div class="stat-top"><span>Sales Bills Today</span><span class="stat-icon"><i class="bi bi-receipt"></i></span></div><div class="stat-value"><?=number_format($salesBillsToday)?></div><div class="stat-note">Invoices created today</div></div>
    <div class="stat"><div class="stat-top"><span>Purchase Bills Today</span><span class="stat-icon"><i class="bi bi-file-earmark-plus"></i></span></div><div class="stat-value"><?=number_format($purchaseBillsToday)?></div><div class="stat-note">Invoices recorded today</div></div>
  </section>

  <section class="business-pulse">
    <div class="pulse-title"><div><h2>Business Overview</h2><p><?=date('F Y')?> · <?=bk_e($branchName ?: 'All branches')?></p></div><span class="pulse-live"><i class="bi bi-circle-fill"></i> Live summary</span></div>
    <div class="pulse-metrics">
      <div class="pulse-metric"><span>Month Sales</span><strong>₹<?=number_format($monthSales,2)?></strong><small><?=number_format($monthSalesBills)?> bills</small></div>
      <div class="pulse-metric"><span>Month Purchase</span><strong>₹<?=number_format($monthPurchase,2)?></strong><small><?=number_format($monthPurchaseBills)?> invoices</small></div>
      <div class="pulse-metric"><span>Sales − Purchase</span><strong class="<?=($monthSalesPurchaseGap>=0?'positive':'negative')?>">₹<?=number_format($monthSalesPurchaseGap,2)?></strong><small>Difference, not net profit</small></div>
      <div class="pulse-metric"><span>Average Bill Today</span><strong>₹<?=number_format($averageBillToday,2)?></strong><small><?=number_format($salesBillsToday)?> sales bills today</small></div>
      <div class="pulse-metric"><span>Last 7 Days Sales</span><strong>₹<?=number_format($weekSalesTotal,2)?></strong><small><?=number_format($weekSalesDays)?> active sales days</small></div>
    </div>
  </section>

  <section class="bottom-grid">
    <div class="panel">
      <div class="panel-head"><div><h2>Sales – Last 7 Days</h2><div class="panel-sub">Daily sales value</div></div><a class="soft-link" href="/reports.php?type=sales">Sales Report <i class="bi bi-arrow-up-right"></i></a></div>
      <div class="week-chart">
        <?php foreach($weekSales as $idx=>$value): $dayDate=date('Y-m-d',strtotime('-6 days +'.$idx.' days')); ?>
          <div class="week-col"><div class="week-value"><?=$value>0?'₹'.number_format($value,0):'—'?></div><div class="week-track"><div class="week-bar" style="height:<?=max(0,min(100,($value/$weekMax)*100))?>%"></div></div><div class="week-day"><?=date('D',strtotime($dayDate))?><br><?=date('d',strtotime($dayDate))?></div></div>
        <?php endforeach; ?>
      </div>
      <div class="chart-foot">Total: <strong>₹<?=number_format($weekSalesTotal,2)?></strong></div>
    </div>
    <div class="panel">
      <div class="panel-head"><div><h2>Quick Actions</h2><div class="panel-sub">Frequently used pages</div></div></div>
      <div class="actions">
        <a class="action" href="/sales.php"><span class="ico"><i class="bi bi-calculator"></i></span><span><strong>Sale POS</strong><small>New customer bill</small></span></a>
        <a class="action" href="/purchase.php?add=1"><span class="ico"><i class="bi bi-cart-plus"></i></span><span><strong>New Purchase</strong><small>Supplier invoice</small></span></a>
        <a class="action" href="/sale_invoices.php"><span class="ico"><i class="bi bi-receipt"></i></span><span><strong>Sale Register</strong><small>View invoices</small></span></a>
        <a class="action" href="/products.php"><span class="ico"><i class="bi bi-box-seam"></i></span><span><strong>Products & Stock</strong><small>Product master</small></span></a>
      </div>
    </div>
  </section>

  <section class="panel" style="margin-top:14px">
    <div class="panel-head"><div><h2>Recent Transactions</h2><div class="panel-sub">Latest sale and purchase entries</div></div><a class="soft-link" href="/sale_invoices.php">Sale Register <i class="bi bi-arrow-up-right"></i></a></div>
    <?php if($recent): ?>
      <div class="tablewrap"><table class="recent-table"><thead><tr><th>Type</th><th>Invoice No.</th><th>Date</th><th>Party</th><th style="text-align:right">Amount</th></tr></thead><tbody>
      <?php foreach($recent as $entry): ?><tr><td><span class="tx-type <?=strtolower($entry['entry_type'])?>"><?=bk_e($entry['entry_type'])?></span></td><td><strong><?=bk_e($entry['ref_no'])?></strong></td><td><?=bk_e(date('d M Y',strtotime((string)$entry['entry_date'])))?></td><td><?=bk_e($entry['party'])?></td><td style="text-align:right;font-weight:700">₹<?=number_format((float)$entry['amount'],2)?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    <?php else: ?><div class="empty-row">No transactions recorded yet.</div><?php endif; ?>
  </section>

  </div>
</div>
  <footer class="footer"><span>© <?=date('Y')?> BillKendra</span><span>Business management workspace · <?=bk_e($currentPlanName)?> plan</span></footer>
</main>
<script src="/includes/analytics.js" defer></script>
  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
  <script src="/assets/js/mobile-cards.js?v=1" defer></script>
</body>
</html>
