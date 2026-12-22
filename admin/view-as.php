<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once dirname(__DIR__).'/includes/subscriptions.php';
$db=bk_db();
if($_SERVER['REQUEST_METHOD']!=='POST' || !bk_verify_csrf()){http_response_code(403);exit('Invalid request.');}
$action=(string)($_POST['action']??'');
if($action==='start'){
 if(!bk_is_super_admin()){http_response_code(403);exit('Super Admin access required.');}
 $targetId=(int)($_POST['user_id']??0);
 $st=$db->prepare("SELECT id,name,email,role,status FROM bk_users WHERE id=? AND status='active' AND role='user' LIMIT 1");
 if(!$st){http_response_code(500);exit('User lookup unavailable.');}
 $st->bind_param('i',$targetId);$st->execute();$target=$st->get_result()->fetch_assoc();$st->close();
 if(!$target){http_response_code(404);exit('Active customer account not found.');}
 $adminUser=bk_user();
 $_SESSION['bk_impersonation']=['admin_user'=>$adminUser,'target_user_id'=>$targetId,'started_at'=>time()];
 unset($_SESSION['staff_session'],$_SESSION['bk_business_id'],$_SESSION['bk_branch_id'],$_SESSION['csrf_token']);
 session_regenerate_id(true);
 $_SESSION['user']=['id'=>(int)$target['id'],'name'=>$target['name'],'email'=>$target['email'],'role'=>$target['role']];
 $audit=$db->prepare("INSERT INTO bk_subscription_audit (admin_user_id,target_user_id,action,details) VALUES (?,?, 'view_as_user_started', 'Super Admin entered customer view-as mode.')");
 if($audit){$aid=(int)$adminUser['id'];$audit->bind_param('ii',$aid,$targetId);$audit->execute();$audit->close();}
 header('Location: /dashboard.php');exit;
}
if($action==='stop'){
 $imp=$_SESSION['bk_impersonation']??null;
 if(!is_array($imp)||empty($imp['admin_user'])||!is_array($imp['admin_user'])){http_response_code(403);exit('No active view-as session.');}
 $adminUser=$imp['admin_user'];$targetId=(int)($imp['target_user_id']??0);
 $configured=defined('BK_SUPER_ADMIN_EMAIL')?strtolower(trim((string)BK_SUPER_ADMIN_EMAIL)):'';
 if($configured===''||strtolower((string)($adminUser['email']??''))!==$configured||($adminUser['role']??'')!=='admin'){http_response_code(403);exit('Original administrator session could not be verified.');}
 $audit=$db->prepare("INSERT INTO bk_subscription_audit (admin_user_id,target_user_id,action,details) VALUES (?,?, 'view_as_user_ended', 'Super Admin exited customer view-as mode.')");
 if($audit){$aid=(int)$adminUser['id'];$audit->bind_param('ii',$aid,$targetId);$audit->execute();$audit->close();}
 unset($_SESSION['bk_impersonation'],$_SESSION['bk_business_id'],$_SESSION['bk_branch_id'],$_SESSION['staff_session'],$_SESSION['csrf_token']);
 session_regenerate_id(true);$_SESSION['user']=$adminUser;
 header('Location: /admin/?tab=users');exit;
}
http_response_code(400);exit('Unknown action.');
