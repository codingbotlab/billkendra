<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/subscriptions.php';
require_once dirname(__DIR__) . '/includes/analytics.php';

$analyticsUser = function_exists('bk_user') ? bk_user() : null;
if (!$analyticsUser) {
    http_response_code(403);
    echo json_encode(['ok'=>false,'error'=>'login_required']);
    exit;
}
if (function_exists('bk_device_current_valid') && !bk_device_current_valid((int)($analyticsUser['id'] ?? 0))) {
    http_response_code(403);
    echo json_encode(['ok'=>false,'error'=>'device_session_invalid']);
    exit;
}
if (!bk_analytics_admin_allowed()) {
    http_response_code(403);
    echo json_encode(['ok'=>false,'error'=>'forbidden']);
    exit;
}
$db = bk_analytics_db();
if (!$db) {
    http_response_code(503);
    echo json_encode(['ok'=>false,'error'=>'database_unavailable']);
    exit;
}
$range = (string)($_GET['range'] ?? '7');
$days = in_array($range, ['1','7','30','90'], true) ? (int)$range : 7;
$from = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));

function bk_analytics_fetch_rows(mysqli $db, string $sql, string $from): array {
    $rows = [];
    $stmt = $db->prepare($sql);
    if (!$stmt) return $rows;
    $stmt->bind_param('s', $from);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        if ($result) while ($row = $result->fetch_assoc()) $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}
function bk_analytics_fetch_totals(mysqli $db, string $from): array {
    $out = ['views'=>0,'visitors'=>0,'avg_seconds'=>0];
    $stmt = $db->prepare("SELECT COUNT(*), COUNT(DISTINCT visitor_id), ROUND(AVG(NULLIF(duration_seconds,0))) FROM bk_page_views WHERE viewed_at >= ?");
    if ($stmt) {
        $stmt->bind_param('s', $from);
        if ($stmt->execute()) {
            $stmt->bind_result($views,$visitors,$avg);
            if ($stmt->fetch()) $out = ['views'=>(int)$views,'visitors'=>(int)$visitors,'avg_seconds'=>(int)$avg];
        }
        $stmt->close();
    }
    return $out;
}
function bk_analytics_fetch_count(mysqli $db, string $sql): int {
    $value = 0;
    $result = $db->query($sql);
    if ($result && ($row=$result->fetch_row())) $value = (int)$row[0];
    if ($result) $result->free();
    return $value;
}

$totals = bk_analytics_fetch_totals($db, $from);
$pages = bk_analytics_fetch_rows($db,
    "SELECT page_path, MAX(page_title) AS page_title, COUNT(*) AS views,
            COUNT(DISTINCT visitor_id) AS visitors,
            ROUND(AVG(NULLIF(duration_seconds,0))) AS avg_seconds
     FROM bk_page_views WHERE viewed_at >= ?
     GROUP BY page_path ORDER BY views DESC LIMIT 50", $from);
$devices = bk_analytics_fetch_rows($db,
    "SELECT device, COUNT(*) AS total FROM bk_page_views
     WHERE viewed_at >= ? GROUP BY device ORDER BY total DESC", $from);
$sources = bk_analytics_fetch_rows($db,
    "SELECT COALESCE(NULLIF(source,''), NULLIF(referrer_host,''), 'Direct') AS source_name,
            COUNT(*) AS total
     FROM bk_page_views WHERE viewed_at >= ?
     GROUP BY source_name ORDER BY total DESC LIMIT 12", $from);
$recent = bk_analytics_fetch_rows($db,
    "SELECT page_path, page_title, device,
            COALESCE(NULLIF(referrer_host,''),'Direct') AS referrer_host, viewed_at
     FROM bk_page_views WHERE viewed_at >= ?
     ORDER BY id DESC LIMIT 25", $from);

$activeVisitors = bk_analytics_fetch_count($db,
    "SELECT COUNT(DISTINCT visitor_id) FROM bk_analytics_live WHERE last_seen >= (NOW() - INTERVAL 65 SECOND)");
$activeSessions = bk_analytics_fetch_count($db,
    "SELECT COUNT(*) FROM bk_analytics_live WHERE last_seen >= (NOW() - INTERVAL 65 SECOND)");
$last30Minutes = bk_analytics_fetch_count($db,
    "SELECT COUNT(*) FROM bk_page_views WHERE viewed_at >= (NOW() - INTERVAL 30 MINUTE)");

$livePages = [];
$liveResult = $db->query("SELECT page_path, MAX(page_title) AS page_title,
        COUNT(DISTINCT visitor_id) AS visitors,
        GROUP_CONCAT(DISTINCT device ORDER BY device SEPARATOR ', ') AS devices,
        MAX(last_seen) AS last_seen
    FROM bk_analytics_live
    WHERE last_seen >= (NOW() - INTERVAL 65 SECOND)
    GROUP BY page_path ORDER BY visitors DESC, last_seen DESC LIMIT 20");
if ($liveResult) {
    while ($row=$liveResult->fetch_assoc()) $livePages[]=$row;
    $liveResult->free();
}
$liveRecent = [];
$liveRecentResult = $db->query("SELECT page_path, page_title, device, last_seen
    FROM bk_analytics_live
    WHERE last_seen >= (NOW() - INTERVAL 65 SECOND)
    ORDER BY last_seen DESC LIMIT 25");
if ($liveRecentResult) {
    while ($row=$liveRecentResult->fetch_assoc()) $liveRecent[]=$row;
    $liveRecentResult->free();
}

echo json_encode([
    'ok'=>true,
    'range'=>$range,
    'generated_at'=>date('Y-m-d H:i:s'),
    'totals'=>$totals,
    'last_30_minutes'=>$last30Minutes,
    'active_visitors'=>$activeVisitors,
    'active_sessions'=>$activeSessions,
    'pages'=>$pages,
    'devices'=>$devices,
    'sources'=>$sources,
    'recent'=>$recent,
    'live_pages'=>$livePages,
    'live_recent'=>$liveRecent
], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
