<?php
require __DIR__ . '/includes/bootstrap.php';

// A signed-in user should land in their account, not see the public login links.
if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php', true, 302);
    exit;
}

// Guests continue to see the existing public landing page.
readfile(__DIR__ . '/index.html');
