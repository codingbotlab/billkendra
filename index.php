<?php
require __DIR__ . '/includes/bootstrap.php';

// Signed-in users always go to their account dashboard.
if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php', true, 302);
    exit;
}

// On a fresh installation, send visitors straight to first-time business signup.
if ($database_available && $mysqli instanceof mysqli) {
    try {
        $result = $mysqli->query('SELECT COUNT(*) AS total_users FROM users');
        $row = $result ? $result->fetch_assoc() : null;
        if ($row && (int)$row['total_users'] === 0) {
            header('Location: register.php', true, 302);
            exit;
        }
    } catch (Throwable $e) {
        // If the database/table is not ready, keep the public landing page available.
        error_log('BillKendra first-run check failed: ' . $e->getMessage());
    }
}

// Existing installations continue to show the public landing page to guests.
readfile(__DIR__ . '/index.html');
