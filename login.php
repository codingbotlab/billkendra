<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (bk_user()) bk_redirect('/dashboard.php');
$error = isset($_GET['device']) && $_GET['device']==='revoked' ? 'This device session was revoked. Please sign in again.' : '';
$showDeviceConfirm = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = '';
    if (!bk_verify_csrf()) $error = 'Session expired. Please refresh and try again.';
    else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $stmt = bk_db()->prepare('SELECT id,name,email,password_hash,role,status FROM bk_users WHERE email=? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($user && $user['status'] === 'active' && password_verify($password, $user['password_hash'])) {
                try { bk_device_issue((int)$user['id'], !empty($_POST['replace_device'])); }
                catch (RuntimeException $deviceError) { if ($deviceError->getMessage() === 'DEVICE_LIMIT') { $error = 'Your device limit is reached. Tick the confirmation below to sign in here and replace an older device.'; $showDeviceConfirm = true; } else { $error = $deviceError->getMessage(); } }
                if ($error !== '') { /* keep the login form visible for explicit device replacement */ }
                else {
                if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    $up = bk_db()->prepare('UPDATE bk_users SET password_hash=? WHERE id=?');
                    $up->bind_param('si', $newHash, $user['id']); $up->execute(); $up->close();
                }
                $up = bk_db()->prepare('UPDATE bk_users SET last_login_at=NOW() WHERE id=?');
                $up->bind_param('i', $user['id']); $up->execute(); $up->close();
                session_regenerate_id(true);
                unset($_SESSION['staff_session']);
                $_SESSION['user'] = ['id'=>(int)$user['id'],'name'=>$user['name'],'email'=>$user['email'],'role'=>$user['role']];
                bk_remember_login((int)$user['id']);
                unset($_SESSION['csrf_token']);
                $pending=$_SESSION['bk_pending_checkout']??null;
                if(is_array($pending) && !empty($pending['plan']) && !empty($pending['period']) && in_array($pending['period'],['monthly','half_yearly','yearly'],true)){
                    unset($_SESSION['bk_pending_checkout']);
                    bk_redirect('/checkout.php?plan='.rawurlencode((string)$pending['plan']).'&period='.rawurlencode((string)$pending['period']));
                }
                $toolsReturn=(string)($_SESSION['bk_tools_return_to']??'');
                $toolsPath=(string)(parse_url($toolsReturn,PHP_URL_PATH)??'');
                if($toolsReturn!=='' && str_starts_with($toolsReturn,'/') && !str_starts_with($toolsReturn,'//') && str_starts_with($toolsPath,'/tools/') && !str_contains($toolsPath,'..')){
                    unset($_SESSION['bk_tools_return_to']);
                    bk_redirect($toolsReturn);
                }
                bk_redirect('/dashboard.php');
                }
            }
            // Staff accounts authenticate separately but inherit the owner's data scope.
            $staffStmt = bk_db()->prepare("SELECT sa.id AS access_id,s.id AS staff_id,sa.user_id,sa.business_id,sa.branch_id,sa.password_hash,sa.access_role,sa.permissions,sa.login_enabled,s.staff_name,s.status AS staff_status,u.status AS owner_status FROM bk_staff_access sa JOIN bk_staff s ON s.id=sa.staff_id AND s.user_id=sa.user_id AND s.business_id=sa.business_id AND s.branch_id=sa.branch_id JOIN bk_users u ON u.id=sa.user_id WHERE sa.login_email=? LIMIT 1");
            if ($staffStmt) {
                $staffStmt->bind_param('s', $email);
                $staffStmt->execute();
                $staffAccount = $staffStmt->get_result()->fetch_assoc();
                $staffStmt->close();
                if ($staffAccount && (int)$staffAccount['login_enabled'] === 1 && $staffAccount['staff_status'] === 'Active' && $staffAccount['owner_status'] === 'active' && !empty($staffAccount['password_hash']) && password_verify($password, $staffAccount['password_hash'])) {
                    try { bk_device_issue((int)$staffAccount['user_id'], !empty($_POST['replace_device'])); }
                    catch (RuntimeException $deviceError) { if ($deviceError->getMessage() === 'DEVICE_LIMIT') { $error = 'Your account device limit is reached. Tick the confirmation below to replace the oldest active device.'; $showDeviceConfirm = true; } else { $error = $deviceError->getMessage(); } }
                    if ($error !== '') { /* keep the login form visible for explicit device replacement */ }
                    else {
                    if (password_needs_rehash($staffAccount['password_hash'], PASSWORD_DEFAULT)) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $up = bk_db()->prepare('UPDATE bk_staff_access SET password_hash=? WHERE id=?');
                        $up->bind_param('si', $newHash, $staffAccount['access_id']); $up->execute(); $up->close();
                    }
                    session_regenerate_id(true);
                    $_SESSION['user'] = ['id'=>(int)$staffAccount['user_id'],'name'=>$staffAccount['staff_name'],'email'=>$email,'role'=>'staff'];
                    $_SESSION['staff_session'] = [
                        'access_id'=>(int)$staffAccount['access_id'],
                        'user_id'=>(int)$staffAccount['user_id'],
                        'business_id'=>(int)$staffAccount['business_id'],
                        'branch_id'=>(int)$staffAccount['branch_id'],
                        'staff_id'=>(int)$staffAccount['staff_id'],
                        'role'=>(string)$staffAccount['access_role'],
                        'permissions'=>(string)$staffAccount['permissions']
                    ];
                    $_SESSION['bk_business_id']=(int)$staffAccount['business_id'];
                    $_SESSION['bk_branch_id']=(int)$staffAccount['branch_id'];
                    unset($_SESSION['csrf_token']);
                    bk_redirect('/dashboard.php');
                    }
                }
            }
            if ($error === '') $error = 'Email or password is incorrect, or the account is inactive.';
        } else $error = 'Login is temporarily unavailable. Please try again.';
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Log in · BillKendra</title><meta name="theme-color" content="#c5e2f1"><link rel="manifest" href="/manifest.webmanifest"><link rel="icon" href="/assets/icons/billkendra.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="/assets/icons/billkendra.svg"><link rel="stylesheet" href="/includes/auth.css?v=4">    <link rel="stylesheet" href="/assets/css/responsive.css?v=2">
</head><body><div class="shell"><aside class="visual"><div class="brand"><b>B</b>BillKendra</div><div><h1>Welcome back to a clearer workday.</h1><p>Log in to continue managing your business records, purchases and sales.</p></div><small>Your business workspace, all in one place.</small></aside><main class="form-side"><div class="form-card"><div class="mobile-brand"><b>B</b>BillKendra</div><div class="eyebrow">YOUR WORKSPACE AWAITS</div><h2>Log in</h2><p class="sub">Enter your account details to continue. Staff can also sign in using credentials assigned by an Admin.</p><?php if($error): ?><div class="alert"><?=bk_e($error)?></div><?php endif; ?><form method="post" autocomplete="on"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><?php if($showDeviceConfirm):?><label style="display:flex;gap:9px;align-items:flex-start;margin:12px 0;padding:12px;border:1px solid #d8b66c;border-radius:7px;background:#fff9e9;color:#76520c;font-size:12px;line-height:1.5"><input type="checkbox" name="replace_device" value="1" required style="margin-top:3px"><span>I understand: sign in on this device and revoke the older device session(s). My business data will not be deleted.</span></label><?php endif;?><div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" maxlength="190" autocomplete="username" required value="<?=bk_e($_POST['email']??'')?>"></div><div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div><button class="btn" type="submit">Log in →</button></form><div class="switch">New to BillKendra? <a href="<?=!empty($_SESSION['bk_tools_return_to'])?'/register.php?source=tools':'/register.php'?>">Create a free account</a></div><div class="switch"><a href="/forgot-password.php">Forgot password?</a></div><div style="margin-top:22px;text-align:center;font-size:11px;color:#77847d;line-height:2"><a href="/terms.php">Terms</a> · <a href="/privacy-policy.php">Privacy</a> · <a href="/refund-policy.php">Refunds</a> · <a href="/contact.php">Contact</a> · <a href="/contact.php">Help &amp; Feedback</a></div></div></main></div><script src="/includes/analytics.js" defer></script>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
<script src="/assets/js/pwa.js?v=2" defer></script>
<script src="/assets/js/auth-password-toggle.js?v=3" defer></script></body></html>