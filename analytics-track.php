<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/includes/analytics.php';

// Load the project's DB configuration if present. Analytics never accepts DB credentials from a request.
$config = __DIR__ . '/config.php';
if (is_file($config)) require_once $config;
elseif (is_file(__DIR__ . '/includes/db.php')) require_once __DIR__ . '/includes/db.php';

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

bk_analytics_setup($db);
$visitor = bk_analytics_visitor_id();
$sessionKey = hash('sha256', session_id());
$title = mb_substr(strip_tags((string)($data['title'] ?? '')), 0, 180);
$referrer = (string)($data['referrer'] ?? '');
$refHost = $referrer ? (parse_url($referrer, PHP_URL_HOST) ?: '') : '';
$refHost = mb_substr($refHost, 0, 190);
$source = mb_substr((string)($data['utm_source'] ?? ''), 0, 80);
$medium = mb_substr((string)($data['utm_medium'] ?? ''), 0, 80);
$campaign = mb_substr((string)($data['utm_campaign'] ?? ''), 0, 120);
$device = in_array(($data['device'] ?? ''), ['mobile', 'tablet', 'desktop'], true) ? $data['device'] : 'desktop';
$duration = max(0, min(3600, (int)($data['duration'] ?? 0)));
$event = ($data['event'] ?? 'view') === 'duration' ? 'duration' : 'view';

if ($event === 'duration') {
    $stmt = $db->prepare("UPDATE bk_page_views SET duration_seconds = GREATEST(duration_seconds, ?) WHERE visitor_id = ? AND session_key = ? AND page_path = ? AND viewed_at >= (NOW() - INTERVAL 2 HOUR) ORDER BY id DESC LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('isss', $duration, $visitor, $sessionKey, $path);
        $stmt->execute();
        $stmt->close();
    }
} else {
    $stmt = $db->prepare("INSERT INTO bk_page_views (visitor_id, session_key, page_path, page_title, referrer_host, source, medium, campaign, device) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param('sssssssss', $visitor, $sessionKey, $path, $title, $refHost, $source, $medium, $campaign, $device);
        $stmt->execute();
        $stmt->close();
    }
}

echo json_encode(['ok' => true]);
