<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
bk_require_login();
if (function_exists('bk_is_super_admin') && bk_is_super_admin()) {
    bk_redirect('/admin/?tab=pos_settings');
}
bk_redirect('/dashboard.php');
