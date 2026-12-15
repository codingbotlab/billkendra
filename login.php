<?php
require __DIR__ . '/includes/bootstrap.php';
redirect_if_logged_in();
$error='';$email='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$email=strtolower(trim((string)($_POST['email']??'')));$password=(string)($_POST['password']??'');
 if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$password==='')$error='Enter your email and password.';
 elseif(!$database_available||!$mysqli)$error='Login is temporarily unavailable because the database connection is down. Please try again later.';
 else{
  $stmt=$mysqli->prepare('SELECT id,name,business_name,password_hash,plan,status FROM users WHERE email=? LIMIT 1');$stmt->bind_param('s',$email);$stmt->execute();$stmt->bind_result($userId,$userName,$businessName,$passwordHash,$userPlan,$userStatus);$found=$stmt->fetch();$stmt->close();
  if($found&&$userStatus==='active'&&password_verify($password,$passwordHash)){
   session_regenerate_id(true);$_SESSION['user_id']=(int)$userId;$_SESSION['user_name']=$userName;$_SESSION['business_name']=$businessName;$_SESSION['plan']=$userPlan;
   $complete=false;
   try{$mysqli->query("CREATE TABLE IF NOT EXISTS onboarding_profiles(user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,current_step TINYINT UNSIGNED NOT NULL DEFAULT 1,completed TINYINT(1) NOT NULL DEFAULT 0,data_json LONGTEXT NOT NULL,updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,CONSTRAINT fk_onboarding_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $q=$mysqli->prepare('SELECT completed FROM onboarding_profiles WHERE user_id=? LIMIT 1');$uid=(int)$userId;$q->bind_param('i',$uid);$q->execute();$q->bind_result($done);if($q->fetch())$complete=(bool)$done;else $complete=true;$q->close();
   }catch(Throwable $e){error_log('BillKendra onboarding check failed: '.$e->getMessage());}
   header('Location: '.($complete?'app.html?tab=dashboard':'onboarding.php'));exit;
  }
  $error='Email or password is incorrect.';
 }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login — BillKendra</title><style>
*{box-sizing:border-box}body{margin:0;background:#e9edf2;color:#172b42;font:13px Tahoma,Arial,sans-serif;min-height:100vh;display:grid;place-items:center;padding:20px}.card{width:min(100%,430px);background:#f8fafc;border:1px solid #9eacbb;box-shadow:0 12px 38px #15283d20;padding:26px}.logo{font-size:23px;font-weight:bold;text-decoration:none;color:#173b68}.logo span{color:#bf8a25}h1{font-size:21px;margin:23px 0 6px;color:#173b68}.muted{color:#65788d}.field{display:block;margin:16px 0 0;font-weight:bold;font-size:12px}.field input{display:block;width:100%;margin-top:6px;padding:10px;border:1px solid #9aa9b8;border-radius:2px;font:13px Tahoma}.btn{width:100%;margin-top:22px;border:1px solid #748da8;background:linear-gradient(#fff,#d8e3ef);color:#173b68;padding:10px;font:bold 13px Tahoma;cursor:pointer}.error{background:#fff1f0;border:1px solid #edc7c4;color:#a22b25;padding:10px}.foot{text-align:center;margin-top:18px;color:#65788d}a{color:#176da9;text-decoration:none}
</style></head><body><main class="card"><a class="logo" href="index.html">Bill<span>Kendra</span></a><h1>Welcome back</h1><p class="muted">Login to your business workspace.</p><?php if(!$database_available):?><p class="error">Database connection is currently unavailable. Login will work once the server connection is fixed.</p><?php endif;?><?php if($error):?><p class="error"><?=h($error)?></p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><label class="field">Email address<input type="email" name="email" required autocomplete="username" value="<?=h($email)?>"></label><label class="field">Password<input type="password" name="password" required autocomplete="current-password"></label><button class="btn" type="submit" <?=!$database_available?'disabled':''?>>Login</button></form><div class="foot">New to BillKendra? <a href="register.php">Create an account</a></div></main></body></html>