<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();
require_once __DIR__.'/includes/support.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
$db=bk_db();
bk_support_schema($db);
echo json_encode(['ok'=>true,'unread'=>bk_support_unread_count($db,(int)$user['id'])],JSON_UNESCAPED_UNICODE);
