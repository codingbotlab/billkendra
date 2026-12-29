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
$fromParam = $from;

function bk_analytics_rows(mysqli $db, string $sql, string $from): array {
    $rows = [];
    $stmt = $db->prepare($sql);
    if (!$stmt) return $rows;
    $stmt->bind_param('s', $from);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        if ($result) while ($row=$result->fetch_assoc()) $rows[]=$row;
    }
    $stmt->close();
    return $rows;
}
function bk_analytics_scalar(mysqli $db, string $sql, string $from): int {
    $stmt = $db->prepare($sql);
    if (!$stmt) return 0;
    $stmt->bind_param('s', $from);
    $stmt->execute();
    $stmt->bind_result($value);
    $stmt->fetch();
    $stmt->close();
    return (int)$value;
}
function bk_analytics_scalar_pair(mysqli $db, string $sql, string $first, string $second): int {
    $stmt = $db->prepare($sql);
    if (!$stmt) return 0;
    $stmt->bind_param('ss', $first, $second);
    $stmt->execute();
    $stmt->bind_result($value);
    $stmt->fetch();
    $stmt->close();
    return (int)$value;
}

function bk_analytics_direct_count(mysqli $db, string $sql): int {
    $value=0;
    $result=$db->query($sql);
    if ($result && ($row=$result->fetch_row())) $value=(int)$row[0];
    if ($result) $result->free();
    return $value;
}

