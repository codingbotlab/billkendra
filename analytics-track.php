<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Lightweight session + database bootstrap: heartbeat requests should not run the
// full billing-app schema setup every 20 seconds.
if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params(['lifetime'=>31536000,'httponly'=>true,'secure'=>$secure,'samesite'=>'Lax','path'=>'/']);
    session_start();
}
date_default_timezone_set('Asia/Kolkata');
$configFile = __DIR__ . '/config.php';
if (!is_file($configFile)) {
    http_response_code(503);
    echo json_encode(['ok'=>false,'reason'=>'configuration_unavailable']);
    exit;
}
require_once $configFile;
foreach (['BK_DB_HOST','BK_DB_NAME','BK_DB_USER','BK_DB_PASS'] as $key) {
    if (!defined($key)) {
        http_response_code(503);
        echo json_encode(['ok'=>false,'reason'=>'database_configuration_incomplete']);
        exit;
    }
}
mysqli_report(MYSQLI_REPORT_OFF);
$db = new mysqli(BK_DB_HOST, BK_DB_USER, BK_DB_PASS, BK_DB_NAME);
if ($db->connect_errno) {
    http_response_code(503);
    echo json_encode(['ok'=>false,'reason'=>'database_unavailable']);
    exit;
}
$db->set_charset('utf8mb4');
require_once __DIR__ . '/includes/analytics.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false]);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '{}', true);
if (!is_array($data)) $data = [];

$path = (string)($data['path'] ?? '/');
$path = parse_url($path, PHP_URL_PATH) ?: '/';
$path = '/' . ltrim(substr($path, 0, 255), '/');

// Internal admin pages and the separate PIMS area are not counted as customer traffic.
if (str_starts_with($path, '/admin/') || str_starts_with($path, '/pims/') || $path === '/analytics-track.php') {
    echo json_encode(['ok' => true, 'ignored' => true]);
    exit;
}
if (preg_match('/\.(css|js|png|jpg|jpeg|gif|svg|ico|woff2?)$/i', $path)) {
    echo json_encode(['ok' => true]);
    exit;
}

$db = bk_analytics_db();
if (!$db) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'reason' => 'database_not_configured']);
    exit;
}

$visitor = bk_analytics_visitor_id();
$sessionKey = hash('sha256', session_id());
session_write_close();
$title = mb_substr(strip_tags((string)($data['title'] ?? '')), 0, 180);
$referrer = (string)($data['referrer'] ?? '');
$refHost = $referrer !== '' ? (parse_url($referrer, PHP_URL_HOST) ?: '') : '';
$refHost = mb_substr($refHost, 0, 190);
$source = mb_substr((string)($data['utm_source'] ?? ''), 0, 80);
$medium = mb_substr((string)($data['utm_medium'] ?? ''), 0, 80);
$campaign = mb_substr((string)($data['utm_campaign'] ?? ''), 0, 120);
$device = in_array(($data['device'] ?? ''), ['mobile', 'tablet', 'desktop'], true) ? $data['device'] : 'desktop';
$duration = max(0, min(3600, (int)($data['duration'] ?? 0)));
$event = in_array(($data['event'] ?? 'view'), ['view', 'heartbeat', 'duration'], true) ? $data['event'] : 'view';

if ($event === 'view') {
    // Schema setup and stale-live-row cleanup run on page views, never on heartbeats.
    bk_analytics_setup($db);
    $db->query("DELETE FROM bk_analytics_live WHERE last_seen < (NOW() - INTERVAL 1 DAY) LIMIT 500");
}

if ($event === 'duration') {
    $stmt = $db->prepare("UPDATE bk_page_views
        SET duration_seconds = GREATEST(duration_seconds, ?)
        WHERE visitor_id = ? AND session_key = ? AND page_path = ?
          AND viewed_at >= (NOW() - INTERVAL 2 HOUR)
        ORDER BY id DESC LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('isss', $duration, $visitor, $sessionKey, $path);
        $stmt->execute();
        $stmt->close();
    }

    $live = $db->prepare("DELETE FROM bk_analytics_live WHERE visitor_id=? AND session_key=? AND page_path=?");
    if ($live) {
        $live->bind_param('sss', $visitor, $sessionKey, $path);
        $live->execute();
        $live->close();
    }
} else {
    if ($event === 'view') {
        $stmt = $db->prepare("INSERT INTO bk_page_views
            (visitor_id, session_key, page_path, page_title, referrer_host, source, medium, campaign, device)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param('sssssssss', $visitor, $sessionKey, $path, $title, $refHost, $source, $medium, $campaign, $device);
            $stmt->execute();
            $stmt->close();
        }
    }

    $live = $db->prepare("INSERT INTO bk_analytics_live
        (visitor_id, session_key, page_path, page_title, device, first_seen, last_seen)
        VALUES (?, ?, ?, ?, ?, NOW(), NOW())
        ON DUPLICATE KEY UPDATE page_title=VALUES(page_title), device=VALUES(device), last_seen=NOW()");
    if ($live) {
        $live->bind_param('sssss', $visitor, $sessionKey, $path, $title, $device);
        $live->execute();
        $live->close();
    }
}

echo json_encode(['ok' => true]);
