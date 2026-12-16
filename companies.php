<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user = bk_require_login();
$uid = (int)$user['id'];
$db = bk_db();
$businessStmt = $db->prepare('SELECT business_name FROM bk_businesses WHERE user_id=? ORDER BY id LIMIT 1');
$businessStmt->bind_param('i',$uid); $businessStmt->execute(); $businessInfo=$businessStmt->get_result()->fetch_assoc(); $businessStmt->close();
$businessName = (string)($businessInfo['business_name'] ?? 'My Business');
$userName = trim((string)($user['name'] ?? 'Account'));
$userInitial = strtoupper(substr($userName !== '' ? $userName : 'B',0,1));
$today = date('d M Y');

$db->query("CREATE TABLE IF NOT EXISTS bk_companies (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 company_name VARCHAR(180) NOT NULL,
 gstin VARCHAR(15) DEFAULT NULL,
 phone VARCHAR(25) DEFAULT NULL,
 email VARCHAR(190) DEFAULT NULL,
 address VARCHAR(255) DEFAULT NULL,
 state VARCHAR(100) DEFAULT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME DEFAULT NULL,
 INDEX idx_company_user (user_id),
 CONSTRAINT fk_bk_company_user FOREIGN KEY (user_id) REFERENCES bk_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Backfill the company created during signup for accounts created before this flow was linked.
$db->query("INSERT INTO bk_companies (user_id,company_name,gstin,phone,email,address)
 SELECT b.user_id,b.business_name,b.gstin,b.phone,b.email,b.address
 FROM bk_businesses b
 WHERE b.user_id=" . $uid . " AND NOT EXISTS (SELECT 1 FROM bk_companies c WHERE c.user_id=b.user_id)");

$error = '';
$notice = '';
$editId = (int)($_GET['edit'] ?? 0);
$editing = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 if (!bk_verify_csrf()) { http_response_code(419); exit('Session expired. Please go back and try again.'); }
 $action = (string)($_POST['action'] ?? '');
 if ($action === 'save') {
  $id = (int)($_POST['id'] ?? 0);
  $companyName = trim((string)($_POST['company_name'] ?? ''));
  $gstin = strtoupper(trim((string)($_POST['gstin'] ?? '')));
  $phone = trim((string)($_POST['phone'] ?? ''));
  $email = trim((string)($_POST['email'] ?? ''));
  $address = trim((string)($_POST['address'] ?? ''));
  $state = trim((string)($_POST['state'] ?? ''));
  if ($companyName === '') $error = 'Company name is required.';
  elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Enter a valid email address.';
  elseif ($gstin !== '' && !preg_match('/^[0-9A-Z]{15}$/', $gstin)) $error = 'GSTIN must contain 15 letters/numbers.';
  else {
   if ($id > 0) {
    $stmt = $db->prepare('UPDATE bk_companies SET company_name=?,gstin=?,phone=?,email=?,address=?,state=?,updated_at=NOW() WHERE id=? AND user_id=?');
    $stmt->bind_param('ssssssii', $companyName,$gstin,$phone,$email,$address,$state,$id,$uid);
    $stmt->execute(); $stmt->close(); $notice = 'Company updated successfully.';
   } else {
    $stmt = $db->prepare('INSERT INTO bk_companies (user_id,company_name,gstin,phone,email,address,state) VALUES (?,?,?,?,?,?,?)');
    $stmt->bind_param('issssss', $uid,$companyName,$gstin,$phone,$email,$address,$state);
    $stmt->execute(); $stmt->close(); $notice = 'Company added successfully.';
   }
   $editId = 0;
  }
 }
}

if ($editId > 0) {
 $stmt = $db->prepare('SELECT * FROM bk_companies WHERE id=? AND user_id=?');
 $stmt->bind_param('ii',$editId,$uid); $stmt->execute(); $editing=$stmt->get_result()->fetch_assoc(); $stmt->close();
 if (!$editing) $editId=0;
}
$stmt=$db->prepare('SELECT * FROM bk_companies WHERE user_id=? ORDER BY id DESC');
$stmt->bind_param('i',$uid); $stmt->execute(); $result=$stmt->get_result(); $companies=[];
while($row=$result->fetch_assoc()) $companies[]=$row;
$stmt->close();
$showForm = isset($_GET['add']) || $editId > 0 || $error !== '';
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Company Master | BillKendra</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f3;color:#243129;font:13px Inter,system-ui,Arial,sans-serif}.top{height:58px;background:#172b25;color:#fff;display:flex;align-items:center;padding:0 22px;gap:26px;box-shadow:0 2px 7px #12251d22}.logo{font-size:19px;font-weight:800;letter-spacing:-.6px;color:white;text-decoration:none;white-space:nowrap}.logo b{color:#b7e47d}.business-label{font-size:12px;color:#d5e1d9;border-left:1px solid #ffffff2b;padding-left:22px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.top .right{margin-left:auto;display:flex;align-items:center;gap:17px;color:#dce7df;font-size:12px}.user-link{display:flex;align-items:center;gap:9px;color:#fff;text-decoration:none;font-weight:600}.avatar{width:30px;height:30px;border-radius:50%;background:#d5edbd;color:#254b35;display:grid;place-items:center;font-weight:800}.menubar{height:43px;background:#fff;border-bottom:1px solid #e3e9e4;display:flex;align-items:stretch;padding:0 20px;gap:3px;overflow-x:auto;white-space:nowrap}.menu{display:flex;align-items:center;gap:8px;padding:0 15px;color:#536158;text-decoration:none;font-weight:600;border-bottom:2px solid transparent}.menu i{font-size:14px}.menu.active{color:#176b4b;border-bottom-color:#176b4b;background:#f8fbf8}.menu.disabled{color:#a4ada7;cursor:default}.wrap{width:100%;max-width:none;margin:0;padding:24px}.head{display:flex;justify-content:space-between;align-items:center;margin-bottom:18px}.form-screen{position:fixed;z-index:20;inset:101px 0 0;background:#f3f6f3;padding:22px 24px;overflow:auto}.form-screen .panel{width:100%;min-height:100%;padding:24px}.form-screen form{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0 18px}.form-screen form>.field:nth-of-type(1),.form-screen form>.field:nth-of-type(6){grid-column:span 2}.form-screen .field textarea{min-height:110px}.form-actions{display:flex;gap:10px;align-items:center;align-self:end;margin-bottom:12px}.head h1{font-size:21px;margin:0 0 5px}.muted{color:#7d8981;font-size:11px}.grid{display:grid;grid-template-columns:minmax(0,1fr);gap:15px;align-items:stretch}.grid>.panel{width:100%;min-width:0}.grid>.panel:first-child form{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:0 12px}.grid>.panel:first-child form>.field:nth-of-type(1){grid-column:span 2}.grid>.panel:first-child form>.field:nth-of-type(5){grid-column:span 2}.grid>.panel:first-child form>.field:nth-of-type(6){grid-column:span 2}.grid>.panel:first-child form>.btn{align-self:end;justify-self:start;margin-bottom:12px}.panel{background:#fff;border:1px solid #e1e8e2;border-radius:8px;padding:17px}.panel h2{font-size:13px;margin:0 0 15px}.field{margin-bottom:12px}.field label{display:block;font-size:11px;font-weight:700;color:#526057;margin-bottom:6px}.field input,.field textarea{width:100%;border:1px solid #dce4dd;border-radius:5px;padding:10px;font:12px inherit;outline:none;background:#fff}.field input:focus,.field textarea:focus{border-color:#6ca783;box-shadow:0 0 0 2px #176b4b14}.field textarea{min-height:65px;resize:vertical}.row{display:grid;grid-template-columns:1fr 1fr;gap:9px}.btn{border:0;border-radius:5px;padding:10px 14px;font-weight:700;font-size:11px;cursor:pointer}.primary{background:#176b4b;color:#fff}.secondary{background:#edf2ed;color:#526057;text-decoration:none;display:inline-block}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:850px}.address-cell{white-space:normal;min-width:220px;max-width:340px;line-height:1.5;overflow-wrap:anywhere}th,td{text-align:left;padding:11px 9px;border-bottom:1px solid #edf1ed;font-size:11px}th{background:#f8faf8;color:#78847d;font-weight:700}td strong{font-size:12px}.actions{display:flex;gap:7px;align-items:center}.actions a{color:#176b4b;font-weight:700}.alert{padding:10px 12px;border-radius:5px;margin-bottom:13px;background:#edf7ed;color:#286443}.alert.err{background:#fff1ef;color:#a33e35}.empty{text-align:center;padding:35px;color:#87938a}.count{font-size:11px;color:#7b887f}@media(max-width:800px){.form-screen{inset:101px 0 0;padding:12px}.form-screen form{grid-template-columns:repeat(2,minmax(0,1fr))}.wrap{padding:16px 12px}.head{align-items:flex-start}.top{padding:0 13px;gap:12px}.business-label{display:none}.top .right{gap:9px}.menubar{padding:0 7px}.menu{padding:0 11px}}
</style></head><body>
<header class="top"><a class="logo" href="/dashboard.php"><b>B</b>illKendra</a><div class="business-label"><i class="bi bi-building"></i>&nbsp; <?=$e($businessName)?></div><div class="right"><span><?=date('d M Y')?></span><a class="user-link" href="/logout.php" title="Logout"><span class="avatar"><?=$e($userInitial)?></span><span><?=$e($userName)?></span><i class="bi bi-box-arrow-right"></i></a></div></header>
<nav class="menubar" aria-label="Main menu"><a class="menu" href="/dashboard.php"><i class="bi bi-grid-1x2"></i> Dashboard</a><a class="menu active" href="/companies.php"><i class="bi bi-building"></i> Company</a><span class="menu disabled" title="Module is not available yet"><i class="bi bi-receipt"></i> Sales</span><span class="menu disabled" title="Module is not available yet"><i class="bi bi-bag"></i> Purchase</span><span class="menu disabled" title="Module is not available yet"><i class="bi bi-box-seam"></i> Products</span><span class="menu disabled" title="Module is not available yet"><i class="bi bi-people"></i> Parties</span><span class="menu disabled" title="Module is not available yet"><i class="bi bi-cash-coin"></i> Expenses</span><span class="menu disabled" title="Module is not available yet"><i class="bi bi-bar-chart"></i> Reports</span><span class="menu disabled" title="Module is not available yet"><i class="bi bi-gear"></i> Settings</span></nav>
<main class="wrap"><div class="head"><div><h1>Company Master</h1><div class="muted">Manage your business companies. Each company is private to your account.</div></div><div style="display:flex;align-items:center;gap:14px"><span class="count"><?=count($companies)?> companies</span><a class="btn primary" href="/companies.php?add=1"><i class="bi bi-plus-lg"></i> Add Company</a></div></div>
<?php if($notice): ?><div class="alert"><?=$e($notice)?></div><?php endif; ?><?php if($error): ?><div class="alert err"><?=$e($error)?></div><?php endif; ?>
<section class="panel">
<?php if($showForm): ?>
<div class="form-screen"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px"><div><h2 style="font-size:19px;margin:0 0 5px"><i class="bi bi-building-add"></i> <?=$editing?'Edit Company':'Add Company'?></h2><div class="muted">Enter company master details</div></div><a class="btn secondary" href="/companies.php"><i class="bi bi-x-lg"></i> Close</a></div>
<section class="panel"><form method="post"><input type="hidden" name="csrf_token" value="<?=bk_e(bk_csrf_token())?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=$editing?(int)$editing['id']:0?>">
<div class="field"><label>Company / Business Name *</label><input name="company_name" required maxlength="180" value="<?=$e($editing['company_name']??$_POST['company_name']??'')?>" placeholder="Enter company name"></div>
<div class="field"><label>GSTIN</label><input name="gstin" maxlength="15" value="<?=$e($editing['gstin']??$_POST['gstin']??'')?>" placeholder="15 digit GSTIN"></div>
<div class="field"><label>Phone</label><input name="phone" maxlength="25" value="<?=$e($editing['phone']??$_POST['phone']??'')?>"></div>
<div class="field"><label>Email</label><input type="email" name="email" maxlength="190" value="<?=$e($editing['email']??$_POST['email']??'')?>"></div>
<div class="field"><label>State</label><input name="state" maxlength="100" value="<?=$e($editing['state']??$_POST['state']??'')?>" placeholder="e.g. Uttar Pradesh"></div>
<div class="field"><label>Address</label><textarea name="address" maxlength="255" placeholder="Company address"><?=$e($editing['address']??$_POST['address']??'')?></textarea></div>
<div class="form-actions"><button class="btn primary" type="submit"><i class="bi bi-check2"></i> <?=$editing?'Update Company':'Save Company'?></button><a class="btn secondary" href="/companies.php">Cancel</a></div>
</form></section></div>
<?php endif; ?>
<section class="panel"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:13px"><h2 style="margin:0">Company List</h2><span class="count">Your saved companies</span></div>
<?php if(!$companies): ?><div class="empty"><i class="bi bi-building" style="font-size:26px"></i><p>No companies added yet.</p><small>Click Add Company to create your first company.</small></div><?php else: ?><div class="tablewrap"><table><thead><tr><th>Company Name</th><th>GSTIN</th><th>Phone</th><th>Email Address</th><th>Full Address</th><th>State</th><th>Edit</th></tr></thead><tbody><?php foreach($companies as $c): ?><tr><td><strong><?=$e($c['company_name'])?></strong></td><td><?=$e($c['gstin']?:'—')?></td><td><?=$e($c['phone']?:'—')?></td><td><?=$e($c['email']?:'—')?></td><td class="address-cell"><?=$e($c['address']?:'—')?></td><td><?=$e($c['state']?:'—')?></td><td><a href="/companies.php?edit=<?=(int)$c['id']?>" style="color:#176b4b;font-weight:700"><i class="bi bi-pencil"></i> Edit</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section></main><script src="/includes/analytics.js" defer></script></body></html>