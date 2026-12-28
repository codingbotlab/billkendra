<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/pass.php';

$user = bk_require_login();
if (!bk_tools_pass_is_admin($user) || bk_is_staff_session()) {
    http_response_code(403);
    exit('Super Admin access required.');
}
$db = bk_db();
bk_tools_pass_schema($db);
$error = '';
$saved = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!bk_verify_csrf()) {
        $error = 'Session expired. Refresh the page and try again.';
    } else {
        $raw = trim((string)($_POST['monthly_price'] ?? ''));
        if ($raw === '' || !preg_match('/^\d{1,7}(?:\.\d{1,2})?$/', $raw)) {
            $error = 'Enter a valid monthly price.';
        } else {
            $paise = (int)round((float)$raw * 100);
            if ($paise < 100 || $paise > 100000000) {
                $error = 'Price must be at least ₹1 and within the supported limit.';
            } else {
                $value = (string)$paise;
                $adminId = (int)$user['id'];
                $st = $db->prepare("INSERT INTO bk_tools_pass_settings (setting_key,setting_value,updated_by) VALUES ('monthly_price_paise',?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)");
                $st->bind_param('si', $value, $adminId);
                if ($st->execute()) $saved = true;
                else $error = 'Could not save the price. Please retry.';
                $st->close();
            }
        }
    }
}
$price = number_format(bk_tools_pass_price_paise($db) / 100, 2, '.', '');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Manage All Tools Pass | BillKendra</title>
<style>*{box-sizing:border-box}body{margin:0;background:#f5f7fb;color:#182238;font:14px/1.5 Inter,system-ui,Arial}.wrap{max-width:600px;margin:40px auto;padding:0 16px}.card{background:#fff;border:1px solid #e4e9f2;border-radius:15px;padding:24px}.muted{color:#758096}h1{margin:8px 0 4px;font-size:27px}.field{margin:22px 0}.field label{display:block;font-weight:750;margin-bottom:8px}.field input{width:100%;padding:13px;border:1px solid #dce3ef;border-radius:9px;font:inherit}.btn{background:#202b49;color:#fff;border:0;border-radius:9px;padding:12px 17px;font-weight:800;cursor:pointer}.notice{padding:11px 13px;border-radius:9px;margin:15px 0;background:#eef8f1;color:#17633e}.error{background:#fff0ef;color:#a1342e}.small{font-size:12px}</style></head><body><main class="wrap"><section class="card">
<a href="/tools/" style="text-decoration:none;color:#5368df;font-weight:800">← Tools Center</a><h1>Manage All Tools Pass</h1><p class="muted">Change the monthly list price for future purchases. Existing paid periods are not shortened or repriced.</p>
<?php if($saved): ?><div class="notice">Monthly price updated successfully.</div><?php endif; ?>
<?php if($error!==''): ?><div class="notice error"><?=bk_e($error)?></div><?php endif; ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><div class="field"><label for="monthly_price">Monthly price (₹)</label><input id="monthly_price" name="monthly_price" type="number" min="1" max="1000000" step="0.01" value="<?=bk_e($price)?>" required></div><button class="btn" type="submit">Save monthly price</button></form>
<p class="muted small">This setting only updates the displayed/list price. Online collection and access enforcement remain disabled until an authorised adult/business owner enables the payment arrangement.</p>
</section></main></body></html>
