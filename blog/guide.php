<?php
// Dedicated route for an individual BillKendra tool guide.
$requestedSlug = strtolower(trim((string)($_GET['slug'] ?? $_GET['tool'] ?? '')));
$requestedSlug = preg_replace('/[^a-z0-9-]/', '', $requestedSlug);
if ($requestedSlug === '') {
    header('Location: /blog/', true, 302);
    exit;
}
$_GET['tool'] = $requestedSlug;
require __DIR__ . '/index.php';
