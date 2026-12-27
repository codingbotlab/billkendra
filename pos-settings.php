<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user = bk_require_login();
$db = bk_db();
$uid = (int)$user['id'];
if (function_exists('bk_staff_force_scope')) bk_staff_force_scope();
require_once __DIR__ . '/includes/pos-settings.php';

$error = '';
$noticeProfile = defined('BK_POS_SETTINGS_PROFILE') ? (string)BK_POS_SETTINGS_PROFILE : (string)($_POST['settings_profile'] ?? $_GET['profile'] ?? 'sales');
$notice = isset($_GET['saved']) ? ($noticeProfile === 'exchange' ? 'Exchange POS settings saved successfully.' : 'Sales POS settings saved successfully.') : '';
$branchId = (int)($_GET['branch_id'] ?? $_SESSION['bk_branch_id'] ?? 0);
$businesses = [];
$q = $db->prepare('SELECT id,business_name FROM bk_businesses WHERE user_id=? ORDER BY business_name');
if ($q) {
    $q->bind_param('i', $uid);
    $q->execute();
    $rs = $q->get_result();
    while ($row = $rs->fetch_assoc()) $businesses[] = $row;
    $q->close();
}
if (!$businesses) bk_redirect('/businesses.php?add=1');

$requestedBusinessId = (int)($_POST['business_id'] ?? $_GET['business_id'] ?? $_SESSION['bk_business_id'] ?? $businesses[0]['id']);
$businessId = 0;
foreach ($businesses as $row) if ((int)$row['id'] === $requestedBusinessId) { $businessId = $requestedBusinessId; break; }
if ($businessId < 1) $businessId = (int)$businesses[0]['id'];
$_SESSION['bk_business_id'] = $businessId;

$activeBusiness = null;
foreach ($businesses as $row) if ((int)$row['id'] === $businessId) { $activeBusiness = $row; break; }
$settings = bk_pos_settings_load($db, $uid, $businessId);
$profile = defined('BK_POS_SETTINGS_PROFILE') ? (string)BK_POS_SETTINGS_PROFILE : (string)($_POST['settings_profile'] ?? $_GET['profile'] ?? 'sales');
if ($profile === 'sales') { if (function_exists('bk_is_super_admin') && bk_is_super_admin()) bk_redirect('/admin/?tab=pos_settings'); bk_redirect('/dashboard.php'); }
if (!in_array($profile, ['sales', 'exchange'], true)) $profile = 'sales';
$prefix = $profile === 'exchange' ? 'exchange_' : '';
$profileTitle = $profile === 'exchange' ? 'Exchange POS' : 'Sales POS';

$booleanKeys = [
    'show_location_selector','show_active_location','show_invoice_date','show_customer_name','show_customer_phone',
    'show_billed_by_staff','show_sold_by_staff','show_payment_mode','show_item_discount','show_bill_discount',
    'show_notes','show_clear_bill','show_product_meta','show_stock_in_search','require_customer_name','require_customer_phone',
    'require_billed_by_staff','require_sold_by_staff','enable_item_discount','enable_bill_discount',
    'payment_cash','payment_card','payment_upi'
];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!bk_staff_can('settings', 'edit')) { http_response_code(403); exit('You do not have permission to change POS settings.'); }
    if (!bk_verify_csrf()) { http_response_code(419); exit('Session expired. Refresh and try again.'); }
    $next = $settings;
    foreach ($booleanKeys as $key) {
        $storageKey = $prefix . $key;
        $next[$storageKey] = isset($_POST[$storageKey]) ? 1 : 0;
    }
    $next[$prefix . 'price_basis'] = (string)($_POST[$prefix . 'price_basis'] ?? 'mrp');
    $next[$prefix . 'default_payment_mode'] = (string)($_POST[$prefix . 'default_payment_mode'] ?? 'Cash');
    $next[$prefix . 'tax_mode'] = (string)($_POST[$prefix . 'tax_mode'] ?? 'inclusive');
    $next[$prefix . 'round_off_method'] = (string)($_POST[$prefix . 'round_off_method'] ?? 'normal');
    $next[$prefix . 'round_off_nearest'] = (string)($_POST[$prefix . 'round_off_nearest'] ?? '0.00');
    if (bk_pos_settings_save($db, $uid, $businessId, $next)) {
        $settingsRoute = $profile === 'exchange' ? '/exchange-pos-settings.php' : '/sales-pos-settings.php';
        header('Location: '.$settingsRoute.'?business_id='.$businessId.($branchId>0?'&branch_id='.$branchId:'').'&saved=1', true, 303);
        exit;
    }
    $error = 'POS settings could not be saved. Please try again.';
    $settings = bk_pos_settings_load($db, $uid, $businessId);
}

