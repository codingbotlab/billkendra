<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/analytics.php';

// Load existing DB bootstrap/config when available.
if (is_file(dirname(__DIR__) . '/config.php')) require_once dirname(__DIR__) . '/config.php';
elseif (is_file(dirname(__DIR__) . '/includes/db.php')) require_once dirname(__DIR__) . '/includes/db.php';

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
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>BillKendra Analytics</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f6f2;color:#1b2d24;font:14px system-ui,-apple-system,Segoe UI,sans-serif}.wrap{max-width:1200px;margin:auto;padding:28px 22px}.top{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:25px}.brand{font-size:22px;font-weight:850}.brand span{color:#19704c}.muted{color:#718077}.filters a{display:inline-block;padding:9px 13px;border:1px solid #dce4db;border-radius:8px;margin-left:5px;color:#40534a;text-decoration:none;background:white}.filters a.active{background:#176b4b;color:white;border-color:#176b4b}.cards{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:18px}.card,.box{background:white;border:1px solid #e1e8df;border-radius:12px;padding:20px}.card small{color:#718077}.num{font-size:30px;font-weight:850;margin-top:7px;letter-spacing:-1px}.grid{display:grid;grid-template-columns:1.3fr .7fr;gap:16px}.box{margin-bottom:16px}.box h2{font-size:16px;margin:0 0 16px}.table{width:100%;border-collapse:collapse}.table th,.table td{text-align:left;padding:11px 9px;border-bottom:1px solid #edf0eb;font-size:12px}.table th{color:#7b887f;font-weight:700}.barrow{display:grid;grid-template-columns:100px 1fr 35px;gap:8px;align-items:center;margin:13px 0;font-size:12px}.bar{height:8px;background:#edf2ea;border-radius:8px;overflow:hidden}.bar i{display:block;height:100%;background:#3d9467;border-radius:8px}.empty{color:#89958d;padding:12px 0}@media(max-width:760px){.cards{grid-template-columns:1fr}.grid{grid-template-columns:1fr}.wrap{padding:18px 13px}.table{min-width:560px}.scroll{overflow:auto}}
</style></head><body><div class="wrap">
<div class="top"><div><div class="brand"><span>Bill</span>Kendra / Analytics</div><div class="muted">Private admin report · page-by-page traffic</div></div><div class="filters"><?php foreach(['1'=>'Today','7'=>'7 days','30'=>'30 days','90'=>'90 days'] as $key=>$label): ?><a class="<?= $range===$key?'active':'' ?>" href="?range=<?=$key?>"><?=$label?></a><?php endforeach; ?></div></div>
<div class="cards"><div class="card"><small>Page views</small><div class="num"><?=number_format($views)?></div></div><div class="card"><small>Unique visitors</small><div class="num"><?=number_format($visitors)?></div></div><div class="card"><small>Average time on page</small><div class="num"><?=gmdate('i:s',$avg)?> <span style="font-size:13px;color:#718077">min:sec</span></div></div></div>
<div class="grid"><div class="box"><h2>Page-wise performance</h2><?php if(!$pages): ?><div class="empty">No page activity recorded yet. Add the analytics script to your pages to start collecting visits.</div><?php else: ?><div class="scroll"><table class="table"><thead><tr><th>Page</th><th>Views</th><th>Visitors</th><th>Avg. time</th></tr></thead><tbody><?php foreach($pages as $p): ?><tr><td><?=$esc($p['page_path'])?></td><td><?=number_format((int)$p['views'])?></td><td><?=number_format((int)$p['visitors'])?></td><td><?=gmdate('i:s',(int)$p['avg_seconds'])?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<div><div class="box"><h2>Devices</h2><?php $maxDevice=max(1,...array_map(fn($x)=>(int)$x['total'],$devices)); foreach($devices as $d): ?><div class="barrow"><span><?=$esc(ucfirst($d['device']))?></span><div class="bar"><i style="width:<?=round(100*(int)$d['total']/$maxDevice)?>%"></i></div><b><?=$d['total']?></b></div><?php endforeach; if(!$devices): ?><div class="empty">No data yet.</div><?php endif; ?></div>
<div class="box"><h2>Traffic sources</h2><?php foreach($sources as $s): ?><div class="barrow"><span><?=$esc($s['source_name'])?></span><div class="bar"><i style="width:<?=round(100*(int)$s['total']/max(1,(int)($sources[0]['total']??1)))?>%"></i></div><b><?=$s['total']?></b></div><?php endforeach; if(!$sources): ?><div class="empty">No data yet.</div><?php endif; ?></div></div></div>
<div class="box"><h2>Recent page activity</h2><?php if(!$recent): ?><div class="empty">No recent activity.</div><?php else: ?><div class="scroll"><table class="table"><thead><tr><th>Page</th><th>Device</th><th>Referrer</th><th>Time</th></tr></thead><tbody><?php foreach($recent as $r): ?><tr><td><?=$esc($r['page_path'])?></td><td><?=$esc($r['device'])?></td><td><?=$esc($r['referrer_host'] ?: 'Direct')?></td><td><?=$esc($r['viewed_at'])?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
</div></body></html>
