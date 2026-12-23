<?php
declare(strict_types=1);

/** Browser/device sessions shared by owner and staff logins under one account. */
function bk_device_schema(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS bk_user_devices (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      selector CHAR(24) NOT NULL UNIQUE,
      token_hash CHAR(64) NOT NULL,
      user_id BIGINT UNSIGNED NOT NULL,
      device_label VARCHAR(190) NOT NULL DEFAULT 'Browser',
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      revoked_at DATETIME DEFAULT NULL,
      INDEX idx_device_user_active(user_id,revoked_at,last_seen_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Capture connection details for the Super Admin's account-security view.
    $ipColumn = $db->query("SHOW COLUMNS FROM bk_user_devices LIKE 'ip_address'");
    if ($ipColumn && $ipColumn->num_rows === 0) $db->query("ALTER TABLE bk_user_devices ADD COLUMN ip_address VARCHAR(45) DEFAULT NULL AFTER device_label");
    $uaColumn = $db->query("SHOW COLUMNS FROM bk_user_devices LIKE 'user_agent'");
    if ($uaColumn && $uaColumn->num_rows === 0) $db->query("ALTER TABLE bk_user_devices ADD COLUMN user_agent VARCHAR(500) DEFAULT NULL AFTER ip_address");
}
function bk_device_cookie_clear(): void {
    setcookie('bk_device','',['expires'=>time()-3600,'path'=>'/','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','httponly'=>true,'samesite'=>'Lax']);
    unset($_COOKIE['bk_device'],$_SESSION['bk_device_selector']);
}
function bk_device_cookie_parts(): ?array {
    $parts=explode(':',(string)($_COOKIE['bk_device']??''),2);
    if(count($parts)!==2||!preg_match('/^[a-f0-9]{24}$/',$parts[0])||!preg_match('/^[a-f0-9]{64}$/',$parts[1]))return null;
    return $parts;
}
function bk_device_limit(mysqli $db,int $userId): int {
    $q=$db->prepare("SELECT COALESCE(NULLIF(p.max_devices,0),CASE s.plan_code WHEN 'pro' THEN 5 WHEN 'business' THEN 10 ELSE 1 END) AS device_limit FROM bk_user_subscriptions s LEFT JOIN bk_plan_catalog p ON p.id=s.plan_id OR p.code=s.plan_code WHERE s.user_id=? AND s.status='active' AND (s.ends_at IS NULL OR s.ends_at>=NOW()) ORDER BY p.id DESC LIMIT 1");
    if($q){$q->bind_param('i',$userId);$q->execute();$r=$q->get_result()->fetch_assoc();$q->close();if($r)return max(1,(int)$r['device_limit']);}
    return 1;
}
function bk_device_label(): string {
    $ua=(string)($_SERVER['HTTP_USER_AGENT']??'Browser');
    $platform=preg_match('/iPad|Tablet/i',$ua)?'Tablet':(preg_match('/iPhone|iPod|Android/i',$ua)?'Mobile':(preg_match('/Windows/i',$ua)?'Windows':(preg_match('/Macintosh|Mac OS/i',$ua)?'Mac':(preg_match('/Linux/i',$ua)?'Linux':'Computer'))));
    $browser=preg_match('/Edg\\//i',$ua)?'Edge':(preg_match('/Firefox\\//i',$ua)?'Firefox':(preg_match('/Chrome\\//i',$ua)?'Chrome':(preg_match('/Safari\\//i',$ua)?'Safari':'Browser')));
    return substr($browser.' · '.$platform,0,190);
}
function bk_device_active_count(mysqli $db,int $userId): int {
    $q=$db->prepare("SELECT COUNT(*) AS n FROM bk_user_devices WHERE user_id=? AND revoked_at IS NULL");
    if(!$q)return 0;$q->bind_param('i',$userId);$q->execute();$r=$q->get_result()->fetch_assoc();$q->close();return (int)($r['n']??0);
}
function bk_device_current_valid(int $userId): bool {
    $db=bk_db();$limit=bk_device_limit($db,$userId);$active=[];
    $list=$db->prepare("SELECT selector FROM bk_user_devices WHERE user_id=? AND revoked_at IS NULL ORDER BY last_seen_at DESC,created_at DESC");
    if($list){$list->bind_param('i',$userId);$list->execute();$rows=$list->get_result();while($item=$rows->fetch_assoc())$active[]=(string)$item['selector'];$list->close();}
    if(count($active)>$limit){$revoke=$db->prepare("UPDATE bk_user_devices SET revoked_at=NOW() WHERE selector=? AND user_id=? AND revoked_at IS NULL");if($revoke){foreach(array_slice($active,$limit) as $old){$revoke->bind_param('si',$old,$userId);$revoke->execute();}$revoke->close();}}
    $parts=bk_device_cookie_parts();if(!$parts)return false;
    [$selector,$validator]=$parts;
    $q=$db->prepare("SELECT user_id,token_hash FROM bk_user_devices WHERE selector=? AND revoked_at IS NULL LIMIT 1");
    if(!$q)return false;$q->bind_param('s',$selector);$q->execute();$r=$q->get_result()->fetch_assoc();$q->close();
    if(!$r||(int)$r['user_id']!==$userId||!hash_equals((string)$r['token_hash'],hash('sha256',$validator)))return false;
    $_SESSION['bk_device_selector']=$selector;
    $ip=substr((string)($_SERVER['REMOTE_ADDR']??''),0,45);
    $ua=substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,500);
    $up=$db->prepare("UPDATE bk_user_devices SET last_seen_at=NOW(),ip_address=?,user_agent=? WHERE selector=?");if($up){$up->bind_param('sss',$ip,$ua,$selector);$up->execute();$up->close();}
    return true;
}
function bk_device_issue(int $userId,bool $replaceOld=false): void {
    $db=bk_db();$parts=bk_device_cookie_parts();$selector=null;
    if($parts){[$oldSelector,$validator]=$parts;$q=$db->prepare("SELECT user_id,token_hash FROM bk_user_devices WHERE selector=? AND revoked_at IS NULL LIMIT 1");if($q){$q->bind_param('s',$oldSelector);$q->execute();$r=$q->get_result()->fetch_assoc();$q->close();if($r&&(int)$r['user_id']===$userId&&hash_equals((string)$r['token_hash'],hash('sha256',$validator)))$selector=$oldSelector;}}
    if($selector!==null){$_SESSION['bk_device_selector']=$selector;return;}
    $limit=bk_device_limit($db,$userId);$count=bk_device_active_count($db,$userId);
    if($count >= $limit){
        if(!$replaceOld)throw new RuntimeException('DEVICE_LIMIT');
        if($limit===1){$q=$db->prepare("UPDATE bk_user_devices SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL");if($q){$q->bind_param('i',$userId);$q->execute();$q->close();}}
        else {$q=$db->prepare("UPDATE bk_user_devices SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL ORDER BY last_seen_at ASC LIMIT 1");if($q){$q->bind_param('i',$userId);$q->execute();$q->close();}}
    }
    $selector=bin2hex(random_bytes(12));$validator=bin2hex(random_bytes(32));$hash=hash('sha256',$validator);
    $ua=bk_device_label();
    $ip=substr((string)($_SERVER['REMOTE_ADDR']??''),0,45);
    $userAgent=substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,500);
    $q=$db->prepare("INSERT INTO bk_user_devices(selector,token_hash,user_id,device_label,ip_address,user_agent) VALUES(?,?,?,?,?,?)");
    if(!$q)throw new RuntimeException('Could not register this device. Please try again.');
    $q->bind_param('ssisss',$selector,$hash,$userId,$ua,$ip,$userAgent);$q->execute();$q->close();
    $expires=time()+31536000;$secure=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';
    setcookie('bk_device',$selector.':'.$validator,['expires'=>$expires,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
    $_COOKIE['bk_device']=$selector.':'.$validator;$_SESSION['bk_device_selector']=$selector;
}
function bk_device_require_current(): void {
    $user=bk_user();if(!$user)return;
    if(!bk_device_current_valid((int)$user['id'])){
        $_SESSION=[];bk_device_cookie_clear();
        bk_redirect('/login.php?device=revoked');
    }
}
