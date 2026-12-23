<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
pims_session_start();
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'||!pims_csrf_valid($_POST['csrf']??null)){http_response_code(405);exit('Method not allowed');}
$_SESSION=[];
if(ini_get('session.use_cookies')){
    $p=session_get_cookie_params();
    setcookie(session_name(),'', ['expires'=>time()-42000,'path'=>$p['path'],'secure'=>(bool)$p['secure'],'httponly'=>true,'samesite'=>'Strict']);
}
session_destroy();
header('Location: ./login.php',true,303);exit;
