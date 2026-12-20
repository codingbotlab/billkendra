<?php
require_once __DIR__.'/includes/bootstrap.php';require_once __DIR__.'/includes/auth-mail.php';
if(bk_user())bk_redirect('/dashboard.php');
if(isset($_GET['restart'])){unset($_SESSION['bk_register'],$_SESSION['bk_register_stage']);bk_redirect('/register.php');}
$pendingPlan=(string)($_GET['plan']??'');$pendingPeriod=(string)($_GET['period']??'');if(preg_match('/^[a-z0-9_-]{2,30}$/',$pendingPlan)&&in_array($pendingPeriod,['monthly','half_yearly','yearly'],true))$_SESSION['bk_pending_checkout']=['plan'=>$pendingPlan,'period'=>$pendingPeriod];
$error='';$success='';$stage=(string)($_SESSION['bk_register_stage']??'details');
$name=trim((string)($_POST['name']??$_SESSION['bk_register']['name']??''));$email=strtolower(trim((string)($_POST['email']??$_SESSION['bk_register']['email']??'')));$phone=trim((string)($_POST['phone']??$_SESSION['bk_register']['phone']??''));
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!bk_verify_csrf())$error='Session expired. Please refresh and try again.';
 else{$action=(string)($_POST['action']??'send');
  if($action==='send'){
   $password=(string)($_POST['password']??'');$confirm=(string)($_POST['confirm_password']??'');
   if(empty($_POST['accept_terms']))$error='Please accept the Terms of Service and Privacy Policy.';
   elseif($name===''||mb_strlen($name)>120)$error='Please enter your name.';
   elseif(!filter_var($email,FILTER_VALIDATE_EMAIL))$error='Please enter a valid email address.';
   elseif(strlen($password)<8)$error='Password must be at least 8 characters.';
   elseif($password!==$confirm)$error='Passwords do not match.';
   else{$q=bk_db()->prepare('SELECT id FROM bk_users WHERE email=? LIMIT 1');$q->bind_param('s',$email);$q->execute();$exists=$q->get_result()->fetch_assoc();$q->close();
    if($exists)$error='An account with this email already exists. Please log in.';
    else{$sent=bk_send_email_otp(bk_db(),$email,'register');if($sent['ok']){$_SESSION['bk_register']=['name'=>$name,'email'=>$email,'phone'=>$phone,'password_hash'=>password_hash($password,PASSWORD_DEFAULT)];$_SESSION['bk_register_stage']='verify';$stage='verify';$success=$sent['message'];}else$error=$sent['message'];}
   }
  }elseif($action==='verify'){
   $otp=preg_replace('/\D/','',(string)($_POST['otp']??''));$pending=$_SESSION['bk_register']??[];
   if(!is_array($pending)||empty($pending['email']))$error='Registration session expired. Start again.';
   elseif(strlen($otp)!==6||!bk_verify_email_otp(bk_db(),(string)$pending['email'],'register',$otp))$error='The code is invalid or expired. Request a new code.';
   else{$s=bk_db()->prepare('INSERT INTO bk_users(name,email,phone,password_hash) VALUES(?,?,?,?)');
    if(!$s)$error='Could not create your account. Please try again.';
    else{$s->bind_param('ssss',$pending['name'],$pending['email'],$pending['phone'],$pending['password_hash']);if($s->execute()){$id=(int)$s->insert_id;$s->close();session_regenerate_id(true);$_SESSION['user']=['id'=>$id,'name'=>$pending['name'],'email'=>$pending['email'],'role'=>'user'];unset($_SESSION['bk_register'],$_SESSION['bk_register_stage'],$_SESSION['csrf_token']);bk_redirect('/onboarding.php');}else{$error=$s->errno===1062?'An account with this email already exists.':'Could not create your account.';$s->close();}}
   }
  }
 }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Create account · BillKendra</title><meta name="theme-color" content="#102b25"><link rel="manifest" href="/manifest.webmanifest"><link rel="icon" href="/assets/icons/billkendra.svg" type="image/svg+xml"><link rel="stylesheet" href="/includes/auth.css"></head><body><div class="shell"><aside class="visual"><div class="brand"><b>B</b>BillKendra</div><div><h1>Your business, organised from day one.</h1><p>Create your free workspace to manage billing, purchases, products and customer records together.</p></div><small>Simple tools for everyday business.</small></aside><main class="form-side"><div class="form-card"><div class="mobile-brand"><b>B</b>BillKendra</div><div class="eyebrow">GET STARTED — IT'S FREE</div><h2><?= $stage==='verify'?'Verify your email':'Create your account' ?></h2><p class="sub"><?= $stage==='verify'?'Enter the 6-digit code sent to '.bk_e((string)($_SESSION['bk_register']['email']??$email)).'. It expires in 10 minutes.':'Set up your account. We verify your email before creating your workspace.' ?></p><?php if($error):?><div class="alert"><?=bk_e($error)?></div><?php endif;?><?php if($success):?><div class="alert success"><?=bk_e($success)?></div><?php endif;?>
<?php if($stage==='verify'&&!empty($_SESSION['bk_register']['email'])):?>
<form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="verify"><div class="field"><label for="otp">Email verification code</label><input class="otp-input" id="otp" name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" required></div><button class="btn" type="submit">Verify email & create account →</button></form><div class="switch"><a href="/register.php?restart=1">Change details / resend code</a> · <a href="/login.php">Log in</a></div>
<?php else:$_SESSION['bk_register_stage']='details';?>
<form method="post" autocomplete="on"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="send"><div class="field"><label for="name">Your name</label><input id="name" name="name" maxlength="120" autocomplete="name" required value="<?=bk_e($name)?>"></div><div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" maxlength="190" autocomplete="email" required value="<?=bk_e($email)?>"></div><div class="field"><label for="phone">Mobile number <span style="font-weight:400;color:#89948c">(optional)</span></label><input id="phone" name="phone" type="tel" maxlength="25" autocomplete="tel" value="<?=bk_e($phone)?>"></div><div class="row2"><div class="field"><label for="password">Password</label><input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required></div><div class="field"><label for="confirm_password">Confirm password</label><input id="confirm_password" name="confirm_password" type="password" minlength="8" autocomplete="new-password" required></div></div><label class="check"><input type="checkbox" name="accept_terms" value="1" required><span>I agree to the <a href="/terms.php" target="_blank" rel="noopener">Terms of Service</a> and acknowledge the <a href="/privacy-policy.php" target="_blank" rel="noopener">Privacy Policy</a>.</span></label><button class="btn" type="submit">Send email verification code →</button></form><div class="switch">Already have an account? <a href="/login.php">Log in</a></div><?php endif;?><div class="fine">Never share your verification code with anyone. Terms · Privacy · BillKendra</div></div></main></div><script src="/includes/analytics.js" defer></script><script src="/assets/js/pwa.js?v=2" defer></script></body></html>