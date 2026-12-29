<?php
declare(strict_types=1);

/**
 * BillKendra first-party website analytics.
 * Stores page paths, page titles, referring host, campaign tags, coarse device,
 * random visitor/session identifiers and approximate duration. Never stores
 * raw IP addresses, query-string values or form contents.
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
        viewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_viewed_at (viewed_at),
        INDEX idx_page_path (page_path),
        INDEX idx_visitor_date (visitor_id, viewed_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $db->query("CREATE TABLE IF NOT EXISTS bk_analytics_live (
        visitor_id CHAR(36) NOT NULL,
        session_key CHAR(64) NOT NULL,
        page_path VARCHAR(255) NOT NULL,
        page_title VARCHAR(180) DEFAULT NULL,
        device VARCHAR(20) NOT NULL DEFAULT 'desktop',
        first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (visitor_id, session_key, page_path),
        INDEX idx_live_seen (last_seen),
        INDEX idx_live_path (page_path, last_seen)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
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

function bk_analytics_admin_allowed(): bool {
    return function_exists('bk_is_super_admin')
        && bk_is_super_admin()
        && (!function_exists('bk_is_staff_session') || !bk_is_staff_session());
}
