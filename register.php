<?php
require __DIR__ . '/includes/bootstrap.php';
redirect_if_logged_in();
$error = '';
$name = $business = $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim((string)($_POST['name'] ?? ''));
    $business = trim((string)($_POST['business'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    if ($name === '' || strlen($name) > 400 || $business === '' || strlen($business) > 560) {
        $error = 'Please enter your name and business name.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } elseif (!$database_available || !$mysqli) {
        $error = 'Signup is temporarily unavailable because the database connection is down. Please try again later.';
    } else {
        try {
            $stmt = $mysqli->prepare('INSERT INTO users (name, business_name, email, password_hash, plan) VALUES (?, ?, ?, ?, ?)');
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $plan = 'free';
            $stmt->bind_param('sssss', $name, $business, $email, $passwordHash, $plan);
            $stmt->execute();
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$mysqli->insert_id;
            $_SESSION['user_name'] = $name;
            $_SESSION['business_name'] = $business;
            $_SESSION['plan'] = 'free';
            header('Location: dashboard.php');
            exit;
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === '23000') $error = 'This email is already registered. Please login.';
            else { error_log($e->getMessage()); $error = 'Account could not be created. Please try again.'; }
        }
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Create account — BillKendra</title><style>
*{box-sizing:border-box}body{margin:0;background:#f5f7fb;color:#172033;font:15px system-ui, sans-serif;min-height:100vh;display:grid;place-items:center;padding:20px}.card{width:min(100%,460px);background:white;border:1px solid #e5eaf2;border-radius:18px;padding:30px;box-shadow:0 18px 55px #17264a12}.logo{font-size:25px;font-weight:850;text-decoration:none;color:#172033}.logo span{color:#315efb}h1{font-size:26px;margin:25px 0 7px}.muted{color:#718096}.field{display:block;margin:16px 0 0;font-weight:650;font-size:13px}.field input{display:block;width:100%;margin-top:7px;padding:12px;border:1px solid #dfe5ef;border-radius:9px;font:inherit}.btn{width:100%;margin-top:22px;border:0;border-radius:9px;background:#315efb;color:white;padding:13px;font-weight:750;font-size:15px;cursor:pointer}.error{background:#fff0f0;color:#a12d2d;padding:11px;border-radius:8px;font-size:13px}.foot{text-align:center;margin-top:20px;color:#718096;font-size:14px}a{color:#315efb;text-decoration:none}
</style></head><body><main class="card"><a class="logo" href="index.html">Bill<span>Kendra</span></a><h1>Create your account</h1><p class="muted">Start with the Free plan. No payment required.</p><?php if (!$database_available): ?><p class="error">Database connection is currently unavailable. Account creation will work once the server connection is fixed.</p><?php endif; ?><?php if ($error): ?><p class="error"><?=h($error)?></p><?php endif; ?><form method="post" action="register.php" autocomplete="on"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><label class="field">Your name<input name="name" maxlength="100" required value="<?=h($name)?>" autocomplete="name"></label><label class="field">Business / shop name<input name="business" maxlength="140" required value="<?=h($business)?>" autocomplete="organization"></label><label class="field">Email address<input type="email" name="email" maxlength="190" required value="<?=h($email)?>" autocomplete="email"></label><label class="field">Password<input type="password" name="password" minlength="8" required autocomplete="new-password"></label><label class="field">Confirm password<input type="password" name="confirm_password" minlength="8" required autocomplete="new-password"></label><button class="btn" type="submit" <?= !$database_available ? "disabled" : "" ?>>Create free account</button></form><div class="foot">Already have an account? <a href="login.php">Login</a></div></main></body></html>
