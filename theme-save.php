<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
$user=bk_require_login();
bk_db()->query("CREATE TABLE IF NOT EXISTS bk_user_themes (user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,settings_json TEXT NOT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,CONSTRAINT fk_bk_theme_user FOREIGN KEY (user_id) REFERENCES bk_users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
header('Content-Type: application/json; charset=utf-8');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Method not allowed']);exit;}
 $raw=file_get_contents('php://input');$data=json_decode($raw,true);
if(!is_array($data)){$data=$_POST;}
$postedToken=(string)($data['csrf_token']??'');
if($postedToken===''||empty($_SESSION['csrf_token'])||!hash_equals((string)$_SESSION['csrf_token'],$postedToken)){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Session expired. Refresh and try again.']);exit;}
$allowed=['primary','accent','page','surface','text','sidebar'];
$settings=[];
$settings['mode']=in_array(($data['mode']??'light'),['light','dark'],true)?$data['mode']:'light';
$defaults=['primary'=>'#176b4b','accent'=>'#2f9b72','page'=>'#f3f6f3','surface'=>'#ffffff','text'=>'#243129','sidebar'=>'#172b25'];
foreach($allowed as $key){$value=(string)($data[$key]??$defaults[$key]);if(!preg_match('/^#[0-9a-fA-F]{6}$/',$value)){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Invalid color value: '.$key]);exit;}$settings[$key]=$value;}
$settings['font']=in_array(($data['font']??'system'),['system','inter','arial','roboto','georgia'],true)?$data['font']:'system';
$settings['fontSize']=in_array((string)($data['fontSize']??'13'),['12','13','14','15','16'],true)?(string)$data['fontSize']:'13';
$settings['density']=in_array(($data['density']??'comfortable'),['compact','comfortable','spacious'],true)?$data['density']:'comfortable';
$settings['radius']=in_array((string)($data['radius']??'8'),['0','4','8','12','16'],true)?(string)$data['radius']:'8';
$json=json_encode($settings,JSON_UNESCAPED_SLASHES);
$uid=(int)$user['id'];$stmt=bk_db()->prepare('INSERT INTO bk_user_themes(user_id,settings_json) VALUES(?,?) ON DUPLICATE KEY UPDATE settings_json=VALUES(settings_json),updated_at=CURRENT_TIMESTAMP');
if(!$stmt){http_response_code(500);echo json_encode(['ok'=>false,'message'=>'Could not prepare theme save.']);exit;}
$stmt->bind_param('is',$uid,$json);$ok=$stmt->execute();$stmt->close();
if(!$ok){http_response_code(500);echo json_encode(['ok'=>false,'message'=>'Could not save theme.']);exit;}
echo json_encode(['ok'=>true,'message'=>'Theme saved for your account.']);
