<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Kolkata');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('FASHIONBAZZ_SESSID');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/fashionbazz/','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','httponly'=>true,'samesite'=>'Lax']);
    session_start();
}
$config = dirname(__DIR__, 2) . '/config.php';
if (!is_file($config)) { http_response_code(503); exit('Fashion Bazz setup: BillKendra root config.php was not found.'); }
require_once $config;
foreach (['BK_DB_HOST','BK_DB_NAME','BK_DB_USER','BK_DB_PASS'] as $key) {
    if (!defined($key)) { http_response_code(503); exit('Database configuration is incomplete.'); }
}
mysqli_report(MYSQLI_REPORT_OFF);
$db = new mysqli(BK_DB_HOST, BK_DB_USER, BK_DB_PASS, BK_DB_NAME);
if ($db->connect_errno) { http_response_code(503); exit('Fashion Bazz database connection failed.'); }
$db->set_charset('utf8mb4');
function fb_db(): mysqli { global $db; return $db; }
function fb_e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function fb_base(string $path=''): string { return '/fashionbazz/'.ltrim($path,'/'); }
function fb_csrf(): string { if (empty($_SESSION['fb_csrf'])) $_SESSION['fb_csrf']=bin2hex(random_bytes(32)); return $_SESSION['fb_csrf']; }
function fb_check_csrf(): bool { return isset($_POST['csrf'],$_SESSION['fb_csrf']) && hash_equals($_SESSION['fb_csrf'],(string)$_POST['csrf']); }
function fb_admin(): ?array { return isset($_SESSION['fb_admin']) && is_array($_SESSION['fb_admin']) ? $_SESSION['fb_admin'] : null; }
function fb_require_admin(): array { $a=fb_admin(); if (!$a) { header('Location: '.fb_base('admin/')); exit; } return $a; }
function fb_table_exists(string $table): bool { $s=fb_db()->prepare('SHOW TABLES LIKE ?'); $s->bind_param('s',$table); $s->execute(); return (bool)$s->get_result()->num_rows; }
