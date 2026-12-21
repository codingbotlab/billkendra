<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();
require_once __DIR__.'/includes/support.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'error'=>'POST required']);exit;}
if(!bk_verify_csrf()){http_response_code(403);echo json_encode(['ok'=>false,'error'=>'Session expired']);exit;}
$db=bk_db();
bk_support_schema($db);
bk_support_mark_read($db,(int)$user['id']);
echo json_encode(['ok'=>true,'unread'=>bk_support_unread_count($db,(int)$user['id'])]);
