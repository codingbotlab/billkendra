<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();
require_once __DIR__.'/includes/support.php';
$db=bk_db();
bk_support_schema($db);

$attachmentId=(int)($_GET['id']??0);
if($attachmentId<1){http_response_code(404);exit('Attachment not found.');}
$stmt=$db->prepare("SELECT a.*,t.user_id AS ticket_user_id FROM bk_support_attachments a JOIN bk_support_tickets t ON t.id=a.ticket_id WHERE a.id=? LIMIT 1");
if(!$stmt){http_response_code(503);exit('Attachment is temporarily unavailable.');}
$stmt->bind_param('i',$attachmentId);
$stmt->execute();
$row=$stmt->get_result()->fetch_assoc();
$stmt->close();
if(!$row || ((int)$row['ticket_user_id']!==(int)$user['id'] && !bk_is_super_admin())){http_response_code(404);exit('Attachment not found.');}

$stored=(string)$row['stored_name'];
if(!preg_match('/^[a-f0-9]{48}\.(jpg|jpeg|png|webp|pdf|txt|csv)$/',$stored)){http_response_code(404);exit('Attachment not found.');}
$path=bk_support_attachment_dir().DIRECTORY_SEPARATOR.$stored;
if(!is_file($path) || !is_readable($path)){http_response_code(404);exit('Attachment not found.');}
$name=(string)$row['original_name'];
$name=preg_replace('/[\r\n"\\\\]/','_', $name) ?: 'attachment';
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="'.$name.'"; filename*=UTF-8\'\''.rawurlencode($name));
header('Content-Length: '.(string)filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($path);
exit;
