<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/analytics.php';

// Reuse the application's authenticated session and MySQL connection.
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/subscriptions.php';

if (!bk_analytics_admin_allowed()) {
    http_response_code(403);
    echo '<!doctype html><meta charset="utf-8"><title>Access denied</title><style>body{font:16px system-ui;background:#f5f7f3;padding:48px;color:#183326}</style><h2>Admin access required</h2><p>Sign in with an authorised BillKendra admin account to view analytics.</p><a href="/login.php">Go to login</a>';
    exit;
}
$db = bk_analytics_db();
if (!$db) {
    http_response_code(503);
    exit('Database connection is not configured. Configure the BillKendra MySQL connection first.');
}
bk_analytics_setup($db);

$range = (string)($_GET['range'] ?? '7');
$days = in_array($range, ['1','7','30','90'], true) ? (int)$range : 7;
$from = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));
$esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

function bk_scalar(mysqli $db, string $sql, string $from): int {
    $stmt = $db->prepare($sql);
    if (!$stmt) return 0;
    $stmt->bind_param('s', $from);
    $stmt->execute();
    $stmt->bind_result($value);
    $stmt->fetch();
    $stmt->close();
    return (int)$value;
}
$views = bk_scalar($db, "SELECT COUNT(*) FROM bk_page_views WHERE viewed_at >= ?", $from);
$visitors = bk_scalar($db, "SELECT COUNT(DISTINCT visitor_id) FROM bk_page_views WHERE viewed_at >= ?", $from);
$avg = bk_scalar($db, "SELECT ROUND(AVG(duration_seconds)) FROM bk_page_views WHERE viewed_at >= ?", $from);
$pages = [];
$stmt = $db->prepare("SELECT page_path, COUNT(*) views, COUNT(DISTINCT visitor_id) visitors, ROUND(AVG(duration_seconds)) avg_seconds FROM bk_page_views WHERE viewed_at >= ? GROUP BY page_path ORDER BY views DESC LIMIT 50");
$stmt->bind_param('s', $from); $stmt->execute(); $res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $pages[] = $row;
$stmt->close();
$devices = [];
$res = $db->query("SELECT device, COUNT(*) total FROM bk_page_views WHERE viewed_at >= '" . $db->real_escape_string($from) . "' GROUP BY device ORDER BY total DESC");
if ($res) while ($row = $res->fetch_assoc()) $devices[] = $row;
$sources = [];
$stmt = $db->prepare("SELECT COALESCE(NULLIF(source,''), NULLIF(referrer_host,''), 'Direct') source_name, COUNT(*) total FROM bk_page_views WHERE viewed_at >= ? GROUP BY source_name ORDER BY total DESC LIMIT 10");
$stmt->bind_param('s', $from); $stmt->execute(); $res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $sources[] = $row;
$stmt->close();
$recent = [];
$stmt = $db->prepare("SELECT page_path, device, viewed_at, referrer_host FROM bk_page_views WHERE viewed_at >= ? ORDER BY id DESC LIMIT 20");
$stmt->bind_param('s', $from); $stmt->execute(); $res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $recent[] = $row;
$stmt->close();
?><!doctype html>
<html lang="en"><head><link rel="stylesheet" href="/assets/css/responsive.css?v=4"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>BillKendra Analytics</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f6f2;color:#1b2d24;font:14px system-ui,-apple-system,Segoe UI,sans-serif}.wrap{max-width:1200px;margin:auto;padding:28px 22px}.top{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:25px}.brand{font-size:22px;font-weight:850}.brand span{color:#19704c}.muted{color:#718077}.filters a{display:inline-block;padding:9px 13px;border:1px solid #dce4db;border-radius:8px;margin-left:5px;color:#40534a;text-decoration:none;background:white}.filters a.active{background:#176b4b;color:white;border-color:#176b4b}.cards{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:18px}.card,.box{background:white;border:1px solid #e1e8df;border-radius:12px;padding:20px}.card small{color:#718077}.num{font-size:30px;font-weight:850;margin-top:7px;letter-spacing:-1px}.grid{display:grid;grid-template-columns:1.3fr .7fr;gap:16px}.box{margin-bottom:16px}.box h2{font-size:16px;margin:0 0 16px}.table{width:100%;border-collapse:collapse}.table th,.table td{text-align:left;padding:11px 9px;border-bottom:1px solid #edf0eb;font-size:12px}.table th{color:#7b887f;font-weight:700}.barrow{display:grid;grid-template-columns:100px 1fr 35px;gap:8px;align-items:center;margin:13px 0;font-size:12px}.bar{height:8px;background:#edf2ea;border-radius:8px;overflow:hidden}.bar i{display:block;height:100%;background:#3d9467;border-radius:8px}.empty{color:#89958d;padding:12px 0}@media(max-width:760px){.cards{grid-template-columns:1fr}.grid{grid-template-columns:1fr}.wrap{padding:18px 13px}.table{min-width:560px}.scroll{overflow:auto}}

