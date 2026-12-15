<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
$displayName = (string)($_SESSION['user_name'] ?? 'User');
$businessName = (string)($_SESSION['business_name'] ?? 'My business');
$plan = ucfirst((string)($_SESSION['plan'] ?? 'free'));
?><!doctype html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#111827">
<title>Dashboard — BillKendra</title>
<style>
:root{--navy:#111827;--ink:#182235;--muted:#718096;--blue:#315efb;--line:#e7ebf2;--bg:#f5f7fb}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px Inter,system-ui,-apple-system,Segoe UI,sans-serif}.top{height:68px;background:var(--navy);color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 max(20px,calc((100% - 1180px)/2));position:sticky;top:0;z-index:5}.logo{font-size:23px;font-weight:850;letter-spacing:-.8px}.logo span{color:#91a8ff}.topright{display:flex;align-items:center;gap:13px}.plan{font-size:12px;color:#d6def0;background:#26344d;border:1px solid #3b4b68;padding:7px 11px;border-radius:20px}.logout{color:#fff;text-decoration:none;border:1px solid #536078;padding:9px 13px;border-radius:8px;font-weight:650}.layout{max-width:1180px;margin:0 auto;padding:34px 20px 55px}.welcome{display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap;margin-bottom:25px}.welcome h1{font-size:29px;letter-spacing:-.8px;margin:0 0 6px}.muted{color:var(--muted)}.primary{display:inline-flex;align-items:center;justify-content:center;background:var(--blue);color:#fff;text-decoration:none;padding:12px 17px;border-radius:10px;font-weight:750;box-shadow:0 5px 14px #315efb26}.sectionTitle{font-size:17px;font-weight:800;margin:30px 0 14px}.quick{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}.tile{background:#fff;border:1px solid var(--line);border-radius:15px;padding:21px;min-height:180px;display:flex;flex-direction:column;align-items:flex-start;box-shadow:0 4px 15px #17264a06}.tileIcon{width:43px;height:43px;border-radius:12px;background:#edf1ff;color:var(--blue);display:grid;place-items:center;font-size:21px;font-weight:800;margin-bottom:16px}.tile h2{font-size:17px;margin:0 0 7px}.tile p{font-size:13px;line-height:1.6;color:var(--muted);margin:0 0 16px}.tile a{margin-top:auto;color:var(--blue);text-decoration:none;font-weight:750;font-size:13px}.notice{display:flex;gap:12px;align-items:flex-start;background:#fff9e9;border:1px solid #f0e2bf;color:#70551c;padding:15px 17px;border-radius:12px;line-height:1.55;margin-top:23px;font-size:13px}.notice b{display:block;margin-bottom:3px}.lower{display:grid;grid-template-columns:1.3fr .7fr;gap:16px;margin-top:18px}.panel{background:#fff;border:1px solid var(--line);border-radius:15px;padding:21px}.panel h2{font-size:16px;margin:0 0 8px}.panel p{font-size:13px;color:var(--muted);line-height:1.65;margin:0}.accountline{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid var(--line);font-size:13px}.accountline:last-child{border:0}.accountline span:first-child{color:var(--muted)}.tag{color:#16734f;background:#e9f8f0;padding:4px 8px;border-radius:20px;font-size:11px;font-weight:750}@media(max-width:760px){.quick{grid-template-columns:1fr}.lower{grid-template-columns:1fr}.layout{padding-top:25px}.welcome h1{font-size:24px}}@media(max-width:420px){.top{padding:0 14px}.logo{font-size:20px}.plan{display:none}.layout{padding-left:14px;padding-right:14px}}
</style>
</head>
<body>
<header class="top"><div class="logo">Bill<span>Kendra</span></div><div class="topright"><span class="plan"><?=h($plan)?> plan</span><a class="logout" href="logout.php">Logout</a></div></header>
<main class="layout">
<section class="welcome"><div><h1>Namaste, <?=h($displayName)?> 👋</h1><div class="muted"><?=h($businessName)?> · Aapka business workspace</div></div><a class="primary" href="app.html">Open Billing Workspace&nbsp; →</a></section>
<div class="sectionTitle">Aap kya karna chahenge?</div>
<section class="quick">
<article class="tile"><div class="tileIcon">▤</div><h2>Billing & Invoices</h2><p>Naya bill banayein, invoice print karein aur purane bills dekhein.</p><a href="app.html">Billing kholein →</a></article>
<article class="tile"><div class="tileIcon">▦</div><h2>Products & Inventory</h2><p>Apne products, prices aur stock ki list manage karein.</p><a href="app.html">Products kholein →</a></article>
<article class="tile"><div class="tileIcon">♙</div><h2>Customers</h2><p>Customer details save karein aur apni customer list dekhein.</p><a href="app.html">Customers kholein →</a></article>
</section>
<div class="notice"><div>ⓘ</div><div><b>Workspace data ke baare mein zaroori jaankari</b>Abhi billing workspace ka data isi browser ke local storage mein save hota hai. Yeh account database ya cloud se sync nahi hota. Zaroori records ka JSON backup download karke rakhein.</div></div>
<section class="lower">
<article class="panel"><h2>BillKendra workspace</h2><p>Yeh aapka account dashboard hai. Billing, products aur customers ke tools filhaal browser workspace mein chal rahe hain. Account ke saath data sync aur cloud backup abhi development mein hain.</p></article>
<article class="panel"><h2>Account details</h2><div class="accountline"><span>Business</span><strong><?=h($businessName)?></strong></div><div class="accountline"><span>Plan</span><strong><?=h($plan)?></strong></div><div class="accountline"><span>Login status</span><span class="tag">Logged in</span></div></article>
</section>
</main>
</body>
</html>
