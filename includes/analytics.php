<?php
declare(strict_types=1);

/**
 * BillKendra first-party analytics.
 * No third-party tracker, raw IP storage, or personal form data.
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function bk_analytics_db(): ?mysqli {
    static $db = null;
    if ($db instanceof mysqli) return $db;

    $candidates = ['conn', 'mysqli', 'db'];
    foreach ($candidates as $name) {
        if (($GLOBALS[$name] ?? null) instanceof mysqli) {
            $db = $GLOBALS[$name];
            break;
        }
    }
    if (!$db && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        // Analytics currently expects mysqli; avoid silently creating a second connection.
        return null;
    }
    return $db;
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
    $user = $_SESSION['user'] ?? [];
    return !empty($_SESSION['is_admin'])
        || (($_SESSION['role'] ?? '') === 'admin')
        || (is_array($user) && (($user['role'] ?? '') === 'admin' || !empty($user['is_admin'])))
        || (function_exists('bk_is_super_admin') && bk_is_super_admin());
}
