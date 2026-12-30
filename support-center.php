<?php
declare(strict_types=1);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#102b25">
<meta name="description" content="Official BillKendra help and support centre. Find product guidance, submit a support ticket and track your requests securely.">
<link rel="manifest" href="/manifest.webmanifest"><link rel="icon" href="/assets/icons/billkendra.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/css/responsive.css?v=3">
<title>Help & Support Centre | BillKendra</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7f4;color:#20352b;font:15px/1.6 system-ui,-apple-system,Segoe UI,Arial}
header{background:#102b25;color:#fff;padding:16px max(20px,calc((100% - 1050px)/2));display:flex;align-items:center;justify-content:space-between;gap:14px}
header a{color:#fff;text-decoration:none;font-weight:800}.nav{display:flex;gap:16px;flex-wrap:wrap;font-size:13px}
main{width:min(1050px,calc(100% - 30px));margin:34px auto 50px}
.hero{background:linear-gradient(135deg,#102b25,#1b6045);color:#fff;border-radius:16px;padding:clamp(24px,5vw,48px)}
.eyebrow{font-size:11px;letter-spacing:1.4px;font-weight:800;color:#b9e4c8;text-transform:uppercase}
h1{font-size:clamp(28px,5vw,42px);line-height:1.12;margin:9px 0}.hero p{max-width:650px;color:#e0eee5;margin:10px 0 0}
.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:22px}.btn{display:inline-flex;align-items:center;justify-content:center;padding:11px 16px;border-radius:8px;text-decoration:none;font-weight:750;background:#fff;color:#174b35}.btn.secondary{background:#ffffff18;color:#fff;border:1px solid #ffffff55}
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin:18px 0}
.card{background:#fff;border:1px solid #e0e8e1;border-radius:12px;padding:20px;min-height:165px}
.card .ico{font-size:22px;color:#26734d}.card h2{font-size:17px;margin:8px 0 5px}.card p{color:#68766d;font-size:13px;margin:0 0 12px}.card a{color:#176b48;font-weight:750;text-decoration:none}
.notice{background:#fff;border:1px solid #e0e8e1;border-radius:12px;padding:18px 20px;margin-top:14px}.notice h2{font-size:16px;margin:0 0 8px}.notice p{font-size:13px;color:#5e6c63;margin:5px 0}
footer{margin-top:25px;color:#718078;font-size:12px;display:flex;gap:12px;justify-content:space-between;flex-wrap:wrap}footer a{color:#26734d}
@media(max-width:760px){.grid{grid-template-columns:1fr 1fr}}@media(max-width:500px){header{align-items:flex-start;flex-direction:column}.grid{grid-template-columns:1fr}main{margin:16px auto 32px}.hero{border-radius:12px}}
</style>
</head>
<body>
<header><a href="/">BILLKENDRA</a><nav class="nav"><a href="/pricing.php">Pricing</a><a href="/user-manual.php">User Manual</a><a href="/contact.php">Contact</a><a href="/login.php">Login</a></nav></header>
<main>
<section class="hero">
<div class="eyebrow">Official Help Centre</div>
<h1>How can we help?</h1>
<p>Find answers about billing, purchases, inventory, reports, subscriptions and your BillKendra account. For account-specific help, use a private support ticket so your conversation stays organised.</p>
<div class="actions"><a class="btn" href="/login.php">Sign in to get support</a><a class="btn secondary" href="/user-manual.php">Read User Manual</a></div>
</section>
<section class="grid" aria-label="Support options">
<article class="card"><div class="ico">▣</div><h2>Help Assistant</h2><p>Get guided help for common BillKendra features and workflows.</p><a href="/login.php">Open after sign in →</a></article>
<article class="card"><div class="ico">＋</div><h2>Create a Support Ticket</h2><p>Send a private request for account, billing, payment or technical issues.</p><a href="/login.php">Sign in to create ticket →</a></article>
<article class="card"><div class="ico">☷</div><h2>Track Your Requests</h2><p>Continue an existing conversation and check support replies.</p><a href="/login.php">Sign in to view requests →</a></article>
</section>
<section class="notice">
<h2>Privacy and payment safety</h2>
<p>Never share your password, OTP, UPI PIN, full card number or banking credentials with anyone claiming to provide support.</p>
<p>Share only the details needed to investigate your issue. For payment questions, use the order ID or payment reference; hide unrelated personal information in any screenshot.</p>
</section>
<section class="notice">
<h2>Response time</h2>
<p>We generally aim to reply to support tickets within 24–48 hours. Complex issues may take longer. Please continue in the same ticket instead of creating duplicate requests.</p>
<p>WhatsApp support is not currently published. BillKendra will list a dedicated support contact here only after it is configured.</p>
</section>
<footer><span>© <?=date('Y')?> BillKendra</span><span><a href="/contact.php">Contact</a> · <a href="/privacy-policy.php">Privacy</a> · <a href="/grievance.php">Grievance</a> · <a href="/terms.php">Terms</a></span></footer>
</main>
<script src="/includes/analytics.js?v=20261229-3" defer></script>
</body></html>