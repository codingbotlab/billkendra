<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config.php';

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function token(): string { if (empty($_SESSION['mk_csrf'])) $_SESSION['mk_csrf'] = bin2hex(random_bytes(32)); return $_SESSION['mk_csrf']; }
function verify_csrf(): void { if (!hash_equals($_SESSION['mk_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Session expired. Please refresh and try again.'); }
function redirect(string $url = 'index.php'): never { header('Location: ' . $url); exit; }
function smtp_command($fp, string $command, array $expected = [250, 251, 334, 235, 220]): string {
    if ($command !== '') { fwrite($fp, $command . "\r\n"); }
    $response = '';
    do { $line = fgets($fp, 515); if ($line === false) throw new RuntimeException('SMTP connection ended unexpectedly.'); $response .= $line; } while (isset($line[3]) && $line[3] === '-');
    $code = (int)substr($response, 0, 3);
    if (!in_array($code, $expected, true)) throw new RuntimeException('Email service rejected the request. Check SMTP settings.');
    return $response;
}
function mk_send_otp(string $to, string $otp, string $purpose): void {
    if (MK_SMTP_PASS === 'SET_MAILBOX_PASSWORD_HERE') throw new RuntimeException('SMTP password is not configured in mediakendra/config.php.');
    $fp = @stream_socket_client('tcp://' . MK_SMTP_HOST . ':' . MK_SMTP_PORT, $errno, $errstr, 20, STREAM_CLIENT_CONNECT);
    if (!$fp) throw new RuntimeException('Could not connect to the email service.');
    stream_set_timeout($fp, 20);
    try {
        smtp_command($fp, '', [220]);
        smtp_command($fp, 'EHLO billkendra.com', [250]);
        smtp_command($fp, 'STARTTLS', [220]);
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('Secure email connection could not be established.');
        smtp_command($fp, 'EHLO billkendra.com', [250]);
        smtp_command($fp, 'AUTH LOGIN', [334]);
        smtp_command($fp, base64_encode(MK_SMTP_USER), [334]);
        smtp_command($fp, base64_encode(MK_SMTP_PASS), [235]);
        smtp_command($fp, 'MAIL FROM:<' . MK_FROM_EMAIL . '>', [250]);
        smtp_command($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
        smtp_command($fp, 'DATA', [354]);
        $subject = 'Your MediaKendra verification code';
        $body = "Your MediaKendra OTP is: {$otp}\r\n\r\nThis code expires in " . MK_OTP_MINUTES . " minutes. If you did not request it, you can ignore this email.";
        $headers = "From: " . MK_FROM_NAME . " <" . MK_FROM_EMAIL . ">\r\n";
        $headers .= "To: <{$to}>\r\nSubject: {$subject}\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
        $message = $headers . "\r\n" . $body;
        $message = preg_replace('/(?m)^\./', '..', $message);
        fwrite($fp, $message . "\r\n.\r\n");
        smtp_command($fp, '', [250]);
        smtp_command($fp, 'QUIT', [221]);
    } finally { fclose($fp); }
}
function issue_otp(PDO $db, string $email, string $purpose): void {
    $recent = $db->prepare('SELECT COUNT(*) FROM mk_otp_codes WHERE email=? AND purpose=? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)');
    $recent->execute([$email, $purpose]);
    if ((int)$recent->fetchColumn() >= 5) throw new RuntimeException('Too many OTP requests. Please try again after an hour.');
    $otp = (string)random_int(100000, 999999);
    $db->prepare('DELETE FROM mk_otp_codes WHERE email=? AND purpose=?')->execute([$email, $purpose]);
    $stmt = $db->prepare('INSERT INTO mk_otp_codes (email,purpose,otp_hash,expires_at) VALUES (?,?,?,DATE_ADD(NOW(), INTERVAL ? MINUTE))');
    $stmt->execute([$email, $purpose, password_hash($otp, PASSWORD_DEFAULT), MK_OTP_MINUTES]);
    try { mk_send_otp($email, $otp, $purpose); }
    catch (Throwable $ex) { $db->prepare('DELETE FROM mk_otp_codes WHERE email=? AND purpose=?')->execute([$email, $purpose]); throw $ex; }
}
function consume_otp(PDO $db, string $email, string $purpose, string $otp): bool {
    $q = $db->prepare('SELECT * FROM mk_otp_codes WHERE email=? AND purpose=? ORDER BY id DESC LIMIT 1');
    $q->execute([$email, $purpose]); $row = $q->fetch();
    if (!$row || strtotime($row['expires_at']) < time() || (int)$row['attempts'] >= 5) return false;
    if (!password_verify($otp, $row['otp_hash'])) {
        $db->prepare('UPDATE mk_otp_codes SET attempts=attempts+1 WHERE id=?')->execute([$row['id']]);
        return false;
    }
    $db->prepare('DELETE FROM mk_otp_codes WHERE email=? AND purpose=?')->execute([$email, $purpose]);
    return true;
}
function current_user(PDO $db): ?array {
    if (empty($_SESSION['mk_user_id'])) return null;
    $q = $db->prepare("SELECT id,name,email FROM mk_users WHERE id=? AND status='active' AND is_verified=1");
    $q->execute([$_SESSION['mk_user_id']]); return $q->fetch() ?: null;
}
$view = (string)($_GET['view'] ?? 'login');
$error = ''; $notice = '';
try {
    $db = mk_db();
    if (isset($_GET['logout'])) { $_SESSION = []; session_regenerate_id(true); redirect(); }
    $user = current_user($db);
    if ($user && !isset($_GET['view'])) $view = 'dashboard';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $action = (string)($_POST['action'] ?? '');
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Please enter a valid email address.');
        if ($action === 'register_send') {
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 100) throw new RuntimeException('Please enter your name.');
            if (strlen((string)($_POST['password'] ?? '')) < 8) throw new RuntimeException('Password must be at least 8 characters.');
            $q=$db->prepare('SELECT id FROM mk_users WHERE email=?'); $q->execute([$email]);
            if ($q->fetch()) throw new RuntimeException('This email is already registered. Please log in.');
            $_SESSION['mk_pending']=['name'=>$name,'email'=>$email,'password'=>password_hash((string)$_POST['password'],PASSWORD_DEFAULT)];
            issue_otp($db,$email,'register'); $view='verify'; $notice='OTP sent to your email address.';
        } elseif ($action === 'register_verify') {
            $p=$_SESSION['mk_pending']??null;
            if (!$p || $p['email']!==$email) throw new RuntimeException('Registration session expired. Start again.');
            if (!consume_otp($db,$email,'register',trim((string)($_POST['otp']??'')))) throw new RuntimeException('OTP is invalid or expired.');
            $db->prepare('INSERT INTO mk_users (name,email,password_hash,is_verified) VALUES (?,?,?,1)')->execute([$p['name'],$email,$p['password']]);
            unset($_SESSION['mk_pending']); $_SESSION['mk_user_id']=(int)$db->lastInsertId(); session_regenerate_id(true); redirect();
        } elseif ($action === 'login_send') {
            $q=$db->prepare("SELECT id FROM mk_users WHERE email=? AND status='active' AND is_verified=1"); $q->execute([$email]);
            if (!$q->fetch()) throw new RuntimeException('Account not found. Please register first.');
            issue_otp($db,$email,'login'); $_SESSION['mk_login_email']=$email; $view='verify_login'; $notice='Login OTP sent to your email.';
        } elseif ($action === 'login_verify') {
            if (($_SESSION['mk_login_email']??'')!==$email || !consume_otp($db,$email,'login',trim((string)($_POST['otp']??'')))) throw new RuntimeException('OTP is invalid or expired.');
            $q=$db->prepare("SELECT id FROM mk_users WHERE email=? AND status='active' AND is_verified=1"); $q->execute([$email]); $id=$q->fetchColumn();
            if (!$id) throw new RuntimeException('Account is unavailable.');
            $_SESSION['mk_user_id']=(int)$id; unset($_SESSION['mk_login_email']); session_regenerate_id(true); redirect();
        } elseif ($action === 'reset_send') {
            $q=$db->prepare("SELECT id FROM mk_users WHERE email=? AND status='active' AND is_verified=1"); $q->execute([$email]);
            if (!$q->fetch()) throw new RuntimeException('No verified account found for this email.');
            issue_otp($db,$email,'reset'); $_SESSION['mk_reset_email']=$email; $view='reset'; $notice='Password reset OTP sent to your email.';
        } elseif ($action === 'reset_finish') {
            if (($_SESSION['mk_reset_email']??'')!==$email || !consume_otp($db,$email,'reset',trim((string)($_POST['otp']??'')))) throw new RuntimeException('OTP is invalid or expired.');
            $password=(string)($_POST['password']??''); if (strlen($password)<8) throw new RuntimeException('New password must be at least 8 characters.');
            $db->prepare('UPDATE mk_users SET password_hash=? WHERE email=?')->execute([password_hash($password,PASSWORD_DEFAULT),$email]);
            unset($_SESSION['mk_reset_email']); $view='login'; $notice='Password changed. You can now log in with an OTP.';
        } elseif ($action === 'resend') {
            $purpose=(string)($_POST['purpose']??'');
            if (!in_array($purpose,['register','login','reset'],true)) throw new RuntimeException('Invalid OTP request.');
            issue_otp($db,$email,$purpose); $view=$purpose==='register'?'verify':($purpose==='login'?'verify_login':'reset'); $notice='A new OTP has been sent.';
        } else throw new RuntimeException('Invalid request.');
    }
    $user=current_user($db);
} catch (Throwable $ex) { $error=$ex->getMessage(); }
if (isset($_GET['view'])) $view=(string)$_GET['view'];
if (isset($user) && $user && $view!=='dashboard' && $_SERVER['REQUEST_METHOD']!=='POST') $view='dashboard';
$allowed=['login','register','forgot','verify','verify_login','reset','dashboard'];
if (!in_array($view,$allowed,true)) $view='login';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#11101c"><title><?=e(MK_APP_NAME)?> · <?=e(ucfirst($view))?></title><style>
:root{color-scheme:dark;--bg:#0e0d18;--panel:#191727;--line:#ffffff18;--muted:#aaa6bc;--purple:#a58aff;--pink:#f18bc0}*{box-sizing:border-box}body{margin:0;min-height:100vh;background:radial-gradient(ellipse at 15% 10%,#57418a55,transparent 38%),radial-gradient(ellipse at 90% 90%,#8c3f7550,transparent 35%),var(--bg);font:15px/1.5 Inter,system-ui,sans-serif;color:#f8f6ff}.top{height:76px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;padding:0 max(24px,calc((100vw - 1120px)/2))}.brand{font-size:21px;font-weight:850;letter-spacing:-.7px;text-decoration:none;color:white;display:flex;align-items:center;gap:10px}.logo{width:38px;height:38px;border-radius:12px;display:grid;place-items:center;background:linear-gradient(130deg,var(--purple),var(--pink));color:#171323}.top a.link{color:#d4c9ff;text-decoration:none}.shell{width:min(100% - 32px,1080px);margin:55px auto;display:grid;grid-template-columns:1fr 430px;gap:55px;align-items:center}.intro h1{font-size:clamp(38px,5vw,58px);line-height:1.04;letter-spacing:-2px;margin:15px 0}.intro h1 span{color:var(--purple)}.intro p{color:var(--muted);font-size:17px;max-width:500px}.chips{display:flex;gap:10px;flex-wrap:wrap;margin-top:28px}.chip{border:1px solid var(--line);padding:9px 13px;border-radius:30px;color:#d4cce8;font-size:13px}.card{background:#191727eF;border:1px solid var(--line);box-shadow:0 25px 80px #0005;border-radius:22px;padding:30px}.card h2{font-size:26px;margin:0 0 5px}.muted{color:var(--muted);margin:0 0 22px;font-size:14px}.field{margin:15px 0}.field label{display:block;font-size:13px;color:#d5d0e2;margin-bottom:7px}.field input{width:100%;background:#100f1b;border:1px solid #ffffff20;border-radius:11px;padding:13px 14px;color:white;outline:none;font:inherit}.field input:focus{border-color:var(--purple)}.btn{width:100%;border:0;border-radius:11px;padding:13px 16px;background:linear-gradient(110deg,var(--purple),var(--pink));font-weight:800;color:#171322;font-size:15px;cursor:pointer;margin-top:8px}.rowlinks{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:18px;font-size:13px}.rowlinks a{color:#c8b8ff;text-decoration:none}.alert{padding:11px 13px;border-radius:10px;margin:0 0 16px;font-size:13px;background:#7e353d55;border:1px solid #ff7b8a55}.success{background:#286b4b44;border-color:#54c99366}.otp{text-align:center;letter-spacing:9px;font-size:24px!important}.dash{width:min(100% - 32px,1120px);margin:36px auto}.dashhead{display:flex;justify-content:space-between;align-items:center;gap:15px}.dashhead h1{font-size:34px;margin:0}.logout{color:#f2c5de;text-decoration:none;border:1px solid var(--line);padding:9px 14px;border-radius:10px}.welcome{margin-top:25px;padding:32px;border:1px solid var(--line);border-radius:22px;background:linear-gradient(120deg,#282142,#1b192a);}.welcome h2{font-size:30px;margin:0 0 7px}.welcome p{color:var(--muted);margin:0}.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:15px;margin-top:18px}.stat{padding:22px;border:1px solid var(--line);border-radius:16px;background:#191727}.stat strong{display:block;font-size:22px}.stat span{color:var(--muted);font-size:13px}@media(max-width:800px){.shell{grid-template-columns:1fr;margin:35px auto;gap:25px}.intro h1{font-size:42px}.intro p{font-size:15px}.intro .chips{display:none}.card{padding:23px}.stats{grid-template-columns:1fr}.top{height:66px}}
</style></head><body><header class="top"><a class="brand" href="index.php"><span class="logo">M</span>MediaKendra</a><?php if(!empty($user)):?><a class="link" href="?logout=1">Sign out</a><?php else:?><a class="link" href="?view=login">Account access</a><?php endif;?></header>
<?php if(!empty($user) && $view==='dashboard'):?><main class="dash"><div class="dashhead"><div><div style="color:#b9a8ff;font-size:12px;font-weight:800;letter-spacing:1.5px">YOUR WORKSPACE</div><h1>Dashboard</h1></div><a class="logout" href="?logout=1">Log out ↗</a></div><section class="welcome"><div style="color:#c3b3ff;font-size:13px;font-weight:800">WELCOME TO MEDIAKENDRA</div><h2>Hello, <?=e($user['name'])?> 👋</h2><p>Your account is verified. Your creative marketplace workspace is ready.</p></section><div class="stats"><div class="stat"><strong>Verified</strong><span>Account status</span></div><div class="stat"><strong><?=e($user['email'])?></strong><span>Registered email</span></div><div class="stat"><strong>Coming soon</strong><span>Marketplace library</span></div></div></main>
<?php else:?><main class="shell"><section class="intro"><div style="color:#c3b3ff;font-size:12px;font-weight:850;letter-spacing:2px">THE CREATIVE MARKETPLACE</div><h1>Your ideas.<br><span>Your space.</span></h1><p>Sign in to your MediaKendra workspace and get ready to discover photos, videos, graphics and templates.</p><div class="chips"><span class="chip">✦ Photos</span><span class="chip">▶ Videos</span><span class="chip">✳ Graphics</span><span class="chip">▤ Templates</span></div></section><section class="card">
<?php if($error!==''):?><div class="alert"><?=e($error)?></div><?php endif;?><?php if($notice!==''):?><div class="alert success"><?=e($notice)?></div><?php endif;?>
<?php if($view==='register'):?><h2>Create account</h2><p class="muted">Register with your email. We’ll send you a verification OTP.</p><form method="post"><input type="hidden" name="csrf" value="<?=e(token())?>"><input type="hidden" name="action" value="register_send"><div class="field"><label>Your name</label><input name="name" required maxlength="100" autocomplete="name"></div><div class="field"><label>Email address</label><input type="email" name="email" required autocomplete="email"></div><div class="field"><label>Create password</label><input type="password" name="password" required minlength="8" autocomplete="new-password"></div><button class="btn">Send verification OTP</button></form><div class="rowlinks"><a href="?view=login">Already registered? Login</a></div>
<?php elseif(in_array($view,['verify','verify_login'],true)): $purpose=$view==='verify'?'register':'login'; $email=$purpose==='register'?($_SESSION['mk_pending']['email']??''):($_SESSION['mk_login_email']??'');?><h2>Verify email</h2><p class="muted">Enter the 6-digit OTP sent to <?=e((string)$email)?>. It expires in <?=MK_OTP_MINUTES?> minutes.</p><form method="post"><input type="hidden" name="csrf" value="<?=e(token())?>"><input type="hidden" name="action" value="<?=$purpose==='register'?'register_verify':'login_verify'?>"><input type="hidden" name="email" value="<?=e((string)$email)?>"><div class="field"><label>6-digit OTP</label><input class="otp" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code"></div><button class="btn">Verify & continue</button></form><form method="post"><input type="hidden" name="csrf" value="<?=e(token())?>"><input type="hidden" name="action" value="resend"><input type="hidden" name="purpose" value="<?=$purpose?>"><input type="hidden" name="email" value="<?=e((string)$email)?>"><button class="btn" style="background:#302b43;color:#eee">Resend OTP</button></form><div class="rowlinks"><a href="?view=login">Back to login</a></div>
<?php elseif($view==='forgot'):?><h2>Forgot password?</h2><p class="muted">Enter your registered email to receive a password reset OTP.</p><form method="post"><input type="hidden" name="csrf" value="<?=e(token())?>"><input type="hidden" name="action" value="reset_send"><div class="field"><label>Email address</label><input type="email" name="email" required autocomplete="email"></div><button class="btn">Send reset OTP</button></form><div class="rowlinks"><a href="?view=login">Back to login</a></div>
<?php elseif($view==='reset'): $email=$_SESSION['mk_reset_email']??'';?><h2>Reset password</h2><p class="muted">Enter the OTP sent to <?=e((string)$email)?> and choose a new password.</p><form method="post"><input type="hidden" name="csrf" value="<?=e(token())?>"><input type="hidden" name="action" value="reset_finish"><input type="hidden" name="email" value="<?=e((string)$email)?>"><div class="field"><label>6-digit OTP</label><input class="otp" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div><div class="field"><label>New password</label><input type="password" name="password" minlength="8" required autocomplete="new-password"></div><button class="btn">Update password</button></form>
<?php elseif($view==='login'):?><h2>Welcome back</h2><p class="muted">Enter your registered email. We’ll send a one-time login OTP.</p><form method="post"><input type="hidden" name="csrf" value="<?=e(token())?>"><input type="hidden" name="action" value="login_send"><div class="field"><label>Email address</label><input type="email" name="email" required autocomplete="email"></div><button class="btn">Continue with email OTP</button></form><div class="rowlinks"><a href="?view=register">Create account</a><a href="?view=forgot">Forgot password?</a></div><?php endif;?></section></main><?php endif;?></body></html>
