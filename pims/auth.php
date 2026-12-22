<?php
declare(strict_types=1);
function pims_session_start(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    session_name('PIMSSESSID');
    // Keep PIMS login alive across browser restarts; logout still clears the session.
    $sessionLifetime = 60 * 60 * 24 * 30;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string)$sessionLifetime);
    $scriptDir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
    $cookiePath = '/' . trim($scriptDir, '/') . '/';
    if ($cookiePath === '//') $cookiePath = '/';
    session_set_cookie_params(['lifetime'=>$sessionLifetime,'path'=>$cookiePath,'secure'=>$https,'httponly'=>true,'samesite'=>'Strict']);
    session_start();
}
function pims_config_path(): string { return __DIR__ . '/private-data/pims-config.php'; }
function pims_is_configured(): bool { return is_file(pims_config_path()); }
function pims_config(): array {
    $f=pims_config_path();
    if(!is_file($f))return [];
    $c=require $f;
    return is_array($c)?$c:[];
}
function pims_is_authenticated(): bool {
    pims_session_start();
    return ($_SESSION['pims_authenticated']??false)===true;
}
function pims_require_page(): void {
    if(!pims_is_configured()){header('Location: ./setup.php',true,302);exit;}
    if(!pims_is_authenticated()){header('Location: ./login.php',true,302);exit;}
}
function pims_csrf_token(): string {
    pims_session_start();
    if(empty($_SESSION['pims_csrf']))$_SESSION['pims_csrf']=bin2hex(random_bytes(32));
    return (string)$_SESSION['pims_csrf'];
}
function pims_csrf_valid(mixed $v): bool {
    pims_session_start();
    return is_string($v)&&isset($_SESSION['pims_csrf'])&&hash_equals((string)$_SESSION['pims_csrf'],$v);
}
