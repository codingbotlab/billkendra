<?php
declare(strict_types=1);

/**
 * BillKendra All Tools Pass.
 * This entitlement is intentionally separate from Billing Pro/Business plans.
 * Paid access remains disabled until an authorised adult/business owner enables
 * the payment and access flags in the private Hostinger config.php.
 */
$bkToolsConfig = dirname(__DIR__, 2) . '/config.php';
if (is_file($bkToolsConfig)) {
    require_once $bkToolsConfig;
}

function bk_tools_pass_payments_enabled(): bool {
    return defined('BK_TOOLS_PASS_PAYMENTS_ENABLED') && BK_TOOLS_PASS_PAYMENTS_ENABLED === true;
}

function bk_tools_pass_access_required(): bool {
    return bk_tools_pass_payments_enabled()
        && defined('BK_TOOLS_PASS_ACCESS_REQUIRED')
        && BK_TOOLS_PASS_ACCESS_REQUIRED === true;
}

function bk_tools_pass_schema(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS bk_tools_pass_settings (
        setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
        setting_value VARCHAR(255) NOT NULL,
        updated_by BIGINT UNSIGNED DEFAULT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $db->query("CREATE TABLE IF NOT EXISTS bk_tools_catalog (
        tool_slug VARCHAR(120) NOT NULL PRIMARY KEY,
        tool_name VARCHAR(180) NOT NULL,
        category VARCHAR(80) NOT NULL DEFAULT '',
        tool_url VARCHAR(255) NOT NULL,
        is_free TINYINT(1) NOT NULL DEFAULT 1,
        price_paise BIGINT UNSIGNED NOT NULL DEFAULT 0,
        price_monthly_paise BIGINT UNSIGNED NOT NULL DEFAULT 0,
        price_6month_paise BIGINT UNSIGNED NOT NULL DEFAULT 0,
        price_yearly_paise BIGINT UNSIGNED NOT NULL DEFAULT 0,
        updated_by BIGINT UNSIGNED DEFAULT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_tools_catalog_access (is_free, category)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Upgrade older catalogues using SHOW COLUMNS for MySQL/MariaDB compatibility.
    foreach ([
        'price_monthly_paise' => "ALTER TABLE bk_tools_catalog ADD COLUMN price_monthly_paise BIGINT UNSIGNED NOT NULL DEFAULT 0",
        'price_6month_paise' => "ALTER TABLE bk_tools_catalog ADD COLUMN price_6month_paise BIGINT UNSIGNED NOT NULL DEFAULT 0",
        'price_yearly_paise' => "ALTER TABLE bk_tools_catalog ADD COLUMN price_yearly_paise BIGINT UNSIGNED NOT NULL DEFAULT 0"
    ] as $column => $alterSql) {
        $check = $db->query("SHOW COLUMNS FROM bk_tools_catalog LIKE '".$db->real_escape_string($column)."'");
        if ($check && $check->num_rows === 0) $db->query($alterSql);
        if ($check) $check->free();
    }

    $db->query("CREATE TABLE IF NOT EXISTS bk_tool_access (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        tool_slug VARCHAR(120) NOT NULL,
        plan_term VARCHAR(20) NOT NULL DEFAULT 'monthly',
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        starts_at DATETIME NOT NULL,
        expires_at DATETIME DEFAULT NULL,
        source VARCHAR(20) NOT NULL DEFAULT 'manual',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_tool_access_user (user_id, tool_slug, status, expires_at),
        UNIQUE KEY uq_user_tool_access (user_id, tool_slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $db->query("CREATE TABLE IF NOT EXISTS bk_tools_pass_memberships (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        starts_at DATETIME NOT NULL,
        expires_at DATETIME NOT NULL,
        source VARCHAR(20) NOT NULL DEFAULT 'manual',
        source_order_id BIGINT UNSIGNED DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_tools_membership_user (user_id, status, expires_at),
        UNIQUE KEY uq_tools_membership_order (source_order_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $db->query("CREATE TABLE IF NOT EXISTS bk_tools_pass_orders (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        amount_paise BIGINT UNSIGNED NOT NULL,
        currency CHAR(3) NOT NULL DEFAULT 'INR',
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        gateway VARCHAR(20) NOT NULL DEFAULT 'razorpay',
        gateway_mode VARCHAR(10) DEFAULT NULL,
        gateway_order_id VARCHAR(80) DEFAULT NULL,
        gateway_payment_id VARCHAR(80) DEFAULT NULL,
        receipt VARCHAR(48) NOT NULL UNIQUE,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        paid_at DATETIME DEFAULT NULL,
        INDEX idx_tools_orders_user (user_id, status, created_at),
        UNIQUE KEY uq_tools_gateway_order (gateway_order_id),
        UNIQUE KEY uq_tools_gateway_payment (gateway_payment_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Extend legacy order table for individual tool purchases.
    foreach ([
        'tool_slug' => "ALTER TABLE bk_tools_pass_orders ADD COLUMN tool_slug VARCHAR(120) NOT NULL DEFAULT '' AFTER user_id",
        'plan_term' => "ALTER TABLE bk_tools_pass_orders ADD COLUMN plan_term VARCHAR(20) NOT NULL DEFAULT 'monthly' AFTER tool_slug",
        'duration_months' => "ALTER TABLE bk_tools_pass_orders ADD COLUMN duration_months TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER plan_term"
    ] as $column => $alterSql) {
        $check = $db->query("SHOW COLUMNS FROM bk_tools_pass_orders LIKE '".$db->real_escape_string($column)."'");
        if ($check && $check->num_rows === 0) $db->query($alterSql);
        if ($check) $check->free();
    }

    $db->query("INSERT IGNORE INTO bk_tools_pass_settings (setting_key, setting_value) VALUES
        ('monthly_price_paise', '200'),
        ('access_required', '0')");
}

function bk_tools_pass_setting(mysqli $db, string $key, string $default = ''): string {
    $st = $db->prepare('SELECT setting_value FROM bk_tools_pass_settings WHERE setting_key=? LIMIT 1');
    if (!$st) return $default;
    $st->bind_param('s', $key);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ? (string)$row['setting_value'] : $default;
}

function bk_tools_pass_price_paise(mysqli $db): int {
    $value = (int)bk_tools_pass_setting($db, 'monthly_price_paise', '200');
    return max(100, min(100000000, $value));
}

function bk_tools_pass_active(mysqli $db, int $userId): ?array {
    $st = $db->prepare("SELECT id, starts_at, expires_at FROM bk_tools_pass_memberships
        WHERE user_id=? AND status='active' AND starts_at<=NOW() AND expires_at>NOW()
        ORDER BY expires_at DESC, id DESC LIMIT 1");
    if (!$st) return null;
    $st->bind_param('i', $userId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ?: null;
}

function bk_tools_pass_is_admin(array $user): bool {
    $allowed = defined('BK_SUPER_ADMIN_EMAIL') ? strtolower((string)BK_SUPER_ADMIN_EMAIL) : 'admin@billkendra.com';
    return strtolower((string)($user['email'] ?? '')) === $allowed
        && (string)($user['role'] ?? '') === 'admin';
}

function bk_tools_pass_safe_return(string $candidate): string {
    if ($candidate === '' || $candidate[0] !== '/' || str_starts_with($candidate, '//')) return '/tools/';
    $path = (string)(parse_url($candidate, PHP_URL_PATH) ?? '');
    if (!str_starts_with($path, '/tools/') || str_contains($path, '..')) return '/tools/';
    return $candidate;
}

function bk_tools_pass_require_access(): void {
    // Keep standalone tools isolated from the full billing-app bootstrap.
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    $configFile = dirname(__DIR__, 2) . '/config.php';
    if (!is_file($configFile)) { http_response_code(503); exit('BillKendra configuration is unavailable.'); }
    require_once $configFile;
    foreach (['BK_DB_HOST','BK_DB_NAME','BK_DB_USER','BK_DB_PASS'] as $key) {
        if (!defined($key)) { http_response_code(503); exit('Tool service configuration is incomplete.'); }
    }
    mysqli_report(MYSQLI_REPORT_OFF);
    $db = new mysqli(BK_DB_HOST, BK_DB_USER, BK_DB_PASS, BK_DB_NAME);
    if ($db->connect_errno) { http_response_code(503); exit('Tool service is temporarily unavailable.'); }
    $db->set_charset('utf8mb4');
    bk_tools_pass_schema($db);

    $requestPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '');
    if (str_contains($requestPath, '/tools/extra-tool/')) {
        $toolSlug = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_GET['tool'] ?? '')));
    } else {
        $toolSlug = preg_replace('/[^a-z0-9-]/', '', strtolower(basename(rtrim($requestPath, '/'))));
    }
    if ($toolSlug === '') return;
    $toolCheck = $db->prepare("SELECT is_free FROM bk_tools_catalog WHERE tool_slug=? LIMIT 1");
    if (!$toolCheck) { http_response_code(503); exit('Tool access is temporarily unavailable.'); }
    $toolCheck->bind_param('s', $toolSlug);
    $toolCheck->execute();
    $toolRow = $toolCheck->get_result()->fetch_assoc();
    $toolCheck->close();
    if (!$toolRow || (int)$toolRow['is_free'] === 1) return;

    $user = isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
    if (!$user) {
        $_SESSION['bk_tools_return_to'] = bk_tools_pass_safe_return((string)($_SERVER['REQUEST_URI'] ?? '/tools/'));
        header('Location: /login.php'); exit;
    }
    // Admin preview is opt-in; normal visits must obey the same paid access gate.
    if (bk_tools_pass_is_admin($user) && (string)($_GET['bk_preview'] ?? '') === '1') return;
    $access = $db->prepare("SELECT id FROM bk_tool_access
        WHERE user_id=? AND tool_slug=? AND status='active'
          AND starts_at<=NOW() AND (expires_at IS NULL OR expires_at>NOW()) LIMIT 1");
    if (!$access) { http_response_code(503); exit('Tool access is temporarily unavailable.'); }
    $userId = (int)($user['id'] ?? 0);
    $access->bind_param('is', $userId, $toolSlug);
    $access->execute();
    $hasAccess = (bool)$access->get_result()->fetch_assoc();
    $access->close();
    if (!$hasAccess) {
        $_SESSION['bk_tools_return_to'] = bk_tools_pass_safe_return((string)($_SERVER['REQUEST_URI'] ?? '/tools/'));
        header('Location: /tools/tool-access.php?tool=' . rawurlencode($toolSlug)); exit;
    }
}


/**
 * Standalone Tools pages do not load the main app bootstrap, so attach the
 * same first-party analytics script through this lightweight HTML output hook.
 */
function bk_tools_analytics_output(string $html): string {
    $headers = strtolower(implode(';', headers_list()));
    if (str_contains($headers, 'application/json') || str_contains($headers, 'text/csv')) return $html;

    $path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '');
    if (!str_starts_with($path, '/tools/')) return $html;

    $base = basename($path);
    $excluded = in_array($base, ['checkout.php','payment-verify.php','tool-access.php','pass-admin.php'], true);
    $isHtml = stripos($html, '<body') !== false;
    if (!$isHtml) return $html;

    // Standalone tool pages do not use the main app output pipeline.
    // Keep the Tools Center's own ad slot if it is already present.
    if (!$excluded && stripos($html, 'bk-tools-ad-slot') === false
        && stripos($html, 'bk-global-ad-slot') === false
        && stripos($html, 'bk-global-ad-728x90') === false) {
        $slot = '<div id="bk-global-ad-slot" aria-label="Advertisement"></div>';
        $headerClose = strripos($html, '</header>');
        if ($headerClose !== false) {
            $insertAt = $headerClose + strlen('</header>');
            $html = substr($html, 0, $insertAt) . "\n" . $slot . substr($html, $insertAt);
        } else {
            $bodyOpen = stripos($html, '<body');
            $bodyEnd = $bodyOpen !== false ? strpos($html, '>', $bodyOpen) : false;
            if ($bodyEnd !== false) {
                $insertAt = $bodyEnd + 1;
                $html = substr($html, 0, $insertAt) . "\n" . $slot . substr($html, $insertAt);
            }
        }
        $adScript = '<script src="/assets/js/public-ads.js?v=20261231-1" defer></script>';
        $bodyClose = strripos($html, '</body>');
        if ($bodyClose !== false) $html = substr($html, 0, $bodyClose) . $adScript . "\n" . substr($html, $bodyClose);
    }

    // Most tool pages already include AdSense manually; add it only when absent.
    if (!$excluded && stripos($html, 'adsbygoogle.js?client=ca-pub-2855937003549868') === false) {
        $adsense = '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>';
        $headClose = strripos($html, '</head>');
        if ($headClose !== false) $html = substr($html, 0, $headClose) . $adsense . "\n" . substr($html, $headClose);
    }

    // Use BillKendra's own Admin → Website Analytics tracker, not a GA4 ID.
    if (!$excluded && stripos($html, '/includes/analytics.js') === false) {
        $tag = '<script src="/includes/analytics.js?v=20261231-4" defer></script>';
        $bodyPosition = strripos($html, '</body>');
        $htmlPosition = strripos($html, '</html>');
        if ($bodyPosition !== false) return substr($html, 0, $bodyPosition) . $tag . "\n" . substr($html, $bodyPosition);
        if ($htmlPosition !== false) return substr($html, 0, $htmlPosition) . $tag . "\n" . substr($html, $htmlPosition);
    }

    return $html;
}

if (!defined('BK_TOOLS_ANALYTICS_BUFFER_STARTED')) {
    define('BK_TOOLS_ANALYTICS_BUFFER_STARTED', true);
    ob_start('bk_tools_analytics_output');
}
