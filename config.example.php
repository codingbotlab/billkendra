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

// Email sender used for registration and password-reset OTP messages. Create this mailbox on Hostinger first.
define('BK_MAIL_FROM_EMAIL', 'admin@billkendra.com');
// Destination for new support tickets, customer replies and feedback notifications.
define('BK_SUPPORT_NOTIFY_EMAIL', 'maddyhunk30@gmail.com');
define('BK_SUPPORT_NOTIFY_FROM_EMAIL', 'admin@billkendra.com');

// Public business/support details used on the Contact and Grievance pages. Fill these in private config.php before launch.
define('BK_LEGAL_NAME', '');
define('BK_SUPPORT_EMAIL', '');
define('BK_SUPPORT_PHONE', '');
define('BK_BUSINESS_ADDRESS', '');

// Optional AI-powered Help Assistant. Keep this key ONLY in private config.php or a server environment variable.
// Without a key, the built-in assistant still searches the User Manual and returns relevant steps.
// AI mode sends the user's question and relevant public manual excerpts to the configured API; do not enter private business data in chat.
// An adult account owner should manage any external API access and usage.
// define('BK_OPENAI_API_KEY', '');
define('BK_OPENAI_MODEL', 'gpt-6-luna');

// Razorpay credentials must be configured privately on the hosting server.
// Preferred server environment variable names:
// RAZORPAY_KEY_ID, RAZORPAY_KEY_SECRET, RAZORPAY_WEBHOOK_SECRET
// If PHP on your hosting cannot read environment variables, use these constants
// in the private config.php file (never commit real values to GitHub):
// define('BK_RAZORPAY_KEY_ID', 'YOUR_RAZORPAY_KEY_ID');
// define('BK_RAZORPAY_KEY_SECRET', 'YOUR_RAZORPAY_KEY_SECRET');
// define('BK_RAZORPAY_WEBHOOK_SECRET', 'YOUR_RAZORPAY_WEBHOOK_SECRET');
// PHP does not load a plain .env file automatically. Keep /.env in .gitignore.
