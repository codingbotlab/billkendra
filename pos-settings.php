<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user = bk_require_login();
$db = bk_db();
$uid = (int)$user['id'];
if (function_exists('bk_staff_force_scope')) bk_staff_force_scope();
if (!bk_staff_can('settings', 'view')) { http_response_code(403); exit('You do not have permission to view POS settings.'); }

$error = '';
$notice = isset($_GET['saved']) ? 'POS settings saved successfully.' : '';
$branchId = (int)($_GET['branch_id'] ?? $_SESSION['bk_branch_id'] ?? 0);

// Keep the existing Business Master preference column for backward compatibility;
// its control now lives only on this POS Settings page.
try {
    $col = $db->query("SHOW COLUMNS FROM bk_businesses LIKE 'require_customer_name'");
    if ($col && $col->num_rows === 0) {
        $db->query("ALTER TABLE bk_businesses ADD COLUMN require_customer_name TINYINT(1) NOT NULL DEFAULT 0");
    }
} catch (Throwable $schemaError) {
    error_log('BillKendra POS settings schema check: ' . $schemaError->getMessage());
    $error = 'POS settings could not be prepared. Please contact support.';
}

$businesses = [];
$businessQuery = $db->prepare('SELECT id,business_name,require_customer_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');
if ($businessQuery) {
    $businessQuery->bind_param('i', $uid);
    $businessQuery->execute();
    $businessResult = $businessQuery->get_result();
    while ($row = $businessResult->fetch_assoc()) $businesses[] = $row;
    $businessQuery->close();
}
if (!$businesses) bk_redirect('/businesses.php?add=1');

$requestedBusinessId = (int)($_POST['business_id'] ?? $_GET['business_id'] ?? $_SESSION['bk_business_id'] ?? $businesses[0]['id']);
$businessId = 0;
foreach ($businesses as $businessRow) {
    if ((int)$businessRow['id'] === $requestedBusinessId) { $businessId = $requestedBusinessId; break; }
}
if ($businessId < 1) $businessId = (int)$businesses[0]['id'];
$_SESSION['bk_business_id'] = $businessId;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $error === '') {
    if (!bk_staff_can('settings', 'edit')) {
        http_response_code(403);
        exit('You do not have permission to change POS settings.');
    }
    if (!bk_verify_csrf()) { http_response_code(419); exit('Session expired. Refresh and try again.'); }
    $requireCustomerName = isset($_POST['require_customer_name']) ? 1 : 0;
    $save = $db->prepare('UPDATE bk_businesses SET require_customer_name=? WHERE id=? AND user_id=?');
    if (!$save) {
        $error = 'Could not save POS settings.';
    } else {
        $save->bind_param('iii', $requireCustomerName, $businessId, $uid);
        if ($save->execute()) {
            $save->close();
            header('Location: /pos-settings.php?business_id=' . $businessId . ($branchId > 0 ? '&branch_id=' . $branchId : '') . '&saved=1', true, 303);
            exit;
        }
        $save->close();
        $error = 'POS settings could not be saved. Please try again.';
    }
}

