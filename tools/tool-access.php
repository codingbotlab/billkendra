<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/pass.php';
$user = bk_require_login();
$db = bk_db();
bk_tools_pass_schema($db);
$slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_GET['tool'] ?? '')));
$st = $db->prepare("SELECT tool_name, tool_url, is_free, price_monthly_paise, price_6month_paise, price_yearly_paise FROM bk_tools_catalog WHERE tool_slug=? LIMIT 1");
if (!$st) { http_response_code(500); exit('Unable to load tool details.'); }
$st->bind_param('s', $slug);
$st->execute();
$tool = $st->get_result()->fetch_assoc();
$st->close();
if (!$tool) { http_response_code(404); exit('Tool not found.'); }
if ((int)$tool['is_free'] === 1) { header('Location: ' . $tool['tool_url']); exit; }
$money = static fn($p): string => '₹' . number_format(((int)$p) / 100, 2);
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $e($tool['tool_name']) ?> · Tool Access | BillKendra</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f1f6f9;color:#19352b;font:15px/1.55 system-ui,Arial}.wrap{max-width:650px;margin:7vh auto;padding:20px}.card{background:#fff;border:1px solid #d6e3e9;border-radius:16px;padding:25px;box-shadow:0 12px 35px #173d3112}h1{margin:0 0 8px;font-size:26px}.muted{color:#60756d}.plans{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin:22px 0}.plan{border:1px solid #d6e3e9;border-radius:11px;padding:13px;text-align:center}.price{font-size:21px;font-weight:850;margin-top:5px}.btn{display:inline-block;padding:11px 16px;background:#176b4b;color:white;text-decoration:none;border-radius:8px;font-weight:750}.notice{background:#fff7e8;border:1px solid #f0dfb8;color:#77551d;border-radius:10px;padding:13px;font-size:13px}@media(max-width:520px){.plans{grid-template-columns:1fr}}
</style></head><body><main class="wrap"><section class="card">
<p class="muted" style="margin-top:0">BillKendra Tools</p><h1><?= $e($tool['tool_name']) ?></h1>
<p class="muted">This tool is marked Paid by the administrator. Access is sold separately for each tool.</p>
<div class="plans">
<div class="plan"><div class="muted">Monthly</div><div class="price"><?= $money($tool['price_monthly_paise']) ?></div></div>
<div class="plan"><div class="muted">6 Months</div><div class="price"><?= $money($tool['price_6month_paise']) ?></div></div>
<div class="plan"><div class="muted">Yearly</div><div class="price"><?= $money($tool['price_yearly_paise']) ?></div></div>
</div>
<div class="notice" style="background:#eef7f0;border-color:#cfe5d4;color:#285c3c">Choose a subscription period below. Payment is verified on the server and access activates automatically after successful capture.</div>
<div style="display:grid;gap:9px;margin-top:16px">
<a class="btn" href="/tools/checkout.php?tool=<?=rawurlencode($slug)?>&term=monthly">Continue · Monthly</a>
<a class="btn" href="/tools/checkout.php?tool=<?=rawurlencode($slug)?>&term=6month">Continue · 6 Months</a>
<a class="btn" href="/tools/checkout.php?tool=<?=rawurlencode($slug)?>&term=yearly">Continue · Yearly</a>
</div>
<p style="margin:20px 0 0"><a class="btn" style="background:#e8f0eb;color:#28533a" href="/tools/">Back to Tools Center</a></p>
</section></main></body></html>
