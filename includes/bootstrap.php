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

$database_available = false;
$mysqli = null;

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

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $mysqli = new mysqli(
        $config['db_host'],
        $config['db_user'],
        $config['db_pass'],
        $config['db_name'],
        $dbPort
    );
    $mysqli->set_charset('utf8mb4');
    $database_available = true;
} catch (Throwable $e) {
    error_log('BillKendra database connection failed: ' . $e->getMessage());
    $mysqli = null;
    $database_available = false;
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
    if (empty($_SESSION['user_id'])) {
        return;
    }

    $destination = 'app.html';
    global $database_available, $mysqli;
    if ($database_available && $mysqli instanceof mysqli) {
        try {
            $uid = (int)$_SESSION['user_id'];
            $stmt = $mysqli->prepare('SELECT completed FROM onboarding_profiles WHERE user_id = ? LIMIT 1');
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $stmt->bind_result($completed);
            if ($stmt->fetch() && !(bool)$completed) {
                $destination = 'onboarding.php';
            }
            $stmt->close();
        } catch (Throwable $e) {
            // Existing accounts without onboarding data continue to the workspace.
        }
    }

    header('Location: ' . $destination);
    exit;
}
