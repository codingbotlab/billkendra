<?php
declare(strict_types=1);

/**
 * BillKendra first-party analytics.
 * Stores pseudonymous visitor/session IDs, page/event metadata and approximate
 * IP geolocation. Raw IP addresses and form contents are never stored here.
 */

function bk_analytics_db(): ?mysqli {
    if (function_exists('bk_db')) {
        $db = bk_db();
        return $db instanceof mysqli ? $db : null;
    }
    foreach (['conn', 'mysqli', 'db'] as $name) {
        if (($GLOBALS[$name] ?? null) instanceof mysqli) return $GLOBALS[$name];
    }
    return null;
}

function bk_analytics_setup(mysqli $db): void {
    static $ready = false;
    if ($ready) return;

    // The schema-version record prevents a full set of SHOW/ALTER queries on every page view.
    $db->query("CREATE TABLE IF NOT EXISTS bk_analytics_schema (
        id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
        version INT UNSIGNED NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("INSERT IGNORE INTO bk_analytics_schema (id,version) VALUES (1,0)");
    $schemaVersion = 0;
    $versionResult = $db->query("SELECT version FROM bk_analytics_schema WHERE id=1 LIMIT 1");
    if ($versionResult && ($versionRow=$versionResult->fetch_assoc())) $schemaVersion=(int)$versionRow['version'];
    if ($versionResult) $versionResult->free();
    if ($schemaVersion >= 3) { $ready = true; return; }

    $db->query("CREATE TABLE IF NOT EXISTS bk_page_views (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        visitor_id CHAR(36) NOT NULL,
        session_key CHAR(64) NOT NULL,
        page_path VARCHAR(255) NOT NULL,
        page_title VARCHAR(180) DEFAULT NULL,
        referrer_host VARCHAR(190) DEFAULT NULL,
        source VARCHAR(80) DEFAULT NULL,
        medium VARCHAR(80) DEFAULT NULL,
        campaign VARCHAR(120) DEFAULT NULL,
        device VARCHAR(20) NOT NULL DEFAULT 'desktop',
        duration_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        country_code CHAR(2) DEFAULT NULL,
        country VARCHAR(100) DEFAULT NULL,
        continent VARCHAR(60) DEFAULT NULL,
        region VARCHAR(120) DEFAULT NULL,
        city VARCHAR(120) DEFAULT NULL,
        latitude DECIMAL(10,7) DEFAULT NULL,
        longitude DECIMAL(10,7) DEFAULT NULL,
        timezone VARCHAR(80) DEFAULT NULL,
        browser VARCHAR(60) DEFAULT NULL,
        os VARCHAR(60) DEFAULT NULL,
        screen_resolution VARCHAR(20) DEFAULT NULL,
        language VARCHAR(24) DEFAULT NULL,
        viewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_viewed_at (viewed_at),
        INDEX idx_page_path (page_path),
        INDEX idx_visitor_date (visitor_id, viewed_at),
        INDEX idx_geo_country (country_code, viewed_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pageColumns = [
        'country_code'=>"ALTER TABLE bk_page_views ADD COLUMN country_code CHAR(2) DEFAULT NULL",
        'country'=>"ALTER TABLE bk_page_views ADD COLUMN country VARCHAR(100) DEFAULT NULL",
        'continent'=>"ALTER TABLE bk_page_views ADD COLUMN continent VARCHAR(60) DEFAULT NULL",
        'region'=>"ALTER TABLE bk_page_views ADD COLUMN region VARCHAR(120) DEFAULT NULL",
        'city'=>"ALTER TABLE bk_page_views ADD COLUMN city VARCHAR(120) DEFAULT NULL",
        'latitude'=>"ALTER TABLE bk_page_views ADD COLUMN latitude DECIMAL(10,7) DEFAULT NULL",
        'longitude'=>"ALTER TABLE bk_page_views ADD COLUMN longitude DECIMAL(10,7) DEFAULT NULL",
        'timezone'=>"ALTER TABLE bk_page_views ADD COLUMN timezone VARCHAR(80) DEFAULT NULL",
        'browser'=>"ALTER TABLE bk_page_views ADD COLUMN browser VARCHAR(60) DEFAULT NULL",
        'os'=>"ALTER TABLE bk_page_views ADD COLUMN os VARCHAR(60) DEFAULT NULL",
        'screen_resolution'=>"ALTER TABLE bk_page_views ADD COLUMN screen_resolution VARCHAR(20) DEFAULT NULL",
        'language'=>"ALTER TABLE bk_page_views ADD COLUMN language VARCHAR(24) DEFAULT NULL"
    ];
    foreach ($pageColumns as $column=>$sql) {
        $check = $db->query("SHOW COLUMNS FROM bk_page_views LIKE '".$db->real_escape_string($column)."'");
        if ($check && $check->num_rows === 0) $db->query($sql);
        if ($check) $check->free();
    }

    $db->query("CREATE TABLE IF NOT EXISTS bk_analytics_live (
        visitor_id CHAR(36) NOT NULL,
        session_key CHAR(64) NOT NULL,
        page_path VARCHAR(255) NOT NULL,
        page_title VARCHAR(180) DEFAULT NULL,
        device VARCHAR(20) NOT NULL DEFAULT 'desktop',
        country_code CHAR(2) DEFAULT NULL,
        country VARCHAR(100) DEFAULT NULL,
        continent VARCHAR(60) DEFAULT NULL,
        region VARCHAR(120) DEFAULT NULL,
        city VARCHAR(120) DEFAULT NULL,
        latitude DECIMAL(10,7) DEFAULT NULL,
        longitude DECIMAL(10,7) DEFAULT NULL,
        browser VARCHAR(60) DEFAULT NULL,
        os VARCHAR(60) DEFAULT NULL,
        screen_resolution VARCHAR(20) DEFAULT NULL,
        language VARCHAR(24) DEFAULT NULL,
        first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (visitor_id, session_key, page_path),
        INDEX idx_live_seen (last_seen),
        INDEX idx_live_path (page_path, last_seen),
        INDEX idx_live_geo (country_code, last_seen)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $liveColumns = [
        'country_code'=>"ALTER TABLE bk_analytics_live ADD COLUMN country_code CHAR(2) DEFAULT NULL",
        'country'=>"ALTER TABLE bk_analytics_live ADD COLUMN country VARCHAR(100) DEFAULT NULL",
        'continent'=>"ALTER TABLE bk_analytics_live ADD COLUMN continent VARCHAR(60) DEFAULT NULL",
        'region'=>"ALTER TABLE bk_analytics_live ADD COLUMN region VARCHAR(120) DEFAULT NULL",
        'city'=>"ALTER TABLE bk_analytics_live ADD COLUMN city VARCHAR(120) DEFAULT NULL",
        'latitude'=>"ALTER TABLE bk_analytics_live ADD COLUMN latitude DECIMAL(10,7) DEFAULT NULL",
        'longitude'=>"ALTER TABLE bk_analytics_live ADD COLUMN longitude DECIMAL(10,7) DEFAULT NULL",
        'browser'=>"ALTER TABLE bk_analytics_live ADD COLUMN browser VARCHAR(60) DEFAULT NULL",
        'os'=>"ALTER TABLE bk_analytics_live ADD COLUMN os VARCHAR(60) DEFAULT NULL",
        'screen_resolution'=>"ALTER TABLE bk_analytics_live ADD COLUMN screen_resolution VARCHAR(20) DEFAULT NULL",
        'language'=>"ALTER TABLE bk_analytics_live ADD COLUMN language VARCHAR(24) DEFAULT NULL"
    ];
    foreach ($liveColumns as $column=>$sql) {
        $check = $db->query("SHOW COLUMNS FROM bk_analytics_live LIKE '".$db->real_escape_string($column)."'");
        if ($check && $check->num_rows === 0) $db->query($sql);
        if ($check) $check->free();
    }

    $db->query("CREATE TABLE IF NOT EXISTS bk_analytics_events (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        visitor_id CHAR(36) NOT NULL,
        session_key CHAR(64) NOT NULL,
        page_path VARCHAR(255) NOT NULL,
        event_name VARCHAR(60) NOT NULL,
        event_params TEXT DEFAULT NULL,
        country_code CHAR(2) DEFAULT NULL,
        country VARCHAR(100) DEFAULT NULL,
        city VARCHAR(120) DEFAULT NULL,
        device VARCHAR(20) NOT NULL DEFAULT 'desktop',
        viewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_event_time (viewed_at),
        INDEX idx_event_name (event_name, viewed_at),
        INDEX idx_event_visitor (visitor_id, viewed_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $db->query("CREATE TABLE IF NOT EXISTS bk_analytics_geo_cache (
        visitor_id CHAR(36) NOT NULL PRIMARY KEY,
        country_code CHAR(2) DEFAULT NULL,
        country VARCHAR(100) DEFAULT NULL,
        continent VARCHAR(60) DEFAULT NULL,
        region VARCHAR(120) DEFAULT NULL,
        city VARCHAR(120) DEFAULT NULL,
        latitude DECIMAL(10,7) DEFAULT NULL,
        longitude DECIMAL(10,7) DEFAULT NULL,
        timezone VARCHAR(80) DEFAULT NULL,
        provider VARCHAR(24) DEFAULT NULL,
        expires_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_geo_expiry (expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $db->query("UPDATE bk_analytics_schema SET version=3 WHERE id=1");
    $ready = true;
}

function bk_analytics_visitor_id(): string {
    $id = $_COOKIE['bk_vid'] ?? '';
    if (!is_string($id) || !preg_match('/^[a-f0-9-]{36}$/i', $id)) {
        $id = sprintf('%04x%04x-%04x-4%03x-%04x-%04x%04x%04x',
            random_int(0, 0xffff), random_int(0, 0xffff),
            random_int(0, 0xffff), random_int(0, 0x0fff),
            random_int(0, 0x3fff) | 0x8000,
            random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
        );
        setcookie('bk_vid', $id, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    }
    return $id;
}

/** A 30-minute idle session, separate from the app's long-lived login session. */
function bk_analytics_session_key(bool &$isNew = false): string {
    $id = $_COOKIE['bk_sid'] ?? '';
    $isNew = !is_string($id) || !preg_match('/^[a-f0-9]{32}$/', $id);
    if ($isNew) $id = bin2hex(random_bytes(16));
    setcookie('bk_sid', $id, [
        'expires' => time() + 1800,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    return hash('sha256', $id);
}

function bk_analytics_public_ip(): string {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    // Use Cloudflare's visitor IP only when the request also carries its edge Ray ID.
    if (!empty($_SERVER['HTTP_CF_RAY']) && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $candidate = trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']);
        if (filter_var($candidate, FILTER_VALIDATE_IP)) $ip = $candidate;
    }
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? $ip : '';
}

function bk_analytics_geo_from_headers(): array {
    $countryCode = strtoupper(trim((string)($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
    $lat = (string)($_SERVER['HTTP_CF_IPLATITUDE'] ?? '');
    $lon = (string)($_SERVER['HTTP_CF_IPLONGITUDE'] ?? '');
    if (empty($_SERVER['HTTP_CF_RAY'])) return [];
    $out = [];
    if (preg_match('/^[A-Z]{2}$/', $countryCode) && !in_array($countryCode, ['XX','T1'], true)) $out['country_code'] = $countryCode;
    foreach ([
        'country'=>'HTTP_CF_IPCOUNTRY_NAME',
        'continent'=>'HTTP_CF_IPCONTINENT',
        'region'=>'HTTP_CF_REGION',
        'city'=>'HTTP_CF_IPCITY',
        'timezone'=>'HTTP_CF_TIMEZONE'
    ] as $key=>$header) {
        $value = trim((string)($_SERVER[$header] ?? ''));
        if ($value !== '') $out[$key] = mb_substr($value, 0, $key === 'city' ? 120 : 100);
    }
    if (is_numeric($lat) && is_numeric($lon)) {
        $out['latitude'] = max(-90, min(90, (float)$lat));
        $out['longitude'] = max(-180, min(180, (float)$lon));
    }
    return $out;
}

function bk_analytics_geo_lookup(string $ip): array {
    if ($ip === '') return [];
    $url = 'https://ipwho.is/' . rawurlencode($ip);
    $body = false;
    $status = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch) {
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT_MS => 900,
                CURLOPT_TIMEOUT_MS => 1600,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT => 'BillKendraAnalytics/1.0'
            ]);
            $body = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        }
    } elseif (ini_get('allow_url_fopen')) {
        $context = stream_context_create([
            'http'=>[
                'method'=>'GET','timeout'=>2,
                'ignore_errors'=>true,
                'header'=>"User-Agent: BillKendraAnalytics/1.0\r\nAccept: application/json\r\n"
            ],
            'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]
        ]);
        $body = @file_get_contents($url,false,$context);
        $status = (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/',$http_response_header[0],$m)) ? (int)$m[1] : 200;
    }
    if (!is_string($body) || $body === '' || $status < 200 || $status >= 300) return [];
    $data = json_decode($body, true);
    if (!is_array($data) || empty($data['success'])) return [];
    $out = [];
    foreach ([
        'country_code'=>'country_code','country'=>'country','continent'=>'continent',
        'region'=>'region','city'=>'city','timezone'=>'timezone'
    ] as $target=>$source) {
        $value = $source === 'timezone' ? ($data['timezone']['id'] ?? '') : ($data[$source] ?? '');
        if (is_string($value) && trim($value) !== '') $out[$target] = mb_substr(trim($value), 0, $target === 'city' ? 120 : 100);
    }
    if (isset($data['latitude'], $data['longitude']) && is_numeric($data['latitude']) && is_numeric($data['longitude'])) {
        $out['latitude'] = max(-90, min(90, (float)$data['latitude']));
        $out['longitude'] = max(-180, min(180, (float)$data['longitude']));
    }
    if (!empty($out['country_code'])) $out['country_code'] = strtoupper($out['country_code']);
    return $out;
}

/** Cache the approximate location by random visitor ID; never persist the IP address. */
function bk_analytics_get_geo(mysqli $db, string $visitorId): array {
    $stmt = $db->prepare("SELECT country_code,country,continent,region,city,latitude,longitude,timezone
        FROM bk_analytics_geo_cache WHERE visitor_id=? AND expires_at>NOW() LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('s', $visitorId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) return $row;
    }

    $geo = bk_analytics_geo_from_headers();
    $provider = $geo ? 'cloudflare' : '';
    if (empty($geo['latitude']) || empty($geo['longitude']) || empty($geo['country'])) {
        $lookup = bk_analytics_geo_lookup(bk_analytics_public_ip());
        if ($lookup) {
            $geo = array_merge($geo, $lookup);
            $provider = 'ipwho.is';
        }
    }
    // Cache failed lookups briefly so visitors do not trigger repeated API calls.
    if (!$geo) $provider = 'unavailable';

    $countryCode = isset($geo['country_code']) ? strtoupper((string)$geo['country_code']) : null;
    // If only Cloudflare's country header is enabled, provide a country-level
    // label and map centroid; do not pretend it is a city-level fix.
    $countryNames = [
        'IN'=>'India','US'=>'United States','GB'=>'United Kingdom','CA'=>'Canada','AU'=>'Australia',
        'DE'=>'Germany','FR'=>'France','NL'=>'Netherlands','SG'=>'Singapore','AE'=>'United Arab Emirates',
        'SA'=>'Saudi Arabia','PK'=>'Pakistan','BD'=>'Bangladesh','NP'=>'Nepal','LK'=>'Sri Lanka',
        'BR'=>'Brazil','JP'=>'Japan','CN'=>'China','KR'=>'South Korea','ID'=>'Indonesia',
        'MY'=>'Malaysia','TH'=>'Thailand','PH'=>'Philippines','VN'=>'Vietnam','NG'=>'Nigeria',
        'ZA'=>'South Africa','KE'=>'Kenya','RU'=>'Russia','TR'=>'Türkiye','IT'=>'Italy',
        'ES'=>'Spain','MX'=>'Mexico','NZ'=>'New Zealand','IE'=>'Ireland','CH'=>'Switzerland',
        'SE'=>'Sweden','NO'=>'Norway','DK'=>'Denmark','PL'=>'Poland','UA'=>'Ukraine'
    ];
    $countryCentroids = [
        'IN'=>[22.5,79.0],'US'=>[39.5,-98.35],'GB'=>[55.4,-3.4],'CA'=>[56.1,-106.3],
        'AU'=>[-25.3,133.8],'DE'=>[51.2,10.4],'FR'=>[46.2,2.2],'NL'=>[52.1,5.3],
        'SG'=>[1.35,103.8],'AE'=>[24.0,54.0],'SA'=>[23.9,45.1],'PK'=>[30.4,69.3],
        'BD'=>[23.7,90.4],'NP'=>[28.4,84.1],'LK'=>[7.9,80.7],'BR'=>[-10.8,-52.9],
        'JP'=>[36.2,138.3],'CN'=>[35.9,104.2],'KR'=>[36.5,127.9],'ID'=>[-2.5,118.0],
        'MY'=>[4.2,102.0],'TH'=>[15.9,100.9],'PH'=>[12.9,121.8],'VN'=>[14.1,108.3],
        'NG'=>[9.1,8.7],'ZA'=>[-30.6,22.9],'KE'=>[0.2,37.9],'RU'=>[61.5,105.3],
        'TR'=>[38.9,35.2],'IT'=>[41.9,12.6],'ES'=>[40.4,-3.7],'MX'=>[23.6,-102.5],
        'NZ'=>[-40.9,174.9],'IE'=>[53.1,-8.2],'CH'=>[46.8,8.2],'SE'=>[60.1,18.6],
        'NO'=>[60.5,8.5],'DK'=>[56.3,9.5],'PL'=>[51.9,19.1],'UA'=>[48.4,31.2]
    ];
    if (($geo['country'] ?? '') === '' && $countryCode && isset($countryNames[$countryCode])) {
        $geo['country'] = $countryNames[$countryCode];
    }
    if (!isset($geo['latitude'],$geo['longitude']) && $countryCode && isset($countryCentroids[$countryCode])) {
        $geo['latitude'] = $countryCentroids[$countryCode][0];
        $geo['longitude'] = $countryCentroids[$countryCode][1];
        if ($provider === 'cloudflare') $provider = 'country-centroid';
    }
    $country = isset($geo['country']) ? (string)$geo['country'] : null;
    $continent = isset($geo['continent']) ? (string)$geo['continent'] : null;
    $region = isset($geo['region']) ? (string)$geo['region'] : null;
    $city = isset($geo['city']) ? (string)$geo['city'] : null;
    $lat = isset($geo['latitude']) ? (string)$geo['latitude'] : null;
    $lon = isset($geo['longitude']) ? (string)$geo['longitude'] : null;
    $timezone = isset($geo['timezone']) ? (string)$geo['timezone'] : null;
    $cacheHours = $geo ? 720 : 6;

    $save = $db->prepare("INSERT INTO bk_analytics_geo_cache
        (visitor_id,country_code,country,continent,region,city,latitude,longitude,timezone,provider,expires_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,DATE_ADD(NOW(), INTERVAL {$cacheHours} HOUR))
        ON DUPLICATE KEY UPDATE country_code=VALUES(country_code),country=VALUES(country),
        continent=VALUES(continent),region=VALUES(region),city=VALUES(city),
        latitude=VALUES(latitude),longitude=VALUES(longitude),timezone=VALUES(timezone),
        provider=VALUES(provider),expires_at=VALUES(expires_at)");
    if ($save) {
        $save->bind_param('ssssssssss', $visitorId,$countryCode,$country,$continent,$region,$city,$lat,$lon,$timezone,$provider);
        $save->execute();
        $save->close();
    }
    return $geo;
}

function bk_analytics_browser_os(string $ua): array {
    $browser = 'Other';
    if (stripos($ua, 'Edg/') !== false) $browser = 'Microsoft Edge';
    elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false) $browser = 'Opera';
    elseif (stripos($ua, 'SamsungBrowser/') !== false) $browser = 'Samsung Internet';
    elseif (stripos($ua, 'Firefox/') !== false) $browser = 'Firefox';
    elseif (stripos($ua, 'CriOS/') !== false || stripos($ua, 'Chrome/') !== false) $browser = 'Chrome';
    elseif (stripos($ua, 'Safari/') !== false) $browser = 'Safari';

    $os = 'Other';
    if (stripos($ua, 'Windows NT') !== false) $os = 'Windows';
    elseif (stripos($ua, 'Android') !== false) $os = 'Android';
    elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false || stripos($ua, 'iPod') !== false) $os = 'iOS';
    elseif (stripos($ua, 'Mac OS X') !== false || stripos($ua, 'Macintosh') !== false) $os = 'macOS';
    elseif (stripos($ua, 'CrOS') !== false) $os = 'ChromeOS';
    elseif (stripos($ua, 'Linux') !== false) $os = 'Linux';
    return ['browser'=>$browser,'os'=>$os];
}

function bk_analytics_admin_allowed(): bool {
    return function_exists('bk_is_super_admin')
        && bk_is_super_admin()
        && (!function_exists('bk_is_staff_session') || !bk_is_staff_session());
}
