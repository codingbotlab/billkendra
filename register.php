<?php
require __DIR__ . '/includes/bootstrap.php';
redirect_if_logged_in();
$error='';$name='';$email='';$phone='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$name=trim((string)($_POST['name']??''));$email=strtolower(trim((string)($_POST['email']??'')));$phone=trim((string)($_POST['phone']??''));$password=(string)($_POST['password']??'');$confirm=(string)($_POST['confirm_password']??'');
 if($name===''||strlen($name)>100)$error='Please enter your name.';
 elseif(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190)$error='Please enter a valid email address.';
 elseif(!preg_match('/^[0-9+() -]{8,20}$/',$phone))$error='Please enter a valid mobile number.';
 elseif(strlen($password)<8)$error='Password must be at least 8 characters.';
 elseif($password!==$confirm)$error='Passwords do not match.';
 elseif(!$database_available||!$mysqli)$error='Signup is temporarily unavailable because the database connection is down.';
 else{
  try{
   $mysqli->query("CREATE TABLE IF NOT EXISTS onboarding_profiles (
    user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,current_step TINYINT UNSIGNED NOT NULL DEFAULT 1,completed TINYINT(1) NOT NULL DEFAULT 0,
    data_json LONGTEXT NOT NULL,updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_onboarding_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
   ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
   $mysqli->begin_transaction();
   $hash=password_hash($password,PASSWORD_DEFAULT);$plan='free';$placeholder='My Business';
   $stmt=$mysqli->prepare('INSERT INTO users(name,business_name,email,password_hash,plan) VALUES(?,?,?,?,?)');$stmt->bind_param('sssss',$name,$placeholder,$email,$hash,$plan);$stmt->execute();$uid=(int)$mysqli->insert_id;$stmt->close();
   $initial=json_encode(['business_name'=>'','phone'=>$phone,'email'=>$email],JSON_UNESCAPED_UNICODE);
   $step=1;$done=0;$o=$mysqli->prepare('INSERT INTO onboarding_profiles(user_id,current_step,completed,data_json) VALUES(?,?,?,?)');$o->bind_param('iiis',$uid,$step,$done,$initial);$o->execute();$o->close();
   $mysqli->commit();session_regenerate_id(true);$_SESSION['user_id']=$uid;$_SESSION['user_name']=$name;$_SESSION['business_name']=$placeholder;$_SESSION['plan']='free';
   header('Location: onboarding.php');exit;
  }catch(Throwable $e){try{$mysqli->rollback();}catch(Throwable $ignored){}error_log('BillKendra signup failed: '.$e->getMessage());$error=((string)$e->getCode()==='23000')?'This email is already registered. Please login.':'Account could not be created. Please try again.';}
 }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#111827"><title>Create account — BillKendra</title><style>
*{box-sizing:border-box}body{margin:0;background:#e9edf2;color:#172b42;font:13px Tahoma,Arial,sans-serif;min-height:100vh;display:grid;place-items:center;padding:20px}.card{width:min(100%,470px);background:#f8fafc;border:1px solid #9eacbb;box-shadow:0 12px 38px #15283d20;padding:25px}.logo{font-size:23px;font-weight:bold;color:#173b68;text-decoration:none}.logo span{color:#bf8a25}h1{font-size:21px;margin:22px 0 6px;color:#173b68}.muted{color:#65788d;line-height:1.6}.field{display:block;margin:15px 0 0;font-weight:bold;font-size:12px}.field input{display:block;width:100%;margin-top:6px;padding:10px;border:1px solid #9aa9b8;border-radius:2px;font:13px Tahoma;background:white}.btn{width:100%;margin-top:20px;border:1px solid #748da8;background:linear-gradient(#fff,#d8e3ef);color:#173b68;padding:10px;font:bold 13px Tahoma;cursor:pointer}.error{background:#fff1f0;border:1px solid #edc7c4;color:#a22b25;padding:10px}.foot{text-align:center;margin-top:17px;color:#65788d}a{color:#176da9;text-decoration:none}
</style></head><body><main class="card"><a class="logo" href="index.html">Bill<span>Kendra</span></a><h1>Create your free account</h1><p class="muted">Account banayein. Agle steps mein hum aapke business aur billing ki settings taiyar karenge.</p><?php if($error):?><p class="error"><?=h($error)?></p><?php endif;?><?php if(!$database_available):?><p class="error">Database connection is currently unavailable. Please try again later.</p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><label class="field">Your Name<input name="name" maxlength="100" required value="<?=h($name)?>" autocomplete="name"></label><label class="field">E-Mail Address<input type="email" name="email" maxlength="190" required value="<?=h($email)?>" autocomplete="email"></label><label class="field">Mobile<input type="tel" name="phone" maxlength="20" required value="<?=h($phone)?>" autocomplete="tel"></label><label class="field">Password<input type="password" name="password" minlength="8" required autocomplete="new-password"></label><label class="field">Confirm Password<input type="password" name="confirm_password" minlength="8" required autocomplete="new-password"></label><button class="btn" type="submit" <?=!$database_available?'disabled':''?>>Create Account & Continue →</button></form><div class="foot">Already have an account? <a href="login.php">Login</a></div></main></body></html>