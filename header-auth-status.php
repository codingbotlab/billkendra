<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$user = bk_user();
$loggedIn = is_array($user) && !empty($user['id']);
echo json_encode([
    'ok' => true,
    'logged_in' => $loggedIn,
    'label' => $loggedIn ? 'Dashboard' : 'Log in',
    'url' => $loggedIn ? '/dashboard.php' : '/login.php'
], JSON_UNESCAPED_SLASHES);
