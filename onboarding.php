<?php
require_once __DIR__ . '/includes/bootstrap.php';
$user = bk_require_login();
$uid = (int)$user['id'];
$check = bk_db()->prepare('SELECT id FROM bk_businesses WHERE user_id=? LIMIT 1');
$check->bind_param('i',$uid); $check->execute(); $existing=$check->get_result()->fetch_assoc(); $check->close();
if ($existing) bk_redirect('/dashboard.php');
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!bk_verify_csrf()) $error='Session expired. Refresh and try again.';
    else {
        $business=trim((string)($_POST['business_name']??''));
        $type=trim((string)($_POST['business_type']??''));
        $phone=trim((string)($_POST['phone']??''));
        $gstin=strtoupper(trim((string)($_POST['gstin']??'')));
        $address=trim((string)($_POST['address']??''));
        if($business==='') $error='Please enter your business name.';
        elseif($gstin!=='' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',$gstin)) $error='Please check the GSTIN format.';
        else {
            $email=$user['email'];
            $stmt=bk_db()->prepare('INSERT INTO bk_businesses (user_id,business_name,business_type,phone,email,gstin,address) VALUES (?,?,?,?,?,?,?)');
            $stmt->bind_param('issssss',$uid,$business,$type,$phone,$email,$gstin,$address);
            if($stmt->execute()) {
                $businessId = (int)$db->insert_id;
                $stmt->close();
                $branchName = $business . ' - Main Branch';
                $branch = $db->prepare('INSERT INTO bk_branches (user_id,business_id,branch_name,gstin,phone,email,address) VALUES (?,?,?,?,?,?,?)');
                $branch->bind_param('iisssss',$uid,$businessId,$branchName,$gstin,$phone,$email,$address);
                if ($branch->execute()) { $branch->close(); bk_redirect('/dashboard.php'); }
                $branch->close();
                $db->query('DELETE FROM bk_businesses WHERE id=' . $businessId . ' AND user_id=' . $uid);
            } else { $stmt->close(); }
            $error='Could not save business details. Please try again.';
        }
    }
}
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Set up your business · BillKendra</title><meta name="theme-color" content="#102b25"><link rel="manifest" href="/manifest.webmanifest"><link rel="icon" href="/assets/icons/billkendra.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="/assets/icons/billkendra.svg"><link rel="stylesheet" href="/includes/auth.css">    <link rel="stylesheet" href="/assets/css/responsive.css?v=2">
</head><body><div class="shell"><aside class="visual"><div class="brand"><b>B</b>BillKendra</div><div><h1>First, tell us about your business.</h1><p>These details create your business workspace. You can update them later.</p></div><small>Step 1 of your BillKendra setup.</small></aside><main class="form-side"><div class="form-card"><div class="mobile-brand"><b>B</b>BillKendra</div><div class="eyebrow">BUSINESS SETUP</div><h2>Business details</h2><p class="sub">A few details to get your workspace ready.</p><?php if($error): ?><div class="alert"><?=bk_e($error)?></div><?php endif; ?><form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><div class="field"><label>Business / shop name</label><input name="business_name" maxlength="180" required value="<?=bk_e($_POST['business_name']??'')?>"></div><div class="field"><label>Business type</label><select name="business_type"><option value="">Select business type</option><?php foreach(['Retail shop','Clothing & garments','Grocery & general store','Wholesale','Electronics','Restaurant & food','Service business','Other'] as $t): ?><option value="<?=bk_e($t)?>" <?=($_POST['business_type']??'')===$t?'selected':''?>><?=bk_e($t)?></option><?php endforeach; ?></select></div><div class="field"><label>Business mobile number</label><input name="phone" type="tel" maxlength="25" value="<?=bk_e($_POST['phone']??'')?>"></div><div class="field"><label>GSTIN <span style="font-weight:400;color:#89948c">(optional)</span></label><input name="gstin" maxlength="15" value="<?=bk_e($_POST['gstin']??'')?>"></div><div class="field"><label>Business address</label><input name="address" maxlength="255" value="<?=bk_e($_POST['address']??'')?>"></div><button class="btn" type="submit">Save and open dashboard →</button></form><div class="switch">Signed in as <?=bk_e($user['email'])?></div></div></main></div><script src="/includes/analytics.js" defer></script>  <script src="/assets/js/mobile-nav.js?v=1" defer></script>
<script src="/assets/js/pwa.js" defer></script></body></html>