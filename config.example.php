<?php
// Copy this file to config.php in Hostinger File Manager and enter your database credentials.
// Never commit config.php or share database passwords in chat.
define('BK_DB_HOST', 'localhost');
define('BK_DB_NAME', 'YOUR_DATABASE_NAME');
define('BK_DB_USER', 'YOUR_DATABASE_USER');
define('BK_DB_PASS', 'YOUR_DATABASE_PASSWORD');
define('BK_APP_URL', 'https://billkendra.com');

// BillKendra Super Admin account allowlist. Keep config.php private in Hostinger.
// After this account exists, set bk_users.role='admin' for this email in phpMyAdmin, then log out and back in.
define('BK_SUPER_ADMIN_EMAIL', 'admin@billkendra.com');

// Add Razorpay credentials only after the eligible merchant account is approved.
// Never commit real payment credentials to GitHub.
// define('BK_RAZORPAY_KEY_ID', 'YOUR_RAZORPAY_KEY_ID');
// define('BK_RAZORPAY_KEY_SECRET', 'YOUR_RAZORPAY_KEY_SECRET');
// define('BK_RAZORPAY_WEBHOOK_SECRET', 'YOUR_RAZORPAY_WEBHOOK_SECRET');
