<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (!empty($_COOKIE['bk_device'])) {
    $deviceParts=explode(':',(string)$_COOKIE['bk_device'],2);
    if (count($deviceParts)===2 && preg_match('/^[a-f0-9]{24}$/',$deviceParts[0])) {
        $q=bk_db()->prepare('UPDATE bk_user_devices SET revoked_at=NOW() WHERE selector=? AND revoked_at IS NULL');
        if($q){$q->bind_param('s',$deviceParts[0]);$q->execute();$q->close();}
    }
}
bk_device_cookie_clear();
if (!empty($_COOKIE['bk_remember'])) {
    $selector=explode(':',(string)$_COOKIE['bk_remember'],2)[0];
    if (preg_match('/^[a-f0-9]{24}$/',$selector)) {
        $q=bk_db()->prepare('DELETE FROM bk_remember_tokens WHERE selector=?');
        $q->bind_param('s',$selector);$q->execute();$q->close();
    }
}
setcookie('bk_remember','',['expires'=>time()-3600,'path'=>'/','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','httponly'=>true,'samesite'=>'Lax']);
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', ['expires'=>time()-42000,'path'=>$p['path'],'domain'=>$p['domain'],'secure'=>$p['secure'],'httponly'=>$p['httponly'],'samesite'=>'Lax']);
}
session_destroy();
header('Location: /login.php');
exit;