$groups = [
  'show' => [
    'title' => 'Show / Hide POS Fields',
    'description' => 'Choose which sections and fields appear on the '.$profileTitle.' screen.',
    'items' => [
      'show_location_selector' => ['Business / Branch selector', 'Allow switching business and branch from the POS screen.'],
      'show_active_location' => ['Active business / branch name', 'Show the selected billing location above the bill.'],
      'show_invoice_date' => ['Invoice date', 'Show the current invoice date on the POS screen.'],
      'show_customer_name' => ['Customer Name', 'Show the customer name field.'],
      'show_customer_phone' => ['Mobile Number', 'Show the customer mobile number field.'],
      'show_billed_by_staff' => ['Billed By (Staff)', 'Show the staff member who creates the invoice.'],
      'show_sold_by_staff' => ['Sold By (Staff)', 'Show a staff selector on each bill item.'],
      'show_payment_mode' => ['Payment Mode', 'Show the payment method selector.'],
      'show_item_discount' => ['Item Discount', 'Show the discount percentage field for each product.'],
      'show_bill_discount' => ['Bill Discount', 'Show the overall bill discount field.'],
      'show_notes' => ['Invoice Notes', 'Show the optional notes field.'],
      'show_clear_bill' => ['Clear Bill button', 'Show the button that clears the current unsaved bill.'],
      'show_product_meta' => ['Product Color / Size', 'Show color and size details below product names in the bill.'],
      'show_stock_in_search' => ['Stock in Product Search', 'Show available stock quantity with matching products.'],
    ],
  ],
  'manage' => [
    'title' => 'Billing & Staff Management',
    'description' => 'Set required fields and control the billing functions available on the '.$profileTitle.' screen.',
    'items' => [
      'require_customer_name' => ['Customer Name Required', 'Do not allow saving an invoice without a customer name.'],
      'require_customer_phone' => ['Mobile Number Required', 'Do not allow saving an invoice without a mobile number.'],
      'require_billed_by_staff' => ['Billed By Staff Required', 'A staff member must be selected before saving the invoice.'],
      'require_sold_by_staff' => ['Sold By Staff Required', 'A staff member must be selected for every product in the bill.'],
      'enable_item_discount' => ['Enable Item Discount', 'Allow percentage discount on individual products.'],
      'enable_bill_discount' => ['Enable Bill Discount', 'Allow an overall rupee discount on the invoice.'],
    ],
  ],
  'payment' => [
    'title' => 'Payment & Price Management',
    'description' => 'Choose the rate used for billing and payment methods available on the '.$profileTitle.' screen.',
    'items' => [
      'payment_cash' => ['Cash', 'Allow Cash as a payment method.'],
      'payment_upi' => ['UPI', 'Allow UPI as a payment method.'],
      'payment_card' => ['Card', 'Allow Card as a payment method.'],
    ],
  ],
];

