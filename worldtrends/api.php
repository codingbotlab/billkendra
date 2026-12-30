<?php
declare(strict_types=1);

/*
 * BillKendra World Trends data gateway.
 * Sources:
 * - MET Norway Locationforecast: global weather, CC BY 4.0.
 * - GDELT DOC 2.0: article headlines and source links.
 * - Apple Marketing Tools RSS: Apple Music most-played country charts.
 */
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, max-age=0');

function wt_json(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function wt_cache_dir(): string {
    $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'billkendra_worldtrends_cache';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    return $dir;
}

function wt_cached(string $key, int $ttl, callable $loader): array {
    $file = wt_cache_dir() . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    if (is_file($file) && (time() - (int)@filemtime($file) < $ttl)) {
        $cached = json_decode((string)@file_get_contents($file), true);
        if (is_array($cached)) return $cached;
    }
    $fresh = $loader();
    if (is_array($fresh) && !isset($fresh['error'])) {
        @file_put_contents($file, json_encode($fresh, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
    return is_array($fresh) ? $fresh : ['error' => 'The data provider returned an invalid response.'];
}

function wt_get(string $url, array $headers = [], int $timeout = 14): array {
    $defaultHeaders = [
        'Accept: application/json, application/rss+xml, application/xml, text/xml;q=0.9, */*;q=0.8',
        'User-Agent: BillKendra-WorldTrends/1.0 (+https://billkendra.com/contact.php; admin@billkendra.com)'
    ];
    $headers = array_merge($defaultHeaders, $headers);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 7,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($body === false || $status < 200 || $status >= 300) {
            return ['error' => $error !== '' ? $error : 'Provider HTTP ' . $status, 'status' => $status];
        }
        $decoded = json_decode((string)$body, true);
        if (!is_array($decoded)) return ['error' => 'Could not parse provider response.', 'status' => $status];
        return $decoded;
    }

    $headerText = implode("\r\n", $headers);
    $context = stream_context_create(['http' => [
        'method' => 'GET',
        'header' => $headerText,
        'timeout' => $timeout,
        'ignore_errors' => true
    ], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $body = @file_get_contents($url, false, $context);
    if ($body === false) return ['error' => 'Could not reach the data provider.'];
    $decoded = json_decode($body, true);
    return is_array($decoded) ? $decoded : ['error' => 'Could not parse provider response.'];
}

$mode = strtolower(trim((string)($_GET['mode'] ?? '')));
if ($mode === 'weather') {
    $lat = filter_var($_GET['lat'] ?? null, FILTER_VALIDATE_FLOAT);
    $lon = filter_var($_GET['lon'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($lat === false || $lon === false || $lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
        wt_json(['error' => 'Valid latitude and longitude are required.'], 400);
    }
    // Round coordinates to two decimals to improve cache reuse.
    $lat = round((float)$lat, 2);
    $lon = round((float)$lon, 2);
    $url = 'https://api.met.no/weatherapi/locationforecast/2.0/compact?' . http_build_query(['lat' => $lat, 'lon' => $lon]);
    $result = wt_cached('weather:' . $lat . ':' . $lon, 1800, function () use ($url) {
        $raw = wt_get($url, ['Accept: application/json']);
        if (isset($raw['error'])) return $raw;
        $series = $raw['properties']['timeseries'] ?? [];
        if (!$series || !isset($series[0]['data']['instant']['details'])) {
            return ['error' => 'Weather forecast is not available for this location right now.'];
        }
        $first = $series[0]['data'];
        $details = $first['instant']['details'];
        $next = $first['next_1_hours'] ?? $first['next_6_hours'] ?? $first['next_12_hours'] ?? [];
        $hourly = [];
        $daily = [];
        foreach (array_slice($series, 0, 36) as $point) {
            $d = $point['data']['instant']['details'] ?? [];
            $symbolBlock = $point['data']['next_1_hours'] ?? $point['data']['next_6_hours'] ?? $point['data']['next_12_hours'] ?? [];
            $symbol = $symbolBlock['summary']['symbol_code'] ?? '';
            $timestamp = $point['time'] ?? '';
            $temp = isset($d['air_temperature']) ? (float)$d['air_temperature'] : null;
            $entry = [
                'time' => $timestamp,
                'temperature' => $temp,
                'wind' => isset($d['wind_speed']) ? round((float)$d['wind_speed'], 1) : null,
                'symbol' => $symbol,
                'precipitation' => isset($symbolBlock['details']['precipitation_amount']) ? (float)$symbolBlock['details']['precipitation_amount'] : null
            ];
            $hourly[] = $entry;
            if ($timestamp !== '' && $temp !== null) {
                $date = substr($timestamp, 0, 10);
                if (!isset($daily[$date])) $daily[$date] = ['date' => $date, 'min' => $temp, 'max' => $temp, 'symbol' => $symbol];
                $daily[$date]['min'] = min($daily[$date]['min'], $temp);
                $daily[$date]['max'] = max($daily[$date]['max'], $temp);
                if ($daily[$date]['symbol'] === '' && $symbol !== '') $daily[$date]['symbol'] = $symbol;
            }
        }
        return [
            'provider' => 'MET Norway',
            'license' => 'CC BY 4.0',
            'updated' => gmdate('c'),
            'current' => [
                'time' => $series[0]['time'] ?? gmdate('c'),
                'temperature' => isset($details['air_temperature']) ? round((float)$details['air_temperature'], 1) : null,
                'feelsLike' => isset($details['wind_speed']) && isset($details['air_temperature']) ? round((float)$details['air_temperature'] - min(4, (float)$details['wind_speed'] / 3), 1) : null,
                'humidity' => isset($details['relative_humidity']) ? round((float)$details['relative_humidity']) : null,
                'wind' => isset($details['wind_speed']) ? round((float)$details['wind_speed'], 1) : null,
                'windDirection' => isset($details['wind_from_direction']) ? round((float)$details['wind_from_direction']) : null,
                'symbol' => $next['summary']['symbol_code'] ?? '',
                'precipitation' => isset($next['details']['precipitation_amount']) ? (float)$next['details']['precipitation_amount'] : null
            ],
            'hourly' => $hourly,
            'daily' => array_values($daily)
        ];
    });
    wt_json($result, isset($result['error']) ? 502 : 200);
}

if ($mode === 'geocode') {
    $query = trim((string)($_GET['q'] ?? ''));
    if ($query === '' || strlen($query) > 300) wt_json(['error' => 'Enter a city or place name.'], 400);
    // Nominatim public service policy: no autocomplete and at most one request per second.
    $rateFile = wt_cache_dir() . DIRECTORY_SEPARATOR . 'nominatim_last_request';
    $rateHandle = @fopen($rateFile, 'c+');
    if ($rateHandle) {
        if (flock($rateHandle, LOCK_EX)) {
            rewind($rateHandle);
            $lastRequest = (float)stream_get_contents($rateHandle);
            $wait = 1.05 - (microtime(true) - $lastRequest);
            if ($wait > 0) usleep((int)($wait * 1000000));
            ftruncate($rateHandle, 0);
            rewind($rateHandle);
            fwrite($rateHandle, (string)microtime(true));
            fflush($rateHandle);
            flock($rateHandle, LOCK_UN);
        }
        fclose($rateHandle);
    }
    $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query([
        'q' => $query, 'format' => 'jsonv2', 'limit' => 5, 'addressdetails' => 1
    ]);
    $result = wt_cached('geocode:' . hash('sha256', $query), 86400, function () use ($url) {
        $raw = wt_get($url, ['Accept: application/json', 'Accept-Language: en']);
        if (isset($raw['error'])) return $raw;
        if (!is_array($raw)) return ['error' => 'Place search did not return data.'];
        $items = [];
        foreach ($raw as $row) {
            if (!isset($row['lat'], $row['lon'], $row['display_name'])) continue;
            $items[] = ['name' => (string)$row['display_name'], 'lat' => (float)$row['lat'], 'lon' => (float)$row['lon']];
        }
        return ['results' => $items, 'provider' => 'OpenStreetMap Nominatim'];
    });
    wt_json($result, isset($result['error']) ? 502 : 200);
}

if ($mode === 'news') {
    $topic = strtolower(trim((string)($_GET['topic'] ?? 'world')));
    $topicQueries = [
        'world' => '(world OR global OR international)',
        'india' => 'India',
        'movies' => '(film OR movie OR cinema OR Bollywood OR Hollywood)',
        'sports' => '(sports OR cricket OR football OR tennis)',
        'technology' => '(technology OR artificial intelligence OR smartphone OR cybersecurity)',
        'business' => '(business OR economy OR markets OR finance)',
        'science' => '(science OR space OR climate OR environment)',
        'music' => '(music OR songs OR album OR singer)'
    ];
    if ($topic === 'search') {
        $query = trim((string)($_GET['q'] ?? ''));
        if ($query === '' || strlen($query) > 120) wt_json(['error' => 'Type a topic to search world news.'], 400);
        $query = preg_replace('/[\x00-\x1F\x7F]/u', '', $query);
        $query = str_replace(['{', '}', '"'], [' ', ' ', ' '], $query);
    } else {
        if (!isset($topicQueries[$topic])) wt_json(['error' => 'Unknown news category.'], 400);
        $query = $topicQueries[$topic];
    }
    $url = 'https://api.gdeltproject.org/api/v2/doc/doc?' . http_build_query([
        'query' => $query,
        'mode' => 'artlist',
        'format' => 'json',
        'maxrecords' => 30,
        'timespan' => '48h',
        'sort' => 'DateDesc'
    ]);
    $result = wt_cached('news:' . $topic . ':' . $query, 600, function () use ($url, $topic) {
        $raw = wt_get($url, ['Accept: application/json']);
        if (isset($raw['error'])) return $raw;
        $items = [];
        foreach (($raw['articles'] ?? []) as $article) {
            $link = (string)($article['url'] ?? '');
            if (!preg_match('~^https://~i', $link)) continue;
            $items[] = [
                'title' => (string)($article['title'] ?? 'Untitled story'),
                'url' => $link,
                'source' => (string)($article['domain'] ?? ''),
                'published' => (string)($article['seendate'] ?? ''),
                'country' => (string)($article['sourcecountry'] ?? ''),
                'language' => (string)($article['language'] ?? '')
            ];
        }
        return ['topic' => $topic, 'items' => $items, 'provider' => 'GDELT DOC 2.0', 'window' => 'Last 48 hours', 'updated' => gmdate('c')];
    });
    wt_json($result, isset($result['error']) ? 502 : 200);
}

if ($mode === 'songs') {
    $country = strtolower(trim((string)($_GET['country'] ?? 'in')));
    $allowedCountries = ['in','us','gb','ca','au','jp','kr','de','br','fr','mx','sg'];
    if (!in_array($country, $allowedCountries, true)) $country = 'in';
    $limit = (int)($_GET['limit'] ?? 50);
    $limit = max(10, min(100, $limit));
    $url = 'https://rss.marketingtools.apple.com/api/v2/' . $country . '/music/most-played/' . $limit . '/songs.json';
    $result = wt_cached('apple-songs:' . $country . ':' . $limit, 900, function () use ($url, $country) {
        $raw = wt_get($url, ['Accept: application/json']);
        if (isset($raw['error'])) return $raw;
        $items = [];
        foreach (($raw['feed']['results'] ?? []) as $index => $song) {
            $storeUrl = (string)($song['url'] ?? '');
            if (!preg_match('~^https://music\.apple\.com/~i', $storeUrl)) continue;
            $items[] = [
                'rank' => $index + 1,
                'title' => (string)($song['name'] ?? 'Unknown track'),
                'artist' => (string)($song['artistName'] ?? 'Unknown artist'),
                'url' => $storeUrl,
                'genre' => (string)($song['genres'][0]['name'] ?? '')
            ];
        }
        return ['country' => $country, 'items' => $items, 'provider' => 'Apple Music Top Songs RSS', 'updated' => gmdate('c')];
    });
    wt_json($result, isset($result['error']) ? 502 : 200);
}

wt_json([
    'error' => 'Unknown API mode.',
    'available' => ['weather', 'geocode', 'news', 'songs']
], 404);
