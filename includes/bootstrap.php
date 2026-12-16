<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params(['httponly'=>true,'secure'=>$secure,'samesite'=>'Lax','path'=>'/']);
    session_start();
}
date_default_timezone_set('Asia/Kolkata');

$configFile = dirname(__DIR__) . '/config.php';
if (!is_file($configFile)) {
    http_response_code(503);
    exit('BillKendra setup required: create config.php from config.example.php and add your Hostinger database credentials.');
}
require_once $configFile;

foreach (['BK_DB_HOST','BK_DB_NAME','BK_DB_USER','BK_DB_PASS'] as $key) {
    if (!defined($key)) { http_response_code(503); exit('Database configuration is incomplete.'); }
}
mysqli_report(MYSQLI_REPORT_OFF);
$db = new mysqli(BK_DB_HOST, BK_DB_USER, BK_DB_PASS, BK_DB_NAME);
if ($db->connect_errno) { http_response_code(503); exit('Database connection failed. Check config.php database details.'); }
$db->set_charset('utf8mb4');

function bk_db(): mysqli { global $db; return $db; }
function bk_e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function bk_csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function bk_verify_csrf(): bool {
    return isset($_POST['csrf_token'], $_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token']);
}
function bk_redirect(string $path): never { header('Location: ' . $path); exit; }
function bk_user(): ?array { return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null; }
function bk_require_login(): array {
    $user = bk_user();
    if (!$user) bk_redirect('/login.php');
    return $user;
}
function bk_auth_schema(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS bk_users (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(120) NOT NULL,
      email VARCHAR(190) NOT NULL UNIQUE,
      phone VARCHAR(25) DEFAULT NULL,
      password_hash VARCHAR(255) NOT NULL,
      role ENUM('admin','user') NOT NULL DEFAULT 'user',
      status ENUM('active','blocked') NOT NULL DEFAULT 'active',
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      last_login_at DATETIME DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_businesses (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      user_id BIGINT UNSIGNED NOT NULL,
      business_name VARCHAR(180) NOT NULL,
      business_type VARCHAR(80) DEFAULT NULL,
      phone VARCHAR(25) DEFAULT NULL,
      email VARCHAR(190) DEFAULT NULL,
      gstin VARCHAR(15) DEFAULT NULL,
      address VARCHAR(255) DEFAULT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_business_user (user_id),
      CONSTRAINT fk_bk_business_user FOREIGN KEY (user_id) REFERENCES bk_users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_companies (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      user_id BIGINT UNSIGNED NOT NULL,
      company_name VARCHAR(180) NOT NULL,
      gstin VARCHAR(15) DEFAULT NULL,
      phone VARCHAR(25) DEFAULT NULL,
      email VARCHAR(190) DEFAULT NULL,
      address VARCHAR(255) DEFAULT NULL,
      state VARCHAR(100) DEFAULT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME DEFAULT NULL,
      INDEX idx_company_user (user_id),
      CONSTRAINT fk_bk_company_user FOREIGN KEY (user_id) REFERENCES bk_users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
bk_auth_schema($db);
