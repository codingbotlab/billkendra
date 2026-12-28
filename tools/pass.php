<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/pass.php';

$db = bk_db();
bk_tools_pass_schema($db);
$user = bk_user();
$price = bk_tools_pass_price_paise($db);
$membership = $user ? bk_tools_pass_active($db, (int)$user['id']) : null;
$priceRupees = number_format($price / 100, 2);
$returnTo = bk_tools_pass_safe_return((string)($_SESSION['bk_tools_return_to'] ?? '/tools/'));
if ($user && isset($_SESSION['bk_tools_return_to']) && !$membership) {
    // Keep the original destination for the day payment is enabled.
    $_SESSION['bk_tools_return_to'] = $returnTo;
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#f7f8fc"><title>All Tools Pass | BillKendra</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f5f7fb;color:#182238;font:15px/1.55 Inter,system-ui,Arial}.wrap{max-width:760px;margin:45px auto;padding:0 16px}.card{background:#fff;border:1px solid #e5e9f2;border-radius:18px;padding:28px;box-shadow:0 12px 36px #1c29400b}.brand{font-size:18px;font-weight:850;text-decoration:none;color:#17233d}.brand b{color:#5368df}.eyebrow{margin-top:28px;color:#5368df;font-size:11px;font-weight:850;letter-spacing:1.4px;text-transform:uppercase}h1{font-size:clamp(30px,5vw,42px);letter-spacing:-1.2px;line-height:1.15;margin:8px 0}.muted{color:#6d778a}.price{font-size:38px;font-weight:900;letter-spacing:-1.5px;margin:20px 0 3px}.price small{font-size:14px;font-weight:650;color:#748097;letter-spacing:0}.features{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:23px 0}.feature{padding:13px;border:1px solid #e8ecf4;border-radius:11px;background:#fafbfe;font-size:13px}.status{padding:13px 15px;border-radius:11px;background:#fff7e8;border:1px solid #f2dfb5;color:#815a14;font-size:13px;margin-top:18px}.status.ok{background:#ecf9f1;border-color:#ccebd8;color:#17633e}.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:22px}.btn{display:inline-flex;align-items:center;justify-content:center;padding:12px 17px;border-radius:9px;text-decoration:none;font-weight:800;font-size:13px;background:#202b49;color:white}.btn.alt{background:#eef1fb;color:#29385d}.foot{font-size:12px;color:#8992a3;margin-top:20px}@media(max-width:520px){.wrap{margin:20px auto}.card{padding:21px}.features{grid-template-columns:1fr}}
</style></head><body><main class="wrap"><section class="card">
<a class="brand" href="/"><b>B</b>illKendra <span style="font-weight:600;color:#9aa2b2">/ All Tools Pass</span></a>
<div class="eyebrow">One pass · Every tool</div><h1>All Tools Pass</h1>
<p class="muted">One membership covers every tool in BillKendra Tools Center today and every tool added in the future. There is no per-tool limit.</p>
<div class="price">₹<?=bk_e($priceRupees)?><small> / month</small></div>
<div class="muted">Current monthly list price. The site administrator can revise the price for future renewals and new purchases.</div>
<div class="features">
<div class="feature"><b>All current tools</b><br><span class="muted">Calculators, business, files, text, date &amp; developer tools.</span></div>
<div class="feature"><b>Future tools included</b><br><span class="muted">New tools join the same pass automatically.</span></div>
<div class="feature"><b>One account</b><br><span class="muted">Membership is linked to your BillKendra account.</span></div>
<div class="feature"><b>Expiry-based access</b><br><span class="muted">Access is valid until the membership expiry date.</span></div>
</div>
<?php if($membership): ?>
<div class="status ok"><b>Pass active.</b> Valid until <?=bk_e(date('d M Y, h:i A', strtotime((string)$membership['expires_at'])))?> IST.</div>
<?php elseif(!$user): ?>
<div class="status">Log in to see your membership status. Payments are not available yet.</div>
<?php else: ?>
<div class="status">Your All Tools Pass is not active. Online payment is currently disabled, so no payment will be collected from this page.</div>
<?php endif; ?>
<?php if(!$user): ?><div class="actions"><a class="btn" href="/login.php">Log in</a><a class="btn alt" href="/register.php">Create account</a></div>
<?php else: ?><div class="actions"><button class="btn" type="button" disabled style="opacity:.55;cursor:not-allowed">Payment not enabled yet</button><a class="btn alt" href="/tools/">Back to Tools Center</a><?php if(bk_tools_pass_is_admin($user)): ?><a class="btn alt" href="/tools/pass-admin.php">Manage Pass Price</a><?php endif; ?></div><?php endif; ?>
<div class="foot">Billing Pro / Business subscriptions are separate and are not changed by this pass.</div>
</section></main></body></html>
