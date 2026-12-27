<?php
declare(strict_types=1);

/*
 * MediaKendra uses its OWN database and SMTP mailbox.
 * Fill these values in Hostinger after creating a separate MySQL database
 * and the mailbox admin@billkendra.com. Never commit real passwords.
 */
const MK_DB_HOST = 'localhost';
const MK_DB_NAME = 'YOUR_MEDIAKENDRA_DATABASE';
const MK_DB_USER = 'YOUR_MEDIAKENDRA_DB_USER';
const MK_DB_PASS = 'SET_DATABASE_PASSWORD_HERE';

const MK_SMTP_HOST = 'smtp.hostinger.com';
const MK_SMTP_PORT = 587;
const MK_SMTP_USER = 'admin@billkendra.com';
const MK_SMTP_PASS = 'SET_MAILBOX_PASSWORD_HERE';
const MK_FROM_EMAIL = 'admin@billkendra.com';
const MK_FROM_NAME = 'MediaKendra';

const MK_APP_NAME = 'MediaKendra';
const MK_BASE_URL = ''; // Optional, e.g. https://billkendra.com/mediakendra
const MK_OTP_MINUTES = 10;

function mk_db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    if (str_contains(MK_DB_NAME, 'YOUR_') || str_contains(MK_DB_USER, 'YOUR_') || MK_DB_PASS === 'SET_DATABASE_PASSWORD_HERE') {
        throw new RuntimeException('MediaKendra database credentials are not configured in config.php.');
    }
    $dsn = 'mysql:host=' . MK_DB_HOST . ';dbname=' . MK_DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, MK_DB_USER, MK_DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}
