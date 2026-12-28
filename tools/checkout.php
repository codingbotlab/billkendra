<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/pass.php';
$db = bk_db();
bk_tools_pass_schema($db);
$user = bk_require_login();
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>All Tools Pass Checkout | BillKendra</title><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#f5f7fb;color:#182238;font:15px/1.55 system-ui,Arial}.box{max-width:560px;margin:55px auto;padding:26px;background:#fff;border:1px solid #e4e9f2;border-radius:15px}.muted{color:#738096}.btn{display:inline-block;padding:11px 15px;border-radius:8px;background:#202b49;color:#fff;text-decoration:none;font-weight:750}</style></head><body><main class="box"><h1>All Tools Pass checkout</h1><p>Monthly price: <b>₹<?=bk_e(number_format(bk_tools_pass_price_paise($db)/100,2))?></b></p><p class="muted">Online payments are currently turned off for this separate membership. This page will not create a Razorpay order or collect money. Your existing Billing Pro / Business subscription and its payment flow are not affected.</p><a class="btn" href="/tools/pass.php">Back to All Tools Pass</a></main></body></html>
