<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_login();

if ($database_available && $mysqli instanceof mysqli) {
    try {
        $uid = (int)$_SESSION['user_id'];
        $stmt = $mysqli->prepare('SELECT completed FROM onboarding_profiles WHERE user_id=? LIMIT 1');
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $stmt->bind_result($completed);
        if ($stmt->fetch() && !(bool)$completed) {
            $stmt->close();
            header('Location: onboarding.php');
            exit;
        }
        $stmt->close();
    } catch (Throwable $e) {
        // Legacy accounts without an onboarding row remain able to use their workspace.
    }
}
readfile(__DIR__ . '/app.html');
