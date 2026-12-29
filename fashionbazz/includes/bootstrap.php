<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('FASHIONBAZZ_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/fashionbazz/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

mysqli_report(MYSQLI_REPORT_OFF);
$config = dirname(__DIR__, 2) . '/config.php';

try {
    if (!is_file($config)) {
        throw new RuntimeException('Root config.php is missing.');
    }

    require_once $config;

    foreach (['BK_DB_HOST', 'BK_DB_NAME', 'BK_DB_USER', 'BK_DB_PASS'] as $key) {
        if (!defined($key)) {
            throw new RuntimeException('Required database configuration is missing: ' . $key);
        }
    }

    $db = new mysqli(BK_DB_HOST, BK_DB_USER, BK_DB_PASS, BK_DB_NAME);
    if ($db->connect_errno) {
        throw new RuntimeException('Database connection failed: ' . $db->connect_error);
    }
    if (!$db->set_charset('utf8mb4')) {
        throw new RuntimeException('Could not set database character encoding.');
    }
} catch (Throwable $e) {
    error_log('[Fashion Bazz bootstrap] ' . $e->getMessage());
    http_response_code(503);
    exit('Fashion Bazz is temporarily unavailable. Please check the PHP error log in Hostinger.');
}

function fb_db(): mysqli { global $db; return $db; }
function fb_e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function fb_base(string $path = ''): string { return '/fashionbazz/' . ltrim($path, '/'); }
function fb_csrf(): string {
    if (empty($_SESSION['fb_csrf'])) $_SESSION['fb_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['fb_csrf'];
}
function fb_check_csrf(): bool {
    return isset($_POST['csrf'], $_SESSION['fb_csrf']) &&
        hash_equals($_SESSION['fb_csrf'], (string)$_POST['csrf']);
}
function fb_admin(): ?array {
    return isset($_SESSION['fb_admin']) && is_array($_SESSION['fb_admin']) ? $_SESSION['fb_admin'] : null;
}
function fb_require_admin(): array {
    $admin = fb_admin();
    if (!$admin) {
        header('Location: ' . fb_base('admin/'));
        exit;
    }
    return $admin;
}
function fb_table_exists(string $table): bool {
    $stmt = fb_db()->prepare('SHOW TABLES LIKE ?');
    if (!$stmt) return false;
    $stmt->bind_param('s', $table);
    if (!$stmt->execute()) return false;
    $stmt->store_result();
    return $stmt->num_rows > 0;
}