/* BillKendra shared Sky Blue admin theme */
:root{--bk-page:#dceef7;--bk-panel:#eaf5fb;--bk-head:#c5e2f1;--bk-menu:#cfe7f4;--bk-input:#f5fbff;--bk-border:#9fc5da;--bk-text:#172b20;--bk-green:#176b4b}
html,body{background:var(--bk-page)!important;color:var(--bk-text)!important;font-size:15px!important;line-height:1.55}
.top,.topbar,.header{background:var(--bk-head)!important;color:var(--bk-text)!important;border-bottom:1px solid var(--bk-border)!important}
.top a,.top small,.top .brand,.topbar a,.header a{color:var(--bk-text)!important}
.brand b{color:var(--bk-green)!important}
.layout{background:var(--bk-page)!important}
aside,.sidebar{background:var(--bk-menu)!important;border-color:var(--bk-border)!important}
.side-label{color:#385b4c!important;font-size:12px!important}
.side a{color:var(--bk-text)!important;font-size:14px!important;padding:12px!important}
.side a.active,.side a:hover{background:#b9dceb!important;color:#124c35!important}
.main,.wrap{background:var(--bk-page)!important;color:var(--bk-text)!important}
.card,.panel,.metric-card,.box{background:var(--bk-panel)!important;border:1px solid var(--bk-border)!important;color:var(--bk-text)!important;box-shadow:0 2px 7px #31566a0c!important}
.card h2,.panel h2,.heading h1,.tab-title{color:var(--bk-text)!important}
.muted,.note,.metric small{color:#405c50!important}
th{background:var(--bk-head)!important;color:#172b20!important}td{color:#172b20!important;border-color:#c6dce8!important}tr:nth-child(even) td{background:#e2f0f8!important}
.field label{color:#203d30!important;font-size:14px!important}
.field input,.field select,.field textarea,input,select,textarea{background:var(--bk-input)!important;color:#172b20!important;border:1px solid var(--bk-border)!important;font-size:15px!important;min-height:42px}
.field textarea,textarea{min-height:90px}
.btn,.button{background:var(--bk-green)!important;color:#fff!important;font-size:14px!important;min-height:40px}
.btn.secondary{background:#d4eaf5!important;color:#173c2b!important;border:1px solid var(--bk-border)!important}
.notice{background:#d9f0e3!important;color:#174c31!important;border:1px solid #9bcdb0!important}.error{background:#fff0ed!important;color:#8e2f27!important}
.pill{background:#d5eaf4!important;color:#173d2c!important}.pill.ok{background:#d5efdf!important;color:#175333!important}.pill.bad{background:#ffe5e1!important;color:#8e3028!important}
@media(max-width:650px){.side a{font-size:13px!important}.main,.wrap{padding:14px 10px!important}}
@media(max-width:820px){.grid{grid-template-columns:minmax(0,1fr)!important}.cards{grid-template-columns:repeat(2,minmax(0,1fr))!important}.wrap{padding:16px 12px!important}.tablewrap{width:100%;max-width:100%;overflow-x:auto!important}}
@media(max-width:480px){.cards{grid-template-columns:minmax(0,1fr)!important}.filters{display:flex;flex-wrap:wrap;gap:6px}.filters a{margin:0;flex:1 1 90px;text-align:center}}
</style></head><body><div class="wrap">
<div class="top"><div><div class="brand"><span>Bill</span>Kendra / Analytics</div><div class="muted">Private admin report · page-by-page traffic</div></div><div class="filters"><?php foreach(['1'=>'Today','7'=>'7 days','30'=>'30 days','90'=>'90 days'] as $key=>$label): ?><a class="<?= $range===$key?'active':'' ?>" href="?range=<?=$key?>"><?=$label?></a><?php endforeach; ?></div></div>
<div class="cards"><div class="card"><small>Page views</small><div class="num"><?=number_format($views)?></div></div><div class="card"><small>Unique visitors</small><div class="num"><?=number_format($visitors)?></div></div><div class="card"><small>Average time on page</small><div class="num"><?=gmdate('i:s',$avg)?> <span style="font-size:13px;color:#718077">min:sec</span></div></div></div>
<div class="grid"><div class="box"><h2>Page-wise performance</h2><?php if(!$pages): ?><div class="empty">No page activity recorded yet. Add the analytics script to your pages to start collecting visits.</div><?php else: ?><div class="tablewrap"><table class="table"><thead><tr><th>Page</th><th>Views</th><th>Visitors</th><th>Avg. time</th></tr></thead><tbody><?php foreach($pages as $p): ?><tr><td><?=$esc($p['page_path'])?></td><td><?=number_format((int)$p['views'])?></td><td><?=number_format((int)$p['visitors'])?></td><td><?=gmdate('i:s',(int)$p['avg_seconds'])?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<div><div class="box"><h2>Devices</h2><?php $maxDevice=max(1,...array_map(fn($x)=>(int)$x['total'],$devices)); foreach($devices as $d): ?><div class="barrow"><span><?=$esc(ucfirst($d['device']))?></span><div class="bar"><i style="width:<?=round(100*(int)$d['total']/$maxDevice)?>%"></i></div><b><?=$d['total']?></b></div><?php endforeach; if(!$devices): ?><div class="empty">No data yet.</div><?php endif; ?></div>
<div class="box"><h2>Traffic sources</h2><?php foreach($sources as $s): ?><div class="barrow"><span><?=$esc($s['source_name'])?></span><div class="bar"><i style="width:<?=round(100*(int)$s['total']/max(1,(int)($sources[0]['total']??1)))?>%"></i></div><b><?=$s['total']?></b></div><?php endforeach; if(!$sources): ?><div class="empty">No data yet.</div><?php endif; ?></div></div></div>
<div class="box"><h2>Recent page activity</h2><?php if(!$recent): ?><div class="empty">No recent activity.</div><?php else: ?><div class="tablewrap"><table class="table"><thead><tr><th>Page</th><th>Device</th><th>Referrer</th><th>Time</th></tr></thead><tbody><?php foreach($recent as $r): ?><tr><td><?=$esc($r['page_path'])?></td><td><?=$esc($r['device'])?></td><td><?=$esc($r['referrer_host'] ?: 'Direct')?></td><td><?=$esc($r['viewed_at'])?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
</div><script src="/assets/js/mobile-cards.js?v=2" defer></script></body></html>