$csrf = bk_csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
<?php require_once __DIR__ . '/includes/theme-runtime.php'; ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=bk_e($profileTitle)?> Settings | BillKendra</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/responsive.css?v=3">
<style>
*{box-sizing:border-box}
body{margin:0;background:var(--bk-page,#f3f6f3);color:var(--bk-text,#243129);font:13px var(--bk-font,Inter,system-ui,Arial)}
.top{height:56px;background:var(--bk-sidebar,#172b25);color:#fff;display:flex;align-items:center;padding:0 20px;gap:14px}
.top a{color:#fff;text-decoration:none;font-weight:800;font-size:18px}.top a b{color:#b7e47d}
.wrap{width:100%;max-width:1240px;margin:0 auto;padding:18px}
.heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:15px}
.heading h1{font-size:21px;margin:0 0 5px}.muted{color:#7b887f;font-size:11px}
.panel{background:var(--bk-surface,#fff);border:1px solid #dfe7e1;border-radius:8px;padding:17px;margin-bottom:14px}
.panel-head{display:flex;justify-content:space-between;gap:10px;align-items:start;margin-bottom:12px}.panel-head h2{font-size:15px;margin:0 0 4px}
.business-select{display:flex;align-items:end;gap:10px;max-width:500px;margin-bottom:14px}
.field{display:flex;flex-direction:column;gap:5px;flex:1}.field label{font-size:11px;font-weight:700;color:#526057}
.field select{width:100%;height:38px;padding:7px 10px;border:1px solid #d4ded6;border-radius:5px;background:#fff;color:#243129}
.setting-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
.setting-row{display:flex;align-items:center;justify-content:space-between;gap:15px;padding:12px;border:1px solid #e8eee9;border-radius:7px;background:#fcfdfc;min-width:0}
.setting-copy{min-width:0}.setting-copy strong{display:block;font-size:12px;margin-bottom:4px}.setting-copy p{margin:0;color:#718078;font-size:10px;line-height:1.45}
.switch{position:relative;display:inline-flex;align-items:center;flex:0 0 auto}
.switch input{position:absolute;opacity:0;width:1px;height:1px}
.switch-ui{width:44px;height:25px;border-radius:30px;background:#cbd5ce;display:inline-block;position:relative;cursor:pointer;transition:background .15s}
.switch-ui:after{content:"";position:absolute;width:19px;height:19px;border-radius:50%;background:#fff;left:3px;top:3px;box-shadow:0 1px 3px #0002;transition:transform .15s}
.switch input:checked+.switch-ui{background:#176b4b}.switch input:checked+.switch-ui:after{transform:translateX(19px)}
.switch input:focus-visible+.switch-ui{outline:2px solid #2f9b72;outline-offset:3px}
.select-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;max-width:650px}
.actions{display:flex;justify-content:flex-end;gap:8px;margin:15px 0 25px;position:sticky;bottom:8px;z-index:5}
.btn{border:0;border-radius:5px;background:#176b4b;color:#fff;padding:10px 17px;font-weight:700;font-size:12px;text-decoration:none;cursor:pointer;box-shadow:0 2px 8px #132c1c20}
.btn.secondary{background:#edf2ed;color:#46564b}
.alert{padding:10px 12px;border-radius:5px;background:#edf7ed;color:#286443;margin-bottom:12px}.alert.error{background:#fff1ef;color:#a33e35}
.hint{font-size:10px;color:#7c897f;margin-top:7px}
@media(max-width:700px){.wrap{padding:12px}.panel{padding:13px}.setting-grid,.select-grid{grid-template-columns:1fr}.business-select{display:block}.business-select .field{margin-bottom:10px}.actions{position:static}.actions .btn{width:100%}.setting-row{padding:11px}}


/* POS Settings visual refresh */
.wrap{max-width:1460px!important;padding:20px 22px 30px!important}
.heading{padding:3px 2px 5px!important;margin-bottom:14px!important}
.heading h1{font-size:24px!important;letter-spacing:-.45px!important;color:#203a2c!important}
.heading .muted{font-size:12px!important;line-height:1.5!important}
.panel{
  border:1px solid #dce6df!important;border-radius:10px!important;
  padding:18px!important;margin-bottom:15px!important;
  box-shadow:0 2px 10px rgba(22,54,35,.045)!important;
}
.panel-head{align-items:center!important;margin-bottom:14px!important;padding-bottom:10px!important;border-bottom:1px solid #edf2ee!important}
.panel-head h2{font-size:15px!important;color:#244333!important;letter-spacing:-.1px!important}
.panel-head .muted{font-size:11px!important;line-height:1.5!important}
.business-select{max-width:620px!important;margin-bottom:10px!important}
.field label{font-size:11px!important;color:#52675a!important}
.field select{
  height:40px!important;border:1px solid #d5e0d7!important;border-radius:7px!important;
  background:#fbfdfb!important;font:13px var(--bk-font,Inter,system-ui,Arial)!important;
}
.field select:focus{
  outline:0!important;border-color:#4b9568!important;
  box-shadow:0 0 0 3px rgba(47,155,114,.12)!important;
}
.setting-grid{gap:10px!important}
.setting-row{
  min-height:76px!important;padding:13px 14px!important;
  border:1px solid #e3ebe5!important;border-radius:8px!important;
  background:linear-gradient(180deg,#fff,#fbfdfb)!important;
  transition:border-color .15s ease,box-shadow .15s ease,transform .15s ease!important;
}
.setting-row:hover{
  border-color:#bcd5c3!important;box-shadow:0 3px 10px rgba(22,54,35,.06)!important;
}
.setting-copy strong{font-size:12px!important;color:#2b4033!important}
.setting-copy p{font-size:10.5px!important;line-height:1.5!important;color:#718078!important}
.switch-ui{width:46px!important;height:26px!important;background:#c7d2ca!important}
.switch-ui:after{width:20px!important;height:20px!important;left:3px!important;top:3px!important}
.switch input:checked+.switch-ui{background:#198754!important}
.switch input:checked+.switch-ui:after{transform:translateX(20px)!important}
.select-grid{gap:14px!important;max-width:760px!important}
.actions{
  position:sticky!important;bottom:10px!important;padding:10px!important;
  margin:16px 0 0!important;border:1px solid #dce6df!important;border-radius:9px!important;
  background:rgba(255,255,255,.96)!important;
  box-shadow:0 5px 18px rgba(20,45,30,.10)!important;
}
.btn{
  min-height:40px!important;padding:10px 17px!important;border-radius:7px!important;
  background:linear-gradient(135deg,#198754,#176b4b)!important;color:#fff!important;
  font-size:12px!important;box-shadow:0 3px 8px rgba(25,135,84,.17)!important;
}
.btn:hover{background:#10583c!important;color:#fff!important}
.alert{border:1px solid #cfe4d3!important;border-radius:7px!important;font-size:12px!important}
.alert.error{border-color:#efcbc5!important}
.hint{font-size:11px!important;line-height:1.5!important}
@media(max-width:700px){
  .wrap{padding:13px 10px 24px!important}
  .heading{margin-bottom:11px!important}
  .heading h1{font-size:21px!important}
  .panel{padding:13px!important;border-radius:8px!important;margin-bottom:11px!important}
  .panel-head{align-items:flex-start!important}
  .setting-grid,.select-grid{grid-template-columns:minmax(0,1fr)!important;gap:8px!important}
  .setting-row{min-height:70px!important;padding:11px!important;gap:10px!important}
  .setting-copy{padding-right:3px!important}
  .setting-copy p{font-size:10px!important}
  .switch-ui{width:44px!important;height:25px!important}
  .switch-ui:after{width:19px!important;height:19px!important}
  .switch input:checked+.switch-ui:after{transform:translateX(19px)!important}
  .business-select{max-width:none!important}
  .business-select .field{margin-bottom:9px!important}
  .actions{position:static!important;padding:0!important;border:0!important;background:transparent!important;box-shadow:none!important}
  .actions .btn{width:100%!important;min-height:45px!important}
}

.settings-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 14px}
.settings-tabs a{display:inline-flex;align-items:center;gap:7px;padding:10px 15px;border:1px solid #dce6df;border-radius:7px;background:#fff;color:#405448;text-decoration:none;font-size:12px;font-weight:800}
.settings-tabs a.active{background:#176b4b;border-color:#176b4b;color:#fff;box-shadow:0 3px 8px rgba(25,135,84,.16)}
.settings-tabs a:hover{border-color:#91b99c}
@media(max-width:700px){.settings-tabs{display:grid;grid-template-columns:1fr 1fr;gap:6px}.settings-tabs a{justify-content:center;padding:10px 7px;font-size:11px;text-align:center}}
</style>
</head>
<body>
<header class="top"><a href="/dashboard.php"><b>B</b>illKendra</a><span><?= $profile === 'exchange' ? 'Exchange' : 'Sales' ?> / POS Settings</span><span style="margin-left:auto;font-size:12px"><?=bk_e($user['name']??'Account')?></span></header>
<?php require __DIR__ . '/includes/main-nav.php'; ?>
<main class="wrap">
  <div class="heading"><div><h1><?=bk_e($profileTitle)?> Settings</h1><div class="muted">Configure this POS profile independently for each business.</div></div></div>
  <?php if($notice):?><div class="alert"><?=bk_e($notice)?></div><?php endif;?>
  <?php if($error):?><div class="alert error"><?=bk_e($error)?></div><?php endif;?>
  <section class="panel">
    <form method="get" class="business-select">
      <input type="hidden" name="profile" value="<?=bk_e($profile)?>">
      <div class="field"><label for="businessSelect">Settings for Business</label><select id="businessSelect" name="business_id" onchange="this.form.submit()">
        <?php foreach($businesses as $row):?><option value="<?=(int)$row['id']?>" <?=((int)$row['id']===$businessId?'selected':'')?>><?=bk_e($row['business_name'])?></option><?php endforeach;?>
      </select></div>
      <?php if($branchId>0):?><input type="hidden" name="branch_id" value="<?=$branchId?>"><?php endif;?>
    </form>
    <div class="muted">All settings below apply to <?=bk_e((string)($activeBusiness['business_name']??'this business'))?>.</div>
  </section>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?=bk_e($csrf)?>">
    <input type="hidden" name="business_id" value="<?=$businessId?>">
    <input type="hidden" name="settings_profile" value="<?=bk_e($profile)?>">
    <?php foreach($groups as $groupKey=>$group):?>
      <section class="panel">
        <div class="panel-head"><div><h2><?=bk_e($group['title'])?></h2><div class="muted"><?=bk_e($group['description'])?></div></div></div>
        <div class="setting-grid">
          <?php foreach($group['items'] as $key=>$item):?>
            <?php $storageKey=$prefix.$key; $checked=!empty($settings[$storageKey]); $forced=($key==='show_customer_name'&&!empty($settings[$prefix.'require_customer_name']))||($key==='show_customer_phone'&&!empty($settings[$prefix.'require_customer_phone']))||($key==='show_billed_by_staff'&&!empty($settings[$prefix.'require_billed_by_staff']))||($key==='show_sold_by_staff'&&!empty($settings[$prefix.'require_sold_by_staff']));?>
            <div class="setting-row"><div class="setting-copy"><strong><?=bk_e($item[0])?></strong><p><?=bk_e($item[1])?></p></div><label class="switch" aria-label="<?=bk_e($item[0])?>"><input type="checkbox" name="<?=$storageKey?>" value="1" <?=$checked?'checked':''?> <?=$forced?'disabled':''?>><span class="switch-ui"></span></label><?php if($forced):?><input type="hidden" name="<?=$storageKey?>" value="1"><?php endif;?></div>
          <?php endforeach;?>
        </div>
      </section>
    <?php endforeach;?>
    <section class="panel">
      <div class="panel-head"><div><h2>Rate & Default Payment</h2><div class="muted">Control how the bill calculates its selling rate and which payment option is selected first.</div></div></div>
      <div class="select-grid">
        <div class="field"><label for="priceBasis">Selling Price</label><select id="priceBasis" name="<?=$prefix?>price_basis"><option value="mrp" <?=$settings[$prefix.'price_basis']==='mrp'?'selected':''?>>MRP</option><option value="sale_rate" <?=$settings[$prefix.'price_basis']==='sale_rate'?'selected':''?>>Sale Rate</option></select></div>
        <div class="field"><label for="defaultPayment">Default Payment Mode</label><select id="defaultPayment" name="<?=$prefix?>default_payment_mode"><?php foreach(['Cash','UPI','Card'] as $mode):?><option value="<?=$mode?>" <?=$settings[$prefix.'default_payment_mode']===$mode?'selected':''?>><?=$mode?></option><?php endforeach;?></select></div>
        <div class="field"><label for="taxMode">GST Price Calculation</label><select id="taxMode" name="<?=$prefix?>tax_mode"><option value="inclusive" <?=($settings[$prefix.'tax_mode']??'inclusive')==='inclusive'?'selected':''?>>GST included in selling price</option><option value="exclusive" <?=($settings[$prefix.'tax_mode']??'inclusive')==='exclusive'?'selected':''?>>Add GST on selling price</option></select></div>
        <div class="field"><label for="roundOffMethod">Bill Round-Off Method</label><select id="roundOffMethod" name="<?=$prefix?>round_off_method"><?php foreach(['none'=>'No Round Off','normal'=>'Normal','up'=>'Round Up','down'=>'Round Down'] as $value=>$label):?><option value="<?=$value?>" <?=($settings[$prefix.'round_off_method']??'normal')===$value?'selected':''?>><?=$label?></option><?php endforeach;?></select></div>
        <div class="field"><label for="roundOffNearest">Round Off Nearest To (₹)</label><input id="roundOffNearest" name="<?=$prefix?>round_off_nearest" type="number" min="0" max="1000" step="0.01" value="<?=bk_e((string)($settings[$prefix.'round_off_nearest']??'0.00'))?>"></div>
      </div>
      <div class="hint">GST mode and round-off are applied to the invoice totals, saved invoice and tax breakdown. A round-off value of ₹0.00 disables rounding. Product Search, core totals and stock validation remain active.</div>
    </section>
    <div class="actions"><button class="btn" type="submit"><i class="bi bi-check2-circle"></i> Save <?=$profileTitle?> Settings</button></div>
  </form>
</main>
<script src="/includes/analytics.js" defer></script>
<script src="/assets/js/mobile-nav.js?v=1" defer></script>
</body>
</html>
