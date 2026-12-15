<?php
require __DIR__ . '/includes/bootstrap.php';
redirect_if_logged_in();
$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter your email and password.';
    } elseif (!$database_available || !$mysqli) {
        $error = 'Login is temporarily unavailable because the database connection is down. Please try again later.';
    } else {
        $stmt = $mysqli->prepare('SELECT id, name, business_name, password_hash, plan, status FROM users WHERE email = ? LIMIT 1');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $stmt->bind_result($userId, $userName, $businessName, $passwordHash, $userPlan, $userStatus);
        $found = $stmt->fetch();
        if ($found && $userStatus === 'active' && password_verify($password, $passwordHash)) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$userId;
            $_SESSION['user_name'] = $userName;
            $_SESSION['business_name'] = $businessName;
            $_SESSION['plan'] = $userPlan;
            header('Location: app.html?tab=dashboard');
            exit;
        }
        $error = 'Email or password is incorrect.';
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login — BillKendra</title><style>
*{box-sizing:border-box}body{margin:0;background:#f5f7fb;color:#172033;font:15px system-ui,sans-serif;min-height:100vh;display:grid;place-items:center;padding:20px}.card{width:min(100%,430px);background:white;border:1px solid #e5eaf2;border-radius:18px;padding:30px;box-shadow:0 18px 55px #17264a12}.logo{font-size:25px;font-weight:850;text-decoration:none;color:#172033}.logo span{color:#315efb}h1{font-size:27px;margin:26px 0 7px}.muted{color:#718096}.field{display:block;margin:18px 0 0;font-weight:650;font-size:13px}.field input{display:block;width:100%;margin-top:7px;padding:12px;border:1px solid #dfe5ef;border-radius:9px;font:inherit}.btn{width:100%;margin-top:23px;border:0;border-radius:9px;background:#315efb;color:white;padding:13px;font-weight:750;font-size:15px;cursor:pointer}.error{background:#fff0f0;color:#a12d2d;padding:11px;border-radius:8px;font-size:13px}.foot{text-align:center;margin-top:20px;color:#718096;font-size:14px}a{color:#315efb;text-decoration:none}
</style></head><body><main class="card"><a class="logo" href="index.html">Bill<span>Kendra</span></a><h1>Welcome back</h1><p class="muted">Login to your business workspace.</p><?php if (!$database_available): ?><p class="error">Database connection is currently unavailable. Login will work once the server connection is fixed.</p><?php endif; ?><?php if ($error): ?><p class="error"><?=h($error)?></p><?php endif; ?><form method="post" action="login.php"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><label class="field">Email address<input type="email" name="email" required autocomplete="username" value="<?=h($email)?>"></label><label class="field">Password<input type="password" name="password" required autocomplete="current-password"></label><button class="btn" type="submit" <?= !$database_available ? "disabled" : "" ?>>Login</button></form><div class="foot">New to BillKendra? <a href="register.php">Create an account</a></div></main></body></html>
