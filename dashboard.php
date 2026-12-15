<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
redirect_if_logged_in();
header('Location: app.html');
exit;
