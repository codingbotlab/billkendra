<?php
declare(strict_types=1);

$configFile = dirname(__DIR__) . '/config.php';

if (!is_file($configFile)) {
    http_response_code(503);
    exit('BillKendra setup is incomplete: config.php not found.');
}

$config = require $configFile;

if (!is_array($config)) {
    http_response_code(503);
    exit('BillKendra setup error: invalid config.php.');
}

foreach (['db_host', 'db_name', 'db_user', 'db_pass'] as $key) {
    if (!isset($config[$key]) || !is_string($config[$key]) || $config[$key] === '') {
        http_response_code(503);
        exit('BillKendra setup error: missing database setting.');
    }
}

$dbPort = (int)($config['db_port'] ?? 3306);
if ($dbPort < 1 || $dbPort > 65535) {
    http_response_code(503);
    exit('BillKendra setup error: invalid database port.');
}

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_name('billkendra_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');

try {
    $dsn = 'mysql:host=' . $config['db_host']
        . ';port=' . $dbPort
        . ';dbname=' . $config['db_name']
        . ';charset=utf8mb4';

    $pdo = new PDO(
        $dsn,
        $config['db_user'],
        $config['db_pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 10,
        ]
    );
} catch (Throwable $e) {
    error_log('BillKendra database connection failed: ' . $e->getMessage());
    http_response_code(503);

    if (!empty($config['debug']) && $config['debug'] === true) {
        $detail = htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        exit('BillKendra DEBUG: ' . $detail);
    }

    exit('Database connection failed. Please check Hostinger database settings.');
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verify_csrf(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Session expired. Please go back and try again.');
    }
}

function require_login(): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

function redirect_if_logged_in(): void
{
    if (!empty($_SESSION['user_id'])) {
        header('Location: dashboard.php');
        exit;
    }
}
