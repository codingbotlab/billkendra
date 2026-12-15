<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
?><!doctype html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard — BillKendra</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f6fa;color:#182235;font:15px system-ui,-apple-system,Segoe UI,sans-serif}.top{height:68px;background:#111827;color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 max(18px,calc((100% - 1080px)/2))}.logo{font-size:22px;font-weight:850}.logo span{color:#91a8ff}.logout{color:#fff;text-decoration:none;border:1px solid #536078;padding:9px 13px;border-radius:8px}.wrap{max-width:1080px;margin:34px auto;padding:0 18px}.muted{color:#718096}.hero{display:flex;justify-content:space-between;align-items:center;gap:18px;flex-wrap:wrap}.hero h1{margin:0 0 7px;font-size:28px}.btn{display:inline-block;background:#315efb;color:#fff;text-decoration:none;padding:12px 17px;border-radius:9px;font-weight:750}.notice{background:#fff8e8;border:1px solid #f0dfb8;color:#72551a;padding:14px 16px;border-radius:10px;line-height:1.55;margin:22px 0}.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}.card{background:#fff;border:1px solid #e5eaf2;border-radius:13px;padding:20px}.card h2{font-size:17px;margin:0 0 8px}.card p{color:#718096;line-height:1.55;margin:0 0 14px}.card a{color:#315efb;font-weight:700;text-decoration:none}.status{font-size:12px;color:#66758c;background:#f0f3f8;padding:5px 8px;border-radius:20px;display:inline-block;margin-bottom:12px}@media(max-width:650px){.wrap{margin:22px auto}.grid{grid-template-columns:1fr}.hero h1{font-size:23px}}
</style>
</head>
<body>
<header class="top"><div class="logo">Bill<span>Kendra</span></div><a class="logout" href="logout.php">Logout</a></header>
<main class="wrap">
<div class="hero"><div><h1>Welcome, <?=h((string)$_SESSION['user_name'])?></h1><div class="muted"><?=h((string)$_SESSION['business_name'])?> · Free plan</div></div><a class="btn" href="app.html">Open billing workspace →</a></div>
<div class="notice"><b>Important:</b> Your account and login are active. The billing workspace currently saves bills, products and customers in this browser only. It is not yet connected to your account database or cloud sync. Do not use it as your only copy of important business records; download backups regularly.</div>
<div class="grid">
<section class="card"><span class="status">Available in browser workspace</span><h2>Billing & Invoices</h2><p>Create bills, calculate item totals and discounts, and print invoices.</p><a href="app.html">Open billing →</a></section>
<section class="card"><span class="status">Available in browser workspace</span><h2>Products & Stock</h2><p>Maintain a simple product list with selling prices and stock quantities.</p><a href="app.html">Open products →</a></section>
<section class="card"><span class="status">Available in browser workspace</span><h2>Customers</h2><p>Save customer names, phone numbers, email addresses and addresses.</p><a href="app.html">Open customers →</a></section>
</div>
<section class="card" style="margin-top:16px"><h2>Account status</h2><p style="margin-bottom:0">Login is connected to the BillKendra account database. Account-linked invoices, online data storage, GST-ready invoice validation, subscriptions and cloud backup are still under development.</p></section>
</main>
</body>
</html>