$activeBusiness = null;
foreach ($businesses as $businessRow) if ((int)$businessRow['id'] === $businessId) { $activeBusiness = $businessRow; break; }
$requireCustomerName = (int)($activeBusiness['require_customer_name'] ?? 0) === 1;
$csrf = bk_csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
<?php require_once __DIR__ . '/includes/theme-runtime.php'; ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>POS Settings | BillKendra</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/responsive.css?v=3">
<style>
*{box-sizing:border-box}
body{margin:0;background:var(--bk-page,#f3f6f3);color:var(--bk-text,#243129);font:13px var(--bk-font,Inter,system-ui,Arial)}
.top{height:56px;background:var(--bk-sidebar,#172b25);color:#fff;display:flex;align-items:center;padding:0 20px;gap:14px}
.top a{color:#fff;text-decoration:none;font-weight:800;font-size:18px}
.top a b{color:#b7e47d}
.wrap{width:100%;max-width:1180px;margin:0 auto;padding:20px}
.heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px}
.heading h1{font-size:21px;margin:0 0 5px}
.muted{color:#7b887f;font-size:11px}
.panel{background:var(--bk-surface,#fff);border:1px solid #dfe7e1;border-radius:8px;padding:18px;margin-bottom:14px}
.panel h2{margin:0 0 7px;font-size:15px}
.business-select{display:flex;align-items:end;gap:10px;max-width:540px}
.field{display:flex;flex-direction:column;gap:6px;flex:1}
.field label{font-size:11px;font-weight:700;color:#526057}
.field select{width:100%;height:39px;padding:7px 10px;border:1px solid #d4ded6;border-radius:5px;background:#fff;color:#243129}
.setting-row{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:17px 0;border-top:1px solid #edf1ed}
.setting-copy{min-width:0}
.setting-copy strong{display:block;font-size:13px;margin-bottom:5px}
.setting-copy p{margin:0;color:#718078;font-size:11px;line-height:1.5}
.switch{position:relative;display:inline-flex;align-items:center;flex:0 0 auto}
.switch input{position:absolute;opacity:0;width:1px;height:1px}
.switch-ui{width:48px;height:27px;border-radius:30px;background:#cbd5ce;display:inline-block;position:relative;cursor:pointer;transition:background .15s}
.switch-ui:after{content:"";position:absolute;width:21px;height:21px;border-radius:50%;background:#fff;left:3px;top:3px;box-shadow:0 1px 3px #0002;transition:transform .15s}
.switch input:checked+.switch-ui{background:#176b4b}
.switch input:checked+.switch-ui:after{transform:translateX(21px)}
.switch input:focus-visible+.switch-ui{outline:2px solid #2f9b72;outline-offset:3px}
.actions{display:flex;justify-content:flex-end;gap:8px;margin-top:10px}
.btn{border:0;border-radius:5px;background:#176b4b;color:#fff;padding:10px 16px;font-weight:700;font-size:12px;text-decoration:none;cursor:pointer}
.btn.secondary{background:#edf2ed;color:#46564b}
.alert{padding:10px 12px;border-radius:5px;background:#edf7ed;color:#286443;margin-bottom:12px}
.alert.error{background:#fff1ef;color:#a33e35}
@media(max-width:650px){.wrap{padding:13px}.panel{padding:14px}.setting-row{align-items:flex-start}.business-select{display:block}.business-select .field{margin-bottom:10px}.actions .btn{width:100%}}
</style>
</head>
<body>
<header class="top"><a href="/dashboard.php"><b>B</b>illKendra</a><span>Settings / POS Settings</span><span style="margin-left:auto;font-size:12px"><?=bk_e($user['name']??'Account')?></span></header>
<?php require __DIR__ . '/includes/main-nav.php'; ?>
<main class="wrap">
  <div class="heading"><div><h1>POS Settings</h1><div class="muted">Manage point-of-sale billing preferences for each business from one place.</div></div></div>
  <?php if($notice):?><div class="alert"><?=bk_e($notice)?></div><?php endif;?>
  <?php if($error):?><div class="alert error"><?=bk_e($error)?></div><?php endif;?>
  <section class="panel">
    <h2>Billing Preferences</h2>
    <div class="muted" style="margin-bottom:14px">Selected business: <?=bk_e((string)($activeBusiness['business_name']??''))?></div>
    <form method="get" class="business-select">
      <div class="field"><label for="businessSelect">Business</label><select id="businessSelect" name="business_id" onchange="this.form.submit()">
        <?php foreach($businesses as $businessRow):?><option value="<?=(int)$businessRow['id']?>" <?=((int)$businessRow['id']===$businessId?'selected':'')?>><?=bk_e($businessRow['business_name'])?></option><?php endforeach;?>
      </select></div>
      <?php if($branchId>0):?><input type="hidden" name="branch_id" value="<?=$branchId?>"><?php endif;?>
    </form>
    <form method="post" style="margin-top:16px">
      <input type="hidden" name="csrf_token" value="<?=bk_e($csrf)?>">
      <input type="hidden" name="business_id" value="<?=$businessId?>">
      <div class="setting-row">
        <div class="setting-copy"><strong>Customer Name Required</strong><p>ON करने पर Sales POS में invoice save करने से पहले Customer Name भरना जरूरी होगा। OFF रहने पर Walk-in Customer के साथ बिना नाम के bill बनाया जा सकेगा।</p></div>
        <label class="switch" aria-label="Customer Name Required"><input type="checkbox" name="require_customer_name" value="1" <?=$requireCustomerName?'checked':''?>><span class="switch-ui"></span></label>
      </div>
      <div class="actions"><button class="btn" type="submit"><i class="bi bi-check2-circle"></i> Save POS Settings</button></div>
    </form>
  </section>
</main>
<script src="/includes/analytics.js" defer></script>
<script src="/assets/js/mobile-nav.js?v=1" defer></script>
</body>
</html>
