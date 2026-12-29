<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Lightweight database connection: keep the 20-second heartbeat inexpensive.
if (!is_file(__DIR__ . '/config.php')) {
    http_response_code(503);
    echo json_encode(['ok'=>false,'reason'=>'configuration_unavailable']);
    exit;
}
require_once __DIR__ . '/config.php';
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
    echo json_encode(['ok'=>false]);
    exit;
}
$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '{}', true);
if (!is_array($data)) $data = [];

$path = (string)($data['path'] ?? '/');
$path = parse_url($path, PHP_URL_PATH) ?: '/';
$path = '/' . ltrim(substr($path, 0, 255), '/');

// Internal admin/PIMS traffic and static assets never enter public analytics.
if (str_starts_with($path, '/admin/') || str_starts_with($path, '/pims/')
    || $path === '/analytics-track.php'
    || preg_match('/\.(css|js|png|jpg|jpeg|gif|svg|ico|woff2?)$/i', $path)) {
    echo json_encode(['ok'=>true,'ignored'=>true]);
    exit;
}

$event = (string)($data['event'] ?? 'view');
if (!in_array($event, ['view','heartbeat','duration','event'], true)) $event = 'view';

$visitor = bk_analytics_visitor_id();
$isNewSession = false;
$sessionKey = bk_analytics_session_key($isNewSession);
$title = mb_substr(strip_tags((string)($data['title'] ?? '')), 0, 180);
$referrer = (string)($data['referrer'] ?? '');
$refHost = $referrer !== '' ? strtolower((string)(parse_url($referrer, PHP_URL_HOST) ?: '')) : '';
// Same-site navigation is not an acquisition referral.
if ($refHost === 'billkendra.com' || str_ends_with($refHost, '.billkendra.com')) $refHost = '';
$refHost = mb_substr((string)$refHost, 0, 190);
$source = mb_substr((string)($data['utm_source'] ?? ''), 0, 80);
$medium = mb_substr((string)($data['utm_medium'] ?? ''), 0, 80);
$campaign = mb_substr((string)($data['utm_campaign'] ?? ''), 0, 120);
// Keep the original session attribution on internal page-to-page navigation.
if ($event === 'view' && $source === '' && $medium === '' && $campaign === '' && $refHost === '') {
    $attrib = $db->prepare("SELECT source,medium,campaign,referrer_host FROM bk_page_views
        WHERE visitor_id=? AND session_key=? ORDER BY id ASC LIMIT 1");
    if ($attrib) {
        $attrib->bind_param('ss',$visitor,$sessionKey);
        $attrib->execute();
        $prior = $attrib->get_result()->fetch_assoc();
        $attrib->close();
        if ($prior) {
            $source = (string)($prior['source'] ?? '');
            $medium = (string)($prior['medium'] ?? '');
            $campaign = (string)($prior['campaign'] ?? '');
            $refHost = (string)($prior['referrer_host'] ?? '');
        }
    }
}
$device = in_array(($data['device'] ?? ''), ['mobile','tablet','desktop'], true) ? $data['device'] : 'desktop';
$duration = max(0, min(3600, (int)($data['duration'] ?? 0)));
$screen = (string)($data['screen_resolution'] ?? '');
$screen = preg_match('/^\d{2,5}x\d{2,5}$/', $screen) ? $screen : '';
$language = mb_substr((string)($data['language'] ?? ''), 0, 24);
if (!preg_match('/^[a-zA-Z]{2,3}(?:-[a-zA-Z0-9]{2,8})*$/', $language)) $language = '';
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
$tech = bk_analytics_browser_os($ua);

if ($event === 'view') bk_analytics_setup($db);

$geo = [];
if (in_array($event, ['view','heartbeat','event'], true)) {
    $geo = bk_analytics_get_geo($db, $visitor);
}
$countryCode = (string)($geo['country_code'] ?? '');
$country = (string)($geo['country'] ?? '');
$continent = (string)($geo['continent'] ?? '');
$region = (string)($geo['region'] ?? '');
$city = (string)($geo['city'] ?? '');
$lat = isset($geo['latitude']) && is_numeric($geo['latitude']) ? (float)$geo['latitude'] : null;
$lon = isset($geo['longitude']) && is_numeric($geo['longitude']) ? (float)$geo['longitude'] : null;
$timezone = (string)($geo['timezone'] ?? '');
$browser = $tech['browser'];
$os = $tech['os'];

if ($event === 'duration') {
    $stmt = $db->prepare("UPDATE bk_page_views
        SET duration_seconds=GREATEST(duration_seconds,?)
        WHERE visitor_id=? AND session_key=? AND page_path=?
          AND viewed_at >= (NOW() - INTERVAL 2 HOUR)
        ORDER BY id DESC LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('isss',$duration,$visitor,$sessionKey,$path);
        $stmt->execute();
        $stmt->close();
    }
    $live = $db->prepare("DELETE FROM bk_analytics_live WHERE visitor_id=? AND session_key=? AND page_path=?");
    if ($live) {
        $live->bind_param('sss',$visitor,$sessionKey,$path);
        $live->execute();
        $live->close();
    }
} elseif ($event === 'view') {
    $stmt = $db->prepare("INSERT INTO bk_page_views
        (visitor_id,session_key,page_path,page_title,referrer_host,source,medium,campaign,device,
         country_code,country,continent,region,city,latitude,longitude,timezone,browser,os,screen_resolution,language)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    if ($stmt) {
        $latValue = $lat === null ? null : (string)$lat;
    $lonValue = $lon === null ? null : (string)$lon;
    $stmt->bind_param('sssssssssssssssssssss',
            $visitor,$sessionKey,$path,$title,$refHost,$source,$medium,$campaign,$device,
            $countryCode,$country,$continent,$region,$city,$latValue,$lonValue,$timezone,$browser,$os,$screen,$language);
        $stmt->execute();
        $stmt->close();
    }

    $eventStmt = $db->prepare("INSERT INTO bk_analytics_events
        (visitor_id,session_key,page_path,event_name,event_params,country_code,country,city,device)
        VALUES (?,?,?,?,?,?,?,?,?)");
    if ($eventStmt) {
        $eventName = 'page_view';
        $eventParams = null;
        $eventStmt->bind_param('sssssssss',$visitor,$sessionKey,$path,$eventName,$eventParams,$countryCode,$country,$city,$device);
        $eventStmt->execute();
        $eventStmt->close();
    }
    if ($isNewSession) {
        $eventName = 'session_start';
        $eventStmt = $db->prepare("INSERT INTO bk_analytics_events
            (visitor_id,session_key,page_path,event_name,event_params,country_code,country,city,device)
            VALUES (?,?,?,?,?,?,?,?,?)");
        if ($eventStmt) {
            $eventStmt->bind_param('sssssssss',$visitor,$sessionKey,$path,$eventName,$eventParams,$countryCode,$country,$city,$device);
            $eventStmt->execute();
            $eventStmt->close();
        }
    }

    $live = $db->prepare("INSERT INTO bk_analytics_live
        (visitor_id,session_key,page_path,page_title,device,country_code,country,continent,region,city,
         latitude,longitude,browser,os,screen_resolution,language,first_seen,last_seen)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())
        ON DUPLICATE KEY UPDATE page_title=VALUES(page_title),device=VALUES(device),
        country_code=VALUES(country_code),country=VALUES(country),continent=VALUES(continent),
        region=VALUES(region),city=VALUES(city),latitude=VALUES(latitude),longitude=VALUES(longitude),
        browser=VALUES(browser),os=VALUES(os),screen_resolution=VALUES(screen_resolution),
        language=VALUES(language),last_seen=NOW()");
    if ($live) {
        $latValue = $lat === null ? null : (string)$lat;
        $lonValue = $lon === null ? null : (string)$lon;
        $live->bind_param('ssssssssssssssss',
            $visitor,$sessionKey,$path,$title,$device,$countryCode,$country,$continent,$region,$city,
            $latValue,$lonValue,$browser,$os,$screen,$language);
        $live->execute();
        $live->close();
    }
} elseif ($event === 'heartbeat') {
    $live = $db->prepare("INSERT INTO bk_analytics_live
        (visitor_id,session_key,page_path,page_title,device,country_code,country,continent,region,city,
         latitude,longitude,browser,os,screen_resolution,language,first_seen,last_seen)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())
        ON DUPLICATE KEY UPDATE page_title=VALUES(page_title),device=VALUES(device),
        country_code=VALUES(country_code),country=VALUES(country),continent=VALUES(continent),
        region=VALUES(region),city=VALUES(city),latitude=VALUES(latitude),longitude=VALUES(longitude),
        browser=VALUES(browser),os=VALUES(os),screen_resolution=VALUES(screen_resolution),
        language=VALUES(language),last_seen=NOW()");
    if ($live) {
        $latValue = $lat === null ? null : (string)$lat;
        $lonValue = $lon === null ? null : (string)$lon;
        $live->bind_param('ssssssssssssssss',
            $visitor,$sessionKey,$path,$title,$device,$countryCode,$country,$continent,$region,$city,
            $latValue,$lonValue,$browser,$os,$screen,$language);
        $live->execute();
        $live->close();
    }
} else {
    // Explicit events are opt-in and carry only a small allow-listed metadata set.
    $allowedEvents = ['outbound_click','file_download','form_submit','scroll_90','user_engagement','custom'];
    $eventName = (string)($data['event_name'] ?? 'custom');
    if (!in_array($eventName,$allowedEvents,true)) $eventName='custom';
    $rawParams = is_array($data['event_params'] ?? null) ? $data['event_params'] : [];
    $safeParams = [];
    foreach (['host','file_type','form_id','element'] as $key) {
        if (isset($rawParams[$key]) && is_scalar($rawParams[$key])) {
            $safeParams[$key] = mb_substr(strip_tags((string)$rawParams[$key]),0,120);
        }
    }
    $eventParams = $safeParams ? json_encode($safeParams,JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE) : null;
    $eventStmt = $db->prepare("INSERT INTO bk_analytics_events
        (visitor_id,session_key,page_path,event_name,event_params,country_code,country,city,device)
        VALUES (?,?,?,?,?,?,?,?,?)");
    if ($eventStmt) {
        $eventStmt->bind_param('sssssssss',$visitor,$sessionKey,$path,$eventName,$eventParams,$countryCode,$country,$city,$device);
        $eventStmt->execute();
        $eventStmt->close();
    }
}

echo json_encode(['ok'=>true]);
