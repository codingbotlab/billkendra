<?php
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
if (!hash_equals('bkdiag_7f91c2e84a6d3b0f9e52a1c8d6f407b3', (string)($_GET['key'] ?? ''))) {
    http_response_code(404);
    exit("Not found");
}
$file = __DIR__ . '/config.php';
echo "config_file_exists=" . (is_file($file) ? "yes" : "no") . "\n";
if (!is_file($file)) exit;
$c = require $file;
echo "config_is_array=" . (is_array($c) ? "yes" : "no") . "\n";
if (!is_array($c)) exit;
foreach (['db_host','db_name','db_user','db_pass'] as $k) {
    echo $k . "_present=" . (isset($c[$k]) && is_string($c[$k]) && $c[$k] !== "" ? "yes" : "no") . "\n";
}
$pass = (string)($c['db_pass'] ?? '');
echo "password_length=" . strlen($pass) . "\n";
echo "password_is_example_placeholder=" . ($pass === 'YOUR_NEW_DATABASE_PASSWORD' ? "yes" : "no") . "\n";
echo "db_host=" . (string)($c['db_host'] ?? '') . "\n";
echo "db_name=" . (string)($c['db_name'] ?? '') . "\n";
echo "db_user=" . (string)($c['db_user'] ?? '') . "\n";
mysqli_report(MYSQLI_REPORT_OFF);
$m = @mysqli_connect((string)($c['db_host'] ?? ''), (string)($c['db_user'] ?? ''), $pass, (string)($c['db_name'] ?? ''), (int)($c['db_port'] ?? 3306));
if ($m) {
    echo "connection=SUCCESS\n";
    echo "server_version=" . mysqli_get_server_info($m) . "\n";
    mysqli_close($m);
} else {
    echo "connection=FAILED\n";
    echo "mysql_errno=" . mysqli_connect_errno() . "\n";
    echo "mysql_error=" . preg_replace('/[\r\n]+/', ' ', (string)mysqli_connect_error()) . "\n";
}
