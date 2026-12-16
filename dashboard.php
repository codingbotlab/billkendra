<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = bk_require_login();
$uid = (int)$user['id'];

// Ensure the requested NAV Enterprises structure on the business selected by this user.
// Prefer an existing NAV Enterprises record; otherwise use this user's selected business,
// falling back to their first business. Never read or modify another user's records.
$db = bk_db();
$check = $db->prepare('SELECT id, business_name FROM bk_businesses WHERE user_id=? ORDER BY id');
$check->bind_param('i', $uid);
$check->execute();
$businessResult = $check->get_result();
$ownedBusinessIds = [];
$navBusinessId = 0;
while ($owned = $businessResult->fetch_assoc()) {
    $ownedId = (int)$owned['id'];
    $ownedBusinessIds[] = $ownedId;
    if (strcasecmp(trim((string)$owned['business_name']), 'NAV Enterprises') === 0) $navBusinessId = $ownedId;
}
$check->close();
$selectedBusinessId = (int)($_SESSION['bk_business_id'] ?? 0);
$targetBusinessId = $navBusinessId ?: (in_array($selectedBusinessId, $ownedBusinessIds, true) ? $selectedBusinessId : (int)($ownedBusinessIds[0] ?? 0));
if ($targetBusinessId > 0) {
    $db->begin_transaction();
    try {
        $rename = $db->prepare('UPDATE bk_businesses SET business_name=? WHERE id=? AND user_id=?');
        $targetBusinessName = 'NAV Enterprises';
        $rename->bind_param('sii', $targetBusinessName, $targetBusinessId, $uid);
        $rename->execute();
        $rename->close();

        $branchQuery = $db->prepare('SELECT id FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY id');
        $branchQuery->bind_param('ii', $uid, $targetBusinessId);
        $branchQuery->execute();
        $branchResult = $branchQuery->get_result();
        $branchIds = [];
        while ($branchRow = $branchResult->fetch_assoc()) $branchIds[] = (int)$branchRow['id'];
        $branchQuery->close();

        $wantedBranches = ['Pepe', 'Madam', 'Libas Store'];
        foreach ($wantedBranches as $index => $branchName) {
            if (isset($branchIds[$index])) {
                $updateBranch = $db->prepare('UPDATE bk_branches SET branch_name=? WHERE id=? AND user_id=? AND business_id=?');
                $updateBranch->bind_param('siii', $branchName, $branchIds[$index], $uid, $targetBusinessId);
                $updateBranch->execute();
                $updateBranch->close();
            } else {
                $addBranch = $db->prepare('INSERT INTO bk_branches (user_id,business_id,branch_name) VALUES (?,?,?)');
                $addBranch->bind_param('iis', $uid, $targetBusinessId, $branchName);
                $addBranch->execute();
                $addBranch->close();
            }
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        error_log('BillKendra NAV Enterprises setup failed: ' . $e->getMessage());
    }
}

$stmt = bk_db()->prepare('SELECT * FROM bk_businesses WHERE user_id=? ORDER BY id');
$stmt->bind_param('i', $uid); $stmt->execute(); $businessRows=$stmt->get_result(); $businesses=[];
while($row=$businessRows->fetch_assoc()) $businesses[]=$row;
$stmt->close();
if (!$businesses) bk_redirect('/onboarding.php');
$businessId=(int)($_GET['business_id']??$_SESSION['bk_business_id']??$businesses[0]['id']);
$business=null; foreach($businesses as $row){if((int)$row['id']===$businessId){$business=$row;break;}}
if(!$business){$business=$businesses[0];$businessId=(int)$business['id'];}
$_SESSION['bk_business_id']=$businessId;
$branchStmt=bk_db()->prepare('SELECT id,branch_name FROM bk_branches WHERE user_id=? AND business_id=? ORDER BY id');
$branchStmt->bind_param('ii',$uid,$businessId);$branchStmt->execute();$branchRows=$branchStmt->get_result();$branches=[];
while($row=$branchRows->fetch_assoc())$branches[]=$row;$branchStmt->close();
$branchId=(int)($_GET['branch_id']??$_SESSION['bk_branch_id']??($branches[0]['id']??0));
$branchValid=false;foreach($branches as $row){if((int)$row['id']===$branchId){$branchValid=true;break;}}
if(!$branchValid)$branchId=(int)($branches[0]['id']??0);
$_SESSION['bk_branch_id']=$branchId;
$branchName='';foreach($branches as $row){if((int)$row['id']===$branchId)$branchName=$row['branch_name'];}

$name = trim((string)($user['name'] ?? ''));
$businessName = (string)($business['business_name'] ?? 'My Business');
$initials = strtoupper(substr($name !== '' ? $name : 'B', 0, 1));
$today = date('d M Y');
?>
<!doctype html>
<html lang="en">
<head>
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
.menubar{height:43px;background:#fff;border-bottom:1px solid var(--line);display:flex;align-items:stretch;padding:0 20px;gap:3px;overflow-x:auto;white-space:nowrap}
.menu{display:flex;align-items:center;gap:8px;padding:0 15px;color:#536158;font-weight:600;border-bottom:2px solid transparent}.menu i{font-size:14px}.menu.active{color:var(--green);border-bottom-color:var(--green);background:#f8fbf8}.menu.disabled{color:#a4ada7;cursor:default}
.page{width:100%;max-width:none;margin:0;padding:25px 25px 38px}.heading{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:21px}.heading h1{font-size:22px;letter-spacing:-.6px;margin:0 0 6px;font-weight:800}.sub{color:var(--muted);font-size:12px}.period{display:flex;align-items:center;gap:8px;background:#fff;border:1px solid var(--line);border-radius:6px;padding:9px 12px;color:#526057;font-size:12px}
.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px}.stat{background:#fff;border:1px solid var(--line);border-radius:8px;padding:16px 17px;min-height:104px}.stat-top{display:flex;align-items:center;justify-content:space-between;color:#718078;font-size:11px;font-weight:600}.stat-icon{width:29px;height:29px;border-radius:7px;background:#eef5ef;color:var(--green);display:grid;place-items:center;font-size:15px}.stat-value{font-size:22px;font-weight:800;letter-spacing:-.6px;margin-top:12px}.stat-note{font-size:10px;color:#9aa49d;margin-top:3px}
.content-grid{display:grid;grid-template-columns:minmax(0,1.55fr) minmax(270px,.85fr);gap:14px;margin-top:15px}.panel{background:#fff;border:1px solid var(--line);border-radius:8px;padding:17px}.panel-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px}.panel h2{font-size:13px;margin:0;font-weight:800}.panel-sub{font-size:11px;color:var(--muted);margin-top:4px}.soft-link{color:var(--green);font-size:11px;font-weight:700}
.chart-empty{height:190px;border:1px dashed #dbe4dc;border-radius:6px;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;color:#87938b;gap:7px}.chart-empty i{font-size:25px;color:#9bb7a2}.chart-empty strong{color:#536158;font-size:12px}.chart-empty span{font-size:11px}
.actions{display:grid;grid-template-columns:1fr 1fr;gap:9px}.action{border:1px solid var(--line);border-radius:7px;padding:12px 10px;display:flex;align-items:center;gap:9px;color:#59675e;background:#fff}.action .ico{width:30px;height:30px;border-radius:6px;background:#edf5ee;color:var(--green);display:grid;place-items:center;font-size:15px}.action strong{display:block;font-size:11px;color:#34443a}.action small{font-size:10px;color:#929d95}.action:hover{border-color:#9fc4a9;background:#fbfefb}
.bottom-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-top:14px}.empty-row{padding:19px 4px;text-align:center;color:#929d95;font-size:11px;border-top:1px solid #eef1ed}
.setup{margin-top:14px;background:#f4f9f3;border:1px solid #dcebdc;border-radius:8px;padding:14px 16px;display:flex;align-items:center;gap:12px}.setup i{font-size:20px;color:var(--green)}.setup strong{font-size:12px}.setup span{display:block;color:#718078;font-size:11px;margin-top:3px}
.footer{padding:19px 2px;color:#98a39b;font-size:10px;display:flex;justify-content:space-between}
@media(max-width:900px){.stats{grid-template-columns:repeat(2,minmax(0,1fr))}.content-grid{grid-template-columns:1fr}.company{display:none}}
@media(max-width:560px){.appbar{padding:0 13px;gap:12px}.bar-right{gap:9px}.date{display:none}.page{padding:19px 13px}.heading{align-items:flex-start}.heading h1{font-size:19px}.period{font-size:10px;padding:8px}.stats{gap:8px}.stat{padding:12px;min-height:96px}.stat-value{font-size:19px}.bottom-grid{grid-template-columns:1fr}.menubar{padding:0 7px}.menu{padding:0 11px}}
</style>
</head>
<body>
<header class="appbar">
  <a class="logo" href="/dashboard.php"><b>B</b>illKendra</a>
  <div class="company"><i class="bi bi-building"></i>&nbsp; <?=bk_e($businessName)?></div>
  <form class="switcher" method="get"><select name="business_id" aria-label="Select business" onchange="this.form.submit()"><?php foreach($businesses as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$businessId?'selected':'')?>><?=bk_e($b['business_name'])?></option><?php endforeach;?></select><select name="branch_id" aria-label="Select branch" onchange="this.form.submit()"><?php foreach($branches as $br):?><option value="<?=(int)$br['id']?>" <?=((int)$br['id']===$branchId?'selected':'')?>><?=bk_e($br['branch_name'])?></option><?php endforeach;?></select></form>
  <div class="bar-right">
    <span class="date"><i class="bi bi-calendar3"></i>&nbsp; <?=bk_e($today)?></span>
    <a class="user-menu" href="/logout.php" title="Logout"><span class="avatar"><?=bk_e($initials)?></span><span><?=bk_e($name ?: 'Account')?></span><i class="bi bi-box-arrow-right"></i></a>
  </div>
</header>
<nav class="menubar" aria-label="Main menu">
  <a class="menu active" href="/dashboard.php"><i class="bi bi-grid-1x2"></i> Dashboard</a>
  <a class="menu" href="/businesses.php"><i class="bi bi-building"></i> Businesses</a>
  <a class="menu" href="/branches.php?business_id=<?=$businessId?>"><i class="bi bi-diagram-3"></i> Branches</a>
  <span class="menu disabled" title="Module is not available yet"><i class="bi bi-receipt"></i> Sales</span>
  <span class="menu disabled" title="Module is not available yet"><i class="bi bi-bag"></i> Purchase</span>
  <span class="menu disabled" title="Module is not available yet"><i class="bi bi-box-seam"></i> Products</span>
  <span class="menu disabled" title="Module is not available yet"><i class="bi bi-people"></i> Parties</span>
  <span class="menu disabled" title="Module is not available yet"><i class="bi bi-cash-coin"></i> Expenses</span>
  <span class="menu disabled" title="Module is not available yet"><i class="bi bi-bar-chart"></i> Reports</span>
  <span class="menu disabled" title="Module is not available yet"><i class="bi bi-gear"></i> Settings</span>
</nav>
<main class="page">
  <div class="heading">
    <div><h1>Business Overview</h1><div class="sub">Welcome back, <?=bk_e($name ?: 'there')?>. Here is your business at a glance.</div></div>
    <div class="period"><i class="bi bi-calendar-week"></i> Today <i class="bi bi-chevron-down"></i></div>
  </div>

  <section class="stats" aria-label="Business summary">
    <div class="stat"><div class="stat-top"><span>Today's Sales</span><span class="stat-icon"><i class="bi bi-graph-up-arrow"></i></span></div><div class="stat-value">₹0.00</div><div class="stat-note">Sales module not connected yet</div></div>
    <div class="stat"><div class="stat-top"><span>Today's Purchase</span><span class="stat-icon"><i class="bi bi-cart3"></i></span></div><div class="stat-value">₹0.00</div><div class="stat-note">Purchase module not connected yet</div></div>
    <div class="stat"><div class="stat-top"><span>Total Customers</span><span class="stat-icon"><i class="bi bi-people"></i></span></div><div class="stat-value">—</div><div class="stat-note">Customer records will appear here</div></div>
    <div class="stat"><div class="stat-top"><span>Total Products</span><span class="stat-icon"><i class="bi bi-box-seam"></i></span></div><div class="stat-value">—</div><div class="stat-note">Inventory records will appear here</div></div>
  </section>

  <div class="content-grid">
    <section class="panel">
      <div class="panel-head"><div><h2>Sales Overview</h2><div class="panel-sub">Daily business performance</div></div><span class="soft-link">This week</span></div>
      <div class="chart-empty"><i class="bi bi-bar-chart-line"></i><strong>Your sales chart will appear here</strong><span>Once billing is enabled, daily sales will be displayed in this section.</span></div>
    </section>
    <section class="panel">
      <div class="panel-head"><div><h2>Quick Actions</h2><div class="panel-sub">Common tasks in your workspace</div></div></div>
      <div class="actions">
        <div class="action"><span class="ico"><i class="bi bi-receipt"></i></span><span><strong>Create Sale</strong><small>Billing module</small></span></div>
        <div class="action"><span class="ico"><i class="bi bi-cart-plus"></i></span><span><strong>Add Purchase</strong><small>Purchase module</small></span></div>
        <div class="action"><span class="ico"><i class="bi bi-box2"></i></span><span><strong>View Products</strong><small>Inventory module</small></span></div>
        <div class="action"><span class="ico"><i class="bi bi-person-plus"></i></span><span><strong>Add Party</strong><small>Parties module</small></span></div>
      </div>
    </section>
  </div>

  <div class="bottom-grid">
    <section class="panel"><div class="panel-head"><div><h2>Recent Transactions</h2><div class="panel-sub">Latest sales and purchase entries</div></div></div><div class="empty-row">No transactions yet. Your entries will show here.</div></section>
    <section class="panel"><div class="panel-head"><div><h2>Business Profile</h2><div class="panel-sub">Your registered business details</div></div><span class="soft-link">Free plan</span></div>
      <div style="font-size:12px;font-weight:700"><?=bk_e($businessName)?></div>
      <div class="panel-sub"><?=bk_e($business['business_type'] ?: 'Business type not added')?> · <?=bk_e($business['phone'] ?: 'Phone not added')?></div>
      <div class="panel-sub" style="margin-top:7px"><i class="bi bi-envelope"></i> <?=bk_e($business['email'] ?: 'Email not added')?></div>
      <div class="panel-sub" style="margin-top:5px"><i class="bi bi-geo-alt"></i> <?=bk_e($business['address'] ?: 'Business address not added')?></div>
    </section>
  </div>
  <div class="setup"><i class="bi bi-info-circle"></i><div><strong>Your BillKendra workspace is ready</strong><span>This is the dashboard layout. Sales, purchase, inventory and party totals will become live as those modules are connected to the database.</span></div></div>
  <footer class="footer"><span>© <?=date('Y')?> BillKendra</span><span>Business management workspace · Free</span></footer>
</main>
<script src="/includes/analytics.js" defer></script>
</body>
</html>
