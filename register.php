<?php
require __DIR__ . '/includes/bootstrap.php';
redirect_if_logged_in();

$error = '';
$name = $business = $businessType = $phone = $address = $city = $state = $pincode = $gstin = $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim((string)($_POST['name'] ?? ''));
    $business = trim((string)($_POST['business'] ?? ''));
    $businessType = trim((string)($_POST['business_type'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $address = trim((string)($_POST['address'] ?? ''));
    $city = trim((string)($_POST['city'] ?? ''));
    $state = trim((string)($_POST['state'] ?? ''));
    $pincode = trim((string)($_POST['pincode'] ?? ''));
    $gstin = strtoupper(trim((string)($_POST['gstin'] ?? '')));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if ($name === '' || strlen($name) > 100 || $business === '' || strlen($business) > 140) {
        $error = 'Please enter your name and business / shop name.';
    } elseif (!in_array($businessType, ['Retail shop','Wholesale','Restaurant / Cafe','Medical store','Service business','Other'], true)) {
        $error = 'Please select your business type.';
    } elseif ($phone === '' || !preg_match('/^[0-9+() -]{8,20}$/', $phone)) {
        $error = 'Please enter a valid mobile number.';
    } elseif ($address === '' || strlen($address) > 255 || $city === '' || strlen($city) > 100 || $state === '' || strlen($state) > 100) {
        $error = 'Please enter your business address, city and state.';
    } elseif ($pincode !== '' && !preg_match('/^[0-9]{6}$/', $pincode)) {
        $error = 'PIN code must be 6 digits.';
    } elseif ($gstin !== '' && !preg_match('/^[0-9A-Z]{15}$/', $gstin)) {
        $error = 'Please enter a valid 15-character GSTIN, or leave it blank.';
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
            // Keep business profile separate so existing user accounts need no destructive schema change.
            $mysqli->query("CREATE TABLE IF NOT EXISTS business_profiles (
                user_id BIGINT UNSIGNED NOT NULL,
                business_type VARCHAR(60) NOT NULL,
                phone VARCHAR(25) NOT NULL,
                address VARCHAR(255) NOT NULL,
                city VARCHAR(100) NOT NULL,
                state VARCHAR(100) NOT NULL,
                pincode VARCHAR(6) DEFAULT NULL,
                gstin VARCHAR(15) DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id),
                CONSTRAINT fk_business_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $mysqli->query("CREATE TABLE IF NOT EXISTS companies (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id BIGINT UNSIGNED NOT NULL,
                company_name VARCHAR(180) NOT NULL,
                contact_person VARCHAR(120) NOT NULL DEFAULT '',
                mobile VARCHAR(30) NOT NULL DEFAULT '',
                email VARCHAR(190) NOT NULL DEFAULT '',
                gstin VARCHAR(20) NOT NULL DEFAULT '',
                address TEXT NULL,
                city VARCHAR(100) NOT NULL DEFAULT '',
                state VARCHAR(100) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY(id), KEY idx_companies_user(user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $mysqli->begin_transaction();
            $stmt = $mysqli->prepare('INSERT INTO users (name, business_name, email, password_hash, plan) VALUES (?, ?, ?, ?, ?)');
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $plan = 'free';
            $stmt->bind_param('sssss', $name, $business, $email, $passwordHash, $plan);
            $stmt->execute();
            $userId = (int)$mysqli->insert_id;

            $profile = $mysqli->prepare('INSERT INTO business_profiles (user_id, business_type, phone, address, city, state, pincode, gstin) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $profile->bind_param('isssssss', $userId, $businessType, $phone, $address, $city, $state, $pincode, $gstin);
            $profile->execute();

            $company = $mysqli->prepare('INSERT INTO companies (user_id, company_name, contact_person, mobile, email, gstin, address, city, state) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $company->bind_param('issssssss', $userId, $business, $name, $phone, $email, $gstin, $address, $city, $state);
            $company->execute();

            $mysqli->commit();

            session_regenerate_id(true);
            $_SESSION['user_id'] = $userId;
            $_SESSION['user_name'] = $name;
            $_SESSION['business_name'] = $business;
            $_SESSION['business_type'] = $businessType;
            $_SESSION['business_phone'] = $phone;
            $_SESSION['business_address'] = $address;
            $_SESSION['business_city'] = $city;
            $_SESSION['business_state'] = $state;
            $_SESSION['business_pincode'] = $pincode;
            $_SESSION['business_gstin'] = $gstin;
            $_SESSION['plan'] = 'free';
            header('Location: app.html?tab=dashboard');
            exit;
        } catch (mysqli_sql_exception $e) {
            if ($mysqli->errno === 0) { /* keep transaction handling below */ }
            try { $mysqli->rollback(); } catch (Throwable $ignored) {}
            if ($e->getCode() === '23000') $error = 'This email is already registered. Please login.';
            else { error_log('BillKendra signup failed: ' . $e->getMessage()); $error = 'Account could not be created. Please try again.'; }
        } catch (Throwable $e) {
            try { $mysqli->rollback(); } catch (Throwable $ignored) {}
            error_log('BillKendra signup failed: ' . $e->getMessage());
            $error = 'Account could not be created. Please try again.';
        }
    }
}
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#111827"><title>Create account — BillKendra</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f6fb;color:#172033;font:14px Inter,system-ui,-apple-system,Segoe UI,sans-serif;padding:28px 15px}.card{width:min(100%,760px);margin:auto;background:#fff;border:1px solid #e5eaf2;border-radius:18px;padding:30px;box-shadow:0 18px 55px #17264a10}.logo{font-size:24px;font-weight:850;letter-spacing:-.8px;text-decoration:none;color:#172033}.logo span{color:#315efb}h1{font-size:28px;letter-spacing:-.8px;margin:22px 0 6px}.muted{color:#718096;line-height:1.6}.section{font-size:12px;font-weight:850;color:#315efb;letter-spacing:1px;text-transform:uppercase;margin:25px 0 12px;padding-bottom:9px;border-bottom:1px solid #edf0f5}.grid{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}.field{display:block;margin:0 0 14px;font-weight:700;font-size:12px;color:#4e5b70}.field input,.field select{display:block;width:100%;margin-top:7px;padding:12px;border:1px solid #dfe5ef;border-radius:9px;font:14px inherit;color:#172033;background:#fff}.field input:focus,.field select:focus{outline:0;border-color:#8199ff;box-shadow:0 0 0 3px #315efb15}.hint{font-weight:400;color:#8a95a8}.btn{width:100%;margin-top:10px;border:0;border-radius:10px;background:#315efb;color:white;padding:14px;font-weight:800;font-size:15px;cursor:pointer}.error{background:#fff0f0;color:#a12d2d;padding:12px;border-radius:9px;font-size:13px}.foot{text-align:center;margin-top:19px;color:#718096;font-size:14px}a{color:#315efb;text-decoration:none}.required{color:#d04444}@media(max-width:560px){.card{padding:22px 17px}.grid{grid-template-columns:1fr}h1{font-size:24px}}
</style>
</head>
<body><main class="card">
<a class="logo" href="index.html">Bill<span>Kendra</span></a>
<h1>Create your BillKendra account</h1><p class="muted">Pehli baar signup karte waqt apni shop ki basic details bharein. Isse aapka business profile taiyar ho jayega.</p>
<?php if (!$database_available): ?><p class="error">Database connection is currently unavailable. Please try again later.</p><?php endif; ?>
<?php if ($error): ?><p class="error"><?=h($error)?></p><?php endif; ?>
<form method="post" action="register.php" autocomplete="on">
<input type="hidden" name="csrf" value="<?=h(csrf_token())?>">
<div class="section">01 · Account details</div>
<div class="grid">
<label class="field">Your full name <span class="required">*</span><input name="name" maxlength="100" required value="<?=h($name)?>" autocomplete="name"></label>
<label class="field">Email address <span class="required">*</span><input type="email" name="email" maxlength="190" required value="<?=h($email)?>" autocomplete="email"></label>
<label class="field">Password <span class="required">*</span><input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
<label class="field">Confirm password <span class="required">*</span><input type="password" name="confirm_password" minlength="8" required autocomplete="new-password"></label>
</div>
<div class="section">02 · Business details</div>
<div class="grid">
<label class="field">Business / shop name <span class="required">*</span><input name="business" maxlength="140" required value="<?=h($business)?>" autocomplete="organization" placeholder="e.g. Sharma General Store"></label>
<label class="field">Business type <span class="required">*</span><select name="business_type" required><option value="">Select business type</option><?php foreach (['Retail shop','Wholesale','Restaurant / Cafe','Medical store','Service business','Other'] as $type): ?><option value="<?=h($type)?>" <?=$businessType===$type?'selected':''?>><?=h($type)?></option><?php endforeach; ?></select></label>
<label class="field">Mobile number <span class="required">*</span><input type="tel" name="phone" maxlength="20" required value="<?=h($phone)?>" autocomplete="tel" placeholder="Business contact number"></label>
<label class="field">GSTIN <span class="hint">(optional)</span><input name="gstin" maxlength="15" value="<?=h($gstin)?>" placeholder="15-character GSTIN"></label>
<label class="field" style="grid-column:1/-1">Business address <span class="required">*</span><input name="address" maxlength="255" required value="<?=h($address)?>" autocomplete="street-address" placeholder="Shop / office address"></label>
<label class="field">City <span class="required">*</span><input name="city" maxlength="100" required value="<?=h($city)?>" autocomplete="address-level2"></label>
<label class="field">State <span class="required">*</span><input name="state" maxlength="100" required value="<?=h($state)?>" autocomplete="address-level1" placeholder="e.g. Uttar Pradesh"></label>
<label class="field">PIN code <span class="hint">(optional)</span><input name="pincode" inputmode="numeric" maxlength="6" value="<?=h($pincode)?>" autocomplete="postal-code" placeholder="6 digits"></label>
</div>
<button class="btn" type="submit" <?= !$database_available ? 'disabled' : '' ?>>Create free account & continue →</button>
</form>
<div class="foot">Already have an account? <a href="login.php">Login</a></div>
</main></body></html>