$totals = ['views'=>0,'visitors'=>0,'sessions'=>0,'avg_seconds'=>0,'engaged_sessions'=>0,'engagement_rate'=>0,'bounce_rate'=>0,'views_per_session'=>0,'new_visitors'=>0,'returning_visitors'=>0];
$stmt=$db->prepare("SELECT COUNT(*),COUNT(DISTINCT visitor_id),
    COUNT(DISTINCT CONCAT(visitor_id,':',session_key)),
    ROUND(AVG(NULLIF(duration_seconds,0)))
    FROM bk_page_views WHERE viewed_at>=?");
if($stmt){
    $stmt->bind_param('s',$from);
    if($stmt->execute()){
        $stmt->bind_result($views,$visitors,$sessions,$avg);
        if($stmt->fetch()){
            $totals['views']=(int)$views;
            $totals['visitors']=(int)$visitors;
            $totals['sessions']=(int)$sessions;
            $totals['avg_seconds']=(int)$avg;
        }
    }
    $stmt->close();
}
$totals['engaged_sessions']=bk_analytics_scalar($db,
    "SELECT COUNT(*) FROM (
        SELECT visitor_id,session_key
        FROM bk_page_views WHERE viewed_at>=?
        GROUP BY visitor_id,session_key
        HAVING COUNT(*)>=2 OR SUM(duration_seconds)>=10
    ) engaged_sessions",$from);
if($totals['sessions']>0){
    $totals['engagement_rate']=round($totals['engaged_sessions']/$totals['sessions']*100,1);
    $totals['bounce_rate']=round(max(0,$totals['sessions']-$totals['engaged_sessions'])/$totals['sessions']*100,1);
    $totals['views_per_session']=round($totals['views']/$totals['sessions'],2);
}
$totals['new_visitors']=bk_analytics_scalar_pair($db,
    "SELECT COUNT(DISTINCT p.visitor_id) FROM bk_page_views p
     WHERE p.viewed_at>=? AND NOT EXISTS (
       SELECT 1 FROM bk_page_views old
       WHERE old.visitor_id=p.visitor_id AND old.viewed_at<?
     )",$from,$from);
$totals['returning_visitors']=max(0,$totals['visitors']-$totals['new_visitors']);

$daily=bk_analytics_rows($db,
    "SELECT DATE(viewed_at) AS period,COUNT(*) AS views,
        COUNT(DISTINCT visitor_id) AS visitors,
        COUNT(DISTINCT CONCAT(visitor_id,':',session_key)) AS sessions
     FROM bk_page_views WHERE viewed_at>=?
     GROUP BY DATE(viewed_at) ORDER BY period",$from);

$minuteSeries=[];
$minuteResult=$db->query("SELECT DATE_FORMAT(viewed_at,'%H:%i') AS period,
    COUNT(*) AS views,COUNT(DISTINCT visitor_id) AS visitors
    FROM bk_page_views WHERE viewed_at>=NOW()-INTERVAL 30 MINUTE
    GROUP BY DATE_FORMAT(viewed_at,'%Y-%m-%d %H:%i')
    ORDER BY MIN(viewed_at)");
if($minuteResult){while($row=$minuteResult->fetch_assoc())$minuteSeries[]=$row;$minuteResult->free();}

$pages=bk_analytics_rows($db,
    "SELECT page_path,MAX(page_title) AS page_title,COUNT(*) AS views,
        COUNT(DISTINCT visitor_id) AS visitors,
        COUNT(DISTINCT CONCAT(visitor_id,':',session_key)) AS sessions,
        ROUND(AVG(NULLIF(duration_seconds,0))) AS avg_seconds
     FROM bk_page_views WHERE viewed_at>=?
     GROUP BY page_path ORDER BY views DESC LIMIT 250",$from);

$landing=bk_analytics_rows($db,
    "SELECT p.page_path,MAX(p.page_title) AS page_title,COUNT(*) AS sessions
     FROM bk_page_views p
     INNER JOIN (
       SELECT visitor_id,session_key,MIN(id) AS first_id
       FROM bk_page_views WHERE viewed_at>=?
       GROUP BY visitor_id,session_key
     ) first_page ON first_page.first_id=p.id
     GROUP BY p.page_path ORDER BY sessions DESC LIMIT 30",$from);
$exits=bk_analytics_rows($db,
    "SELECT p.page_path,MAX(p.page_title) AS page_title,COUNT(*) AS exits
     FROM bk_page_views p
     INNER JOIN (
       SELECT visitor_id,session_key,MAX(id) AS last_id
       FROM bk_page_views WHERE viewed_at>=?
       GROUP BY visitor_id,session_key
     ) last_page ON last_page.last_id=p.id
     GROUP BY p.page_path ORDER BY exits DESC LIMIT 30",$from);

$devices=bk_analytics_rows($db,
    "SELECT device,COUNT(*) AS total,COUNT(DISTINCT visitor_id) AS visitors
     FROM bk_page_views WHERE viewed_at>=? GROUP BY device ORDER BY total DESC",$from);
$browsers=bk_analytics_rows($db,
    "SELECT COALESCE(NULLIF(browser,''),'Other') AS label,COUNT(*) AS total,COUNT(DISTINCT visitor_id) AS visitors
     FROM bk_page_views WHERE viewed_at>=? GROUP BY label ORDER BY total DESC LIMIT 15",$from);
$systems=bk_analytics_rows($db,
    "SELECT COALESCE(NULLIF(os,''),'Other') AS label,COUNT(*) AS total,COUNT(DISTINCT visitor_id) AS visitors
     FROM bk_page_views WHERE viewed_at>=? GROUP BY label ORDER BY total DESC LIMIT 15",$from);
$resolutions=bk_analytics_rows($db,
    "SELECT COALESCE(NULLIF(screen_resolution,''),'Unknown') AS label,COUNT(*) AS total
     FROM bk_page_views WHERE viewed_at>=? GROUP BY label ORDER BY total DESC LIMIT 15",$from);
$languages=bk_analytics_rows($db,
    "SELECT COALESCE(NULLIF(language,''),'Unknown') AS label,COUNT(*) AS total
     FROM bk_page_views WHERE viewed_at>=? GROUP BY label ORDER BY total DESC LIMIT 15",$from);

$countries=bk_analytics_rows($db,
    "SELECT COALESCE(NULLIF(country,''),'Unknown') AS country,
        COALESCE(NULLIF(country_code,''),'') AS country_code,
        COUNT(*) AS views,COUNT(DISTINCT visitor_id) AS visitors,
        COUNT(DISTINCT CONCAT(visitor_id,':',session_key)) AS sessions
     FROM bk_page_views WHERE viewed_at>=?
     GROUP BY country,country_code ORDER BY visitors DESC,views DESC LIMIT 100",$from);
$cities=bk_analytics_rows($db,
    "SELECT COALESCE(NULLIF(country,''),'Unknown') AS country,
        COALESCE(NULLIF(region,''),'') AS region,
        COALESCE(NULLIF(city,''),'Unknown') AS city,
        COUNT(*) AS views,COUNT(DISTINCT visitor_id) AS visitors,
        AVG(latitude) AS latitude,AVG(longitude) AS longitude
     FROM bk_page_views WHERE viewed_at>=?
     GROUP BY country,region,city ORDER BY visitors DESC,views DESC LIMIT 100",$from);
$continents=bk_analytics_rows($db,
    "SELECT COALESCE(NULLIF(continent,''),'Unknown') AS label,
        COUNT(*) AS views,COUNT(DISTINCT visitor_id) AS visitors
     FROM bk_page_views WHERE viewed_at>=? GROUP BY label ORDER BY visitors DESC",$from);
$mapPoints=bk_analytics_rows($db,
    "SELECT COALESCE(NULLIF(city,''),NULLIF(country,''),'Unknown') AS label,
        COALESCE(NULLIF(country,''),'Unknown') AS country,
        AVG(latitude) AS latitude,AVG(longitude) AS longitude,
        COUNT(DISTINCT visitor_id) AS visitors,COUNT(*) AS views
     FROM bk_page_views
     WHERE viewed_at>=? AND latitude IS NOT NULL AND longitude IS NOT NULL
     GROUP BY label,country ORDER BY visitors DESC LIMIT 250",$from);

$channels=bk_analytics_rows($db,
    "SELECT CASE
      WHEN LOWER(COALESCE(medium,'')) IN ('cpc','ppc','paid','paidsearch','paid_search') THEN 'Paid Search'
      WHEN LOWER(COALESCE(medium,'')) IN ('organic') THEN 'Organic Search'
      WHEN LOWER(COALESCE(medium,'')) IN ('social','social-network','social_media','social-media') THEN 'Organic Social'
      WHEN LOWER(COALESCE(medium,'')) IN ('email','e-mail') THEN 'Email'
      WHEN LOWER(COALESCE(medium,'')) IN ('display','banner') THEN 'Display'
      WHEN COALESCE(source,'')<>'' THEN 'Campaign / Other'
      WHEN COALESCE(referrer_host,'')='' OR LOWER(referrer_host)='billkendra.com' OR LOWER(referrer_host) LIKE '%.billkendra.com' THEN 'Direct'
      WHEN LOWER(referrer_host) REGEXP 'google|bing|yahoo|duckduckgo|baidu' THEN 'Organic Search'
      WHEN LOWER(referrer_host) REGEXP 'facebook|instagram|linkedin|twitter|t.co|youtube|pinterest|reddit' THEN 'Organic Social'
      ELSE 'Referral' END AS label,
      COUNT(*) AS views,COUNT(DISTINCT visitor_id) AS visitors
     FROM bk_page_views WHERE viewed_at>=? GROUP BY label ORDER BY visitors DESC,views DESC",$from);
$sources=bk_analytics_rows($db,
    "SELECT COALESCE(NULLIF(source,''),NULLIF(CASE
        WHEN LOWER(COALESCE(referrer_host,''))='billkendra.com' OR LOWER(COALESCE(referrer_host,'')) LIKE '%.billkendra.com' THEN ''
        ELSE referrer_host END,''),'Direct') AS source_name,
        COALESCE(NULLIF(medium,''),'(not set)') AS medium_name,
        COALESCE(NULLIF(campaign,''),'(not set)') AS campaign_name,
        COUNT(*) AS views,COUNT(DISTINCT visitor_id) AS visitors,
        COUNT(DISTINCT CONCAT(visitor_id,':',session_key)) AS sessions
     FROM bk_page_views WHERE viewed_at>=?
     GROUP BY source_name,medium_name,campaign_name
     ORDER BY sessions DESC,views DESC LIMIT 100",$from);
$referrals=bk_analytics_rows($db,
    "SELECT CASE
        WHEN COALESCE(referrer_host,'')='' OR LOWER(referrer_host)='billkendra.com' OR LOWER(referrer_host) LIKE '%.billkendra.com' THEN 'Direct'
        ELSE referrer_host END AS label,
        COUNT(*) AS views,COUNT(DISTINCT visitor_id) AS visitors
     FROM bk_page_views WHERE viewed_at>=?
     GROUP BY label ORDER BY views DESC LIMIT 30",$from);

$events=bk_analytics_rows($db,
    "SELECT event_name AS label,COUNT(*) AS total,COUNT(DISTINCT visitor_id) AS visitors
     FROM bk_analytics_events WHERE viewed_at>=?
     GROUP BY event_name ORDER BY total DESC LIMIT 50",$from);
$eventRecent=bk_analytics_rows($db,
    "SELECT event_name,page_path,device,COALESCE(NULLIF(country,''),'Unknown') AS country,
        COALESCE(NULLIF(city,''),'Unknown') AS city,viewed_at
     FROM bk_analytics_events WHERE viewed_at>=?
     ORDER BY id DESC LIMIT 30",$from);

$recent=bk_analytics_rows($db,
    "SELECT page_path,page_title,device,
        COALESCE(NULLIF(referrer_host,''),'Direct') AS referrer_host,
        COALESCE(NULLIF(country,''),'Unknown') AS country,
        COALESCE(NULLIF(city,''),'Unknown') AS city,viewed_at
     FROM bk_page_views WHERE viewed_at>=? ORDER BY id DESC LIMIT 30",$from);

$activeVisitors=bk_analytics_direct_count($db,
    "SELECT COUNT(DISTINCT visitor_id) FROM bk_analytics_live WHERE last_seen>=NOW()-INTERVAL 65 SECOND");
$activeSessions=bk_analytics_direct_count($db,
    "SELECT COUNT(*) FROM bk_analytics_live WHERE last_seen>=NOW()-INTERVAL 65 SECOND");
$last30=bk_analytics_direct_count($db,
    "SELECT COUNT(*) FROM bk_page_views WHERE viewed_at>=NOW()-INTERVAL 30 MINUTE");
$livePages=[];
$liveResult=$db->query("SELECT page_path,MAX(page_title) AS page_title,
    COUNT(DISTINCT visitor_id) AS visitors,
    GROUP_CONCAT(DISTINCT device ORDER BY device SEPARATOR ', ') AS devices,
    MAX(last_seen) AS last_seen
    FROM bk_analytics_live WHERE last_seen>=NOW()-INTERVAL 65 SECOND
    GROUP BY page_path ORDER BY visitors DESC,last_seen DESC LIMIT 30");
if($liveResult){while($row=$liveResult->fetch_assoc())$livePages[]=$row;$liveResult->free();}
$liveRecent=[];
$liveResult=$db->query("SELECT page_path,page_title,device,
    COALESCE(NULLIF(country,''),'Unknown') AS country,
    COALESCE(NULLIF(city,''),'Unknown') AS city,
    latitude,longitude,last_seen
    FROM bk_analytics_live WHERE last_seen>=NOW()-INTERVAL 65 SECOND
    ORDER BY last_seen DESC LIMIT 50");
if($liveResult){while($row=$liveResult->fetch_assoc())$liveRecent[]=$row;$liveResult->free();}
$liveMap=[];
$liveResult=$db->query("SELECT COALESCE(NULLIF(city,''),NULLIF(country,''),'Unknown') AS label,
    COALESCE(NULLIF(country,''),'Unknown') AS country,
    AVG(latitude) AS latitude,AVG(longitude) AS longitude,
    COUNT(DISTINCT visitor_id) AS visitors
    FROM bk_analytics_live WHERE last_seen>=NOW()-INTERVAL 65 SECOND
    AND latitude IS NOT NULL AND longitude IS NOT NULL
    GROUP BY label,country ORDER BY visitors DESC LIMIT 100");
if($liveResult){while($row=$liveResult->fetch_assoc())$liveMap[]=$row;$liveResult->free();}

// New/returning is based on the first page-view date for the random browser ID.
$db->query("DELETE FROM bk_analytics_live WHERE last_seen<NOW()-INTERVAL 1 DAY");
$locationCoverage=bk_analytics_direct_count($db,
    "SELECT COUNT(DISTINCT visitor_id) FROM bk_page_views WHERE viewed_at>=NOW()-INTERVAL 30 DAY AND country_code IS NOT NULL AND country_code<>''");

echo json_encode([
    'ok'=>true,'range'=>$range,'generated_at'=>date('Y-m-d H:i:s'),
    'totals'=>$totals,'daily'=>$daily,'minute_series'=>$minuteSeries,
    'last_30_minutes'=>$last30,'active_visitors'=>$activeVisitors,'active_sessions'=>$activeSessions,
    'pages'=>$pages,'landing_pages'=>$landing,'exit_pages'=>$exits,
    'devices'=>$devices,'browsers'=>$browsers,'systems'=>$systems,'resolutions'=>$resolutions,'languages'=>$languages,
    'countries'=>$countries,'cities'=>$cities,'continents'=>$continents,'map_points'=>$mapPoints,
    'channels'=>$channels,'sources'=>$sources,'referrals'=>$referrals,
    'events'=>$events,'event_recent'=>$eventRecent,'recent'=>$recent,
    'live_pages'=>$livePages,'live_recent'=>$liveRecent,'live_map'=>$liveMap,
    'location_coverage'=>$locationCoverage
],JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
