<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (bk_user()) bk_redirect('/dashboard.php');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!bk_verify_csrf()) $error = 'Session expired. Please refresh and try again.';
    else {
        $pendingPlan=(string)($_GET['plan']??'');$pendingPeriod=(string)($_GET['period']??'');
        if(preg_match('/^[a-z0-9_-]{2,30}$/',$pendingPlan) && in_array($pendingPeriod,['monthly','half_yearly','yearly'],true)) $_SESSION['bk_pending_checkout']=['plan'=>$pendingPlan,'period'=>$pendingPeriod];
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if (empty($_POST['accept_terms'])) $error = 'Please accept the Terms of Service and Privacy Policy to create an account.';
        elseif ($name === '' || mb_strlen($name) > 120) $error = 'Please enter your name.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Please enter a valid email address.';
        elseif (strlen($password) < 8) $error = 'Password must be at least 8 characters.';
        elseif ($password !== $confirm) $error = 'Passwords do not match.';
        else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = bk_db()->prepare('INSERT INTO bk_users (name,email,phone,password_hash) VALUES (?,?,?,?)');
            if (!$stmt) $error = 'Could not create account. Please try again.';
            else {
                $stmt->bind_param('ssss', $name, $email, $phone, $hash);
                if ($stmt->execute()) {
                    $id = (int)$stmt->insert_id;
                    session_regenerate_id(true);
                    $_SESSION['user'] = ['id'=>$id,'name'=>$name,'email'=>$email,'role'=>'user'];
                    unset($_SESSION['csrf_token']);
                    $stmt->close();
                    bk_redirect('/onboarding.php');
                } else $error = $stmt->errno === 1062 ? 'An account with this email already exists. Please log in.' : 'Could not create account. Please try again.';
                $stmt->close();
            }
        }
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Create account · BillKendra</title><meta name="theme-color" content="#102b25"><link rel="manifest" href="/manifest.webmanifest"><link rel="icon" href="/assets/icons/billkendra.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="/assets/icons/billkendra.svg"><link rel="stylesheet" href="/assets/css/responsive.css?v=3"><link rel="stylesheet" href="/includes/auth.css"></head><body><div class="shell"><aside class="visual"><div class="brand"><b>B</b>BillKendra</div><div><h1>Your business, organised from day one.</h1><p>Create your free workspace to manage billing, purchases, products and customer records together.</p></div><small>Simple tools for everyday business.</small></aside><main class="form-side"><div class="form-card"><div class="mobile-brand"><b>B</b>BillKendra</div><div class="eyebrow">GET STARTED — IT'S FREE</div><h2>Create your account</h2><p class="sub">Set up your BillKendra account. You can add your business details next.</p><?php if($error): ?><div class="alert"><?=bk_e($error)?></div><?php endif; ?><form method="post" autocomplete="on"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><div class="field"><label for="name">Your name</label><input id="name" name="name" maxlength="120" autocomplete="name" required value="<?=bk_e($_POST['name']??'')?>"></div><div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" maxlength="190" autocomplete="email" required value="<?=bk_e($_POST['email']??'')?>"></div><div class="field"><label for="phone">Mobile number <span style="font-weight:400;color:#89948c">(optional)</span></label><input id="phone" name="phone" type="tel" maxlength="25" autocomplete="tel" value="<?=bk_e($_POST['phone']??'')?>"></div><div class="row2"><div class="field"><label for="password">Password</label><input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required></div><div class="field"><label for="confirm_password">Confirm password</label><input id="confirm_password" name="confirm_password" type="password" minlength="8" autocomplete="new-password" required></div></div><label style="display:flex;align-items:flex-start;gap:9px;margin:14px 0;font-size:12px;line-height:1.5;color:#647168"><input type="checkbox" name="accept_terms" value="1" required style="margin-top:3px"><span>I agree to the <a href="/terms.php" target="_blank" rel="noopener">Terms of Service</a> and acknowledge the <a href="/privacy-policy.php" target="_blank" rel="noopener">Privacy Policy</a>.</span></label><button class="btn" type="submit">Create free account →</button></form><div class="switch">Already have an account? <a href="/login.php">Log in</a></div><p class="fine">By creating an account, you agree to use BillKendra responsibly. Your account data is stored in your BillKendra workspace.</p><div style="margin-top:22px;text-align:center;font-size:11px;color:#77847d;line-height:2"><a href="/terms.php">Terms</a> · <a href="/privacy-policy.php">Privacy</a> · <a href="/refund-policy.php">Refunds</a> · <a href="/contact.php">Contact</a></div></div></main></div><script src="/includes/analytics.js" defer></script><script src="/assets/js/pwa.js" defer></script>
</body></html>