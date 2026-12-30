<?php
declare(strict_types=1);
$slug = strtolower(trim((string)($_GET['slug'] ?? '')));
$slug = preg_replace('/[^a-z0-9-]/', '', $slug);
if ($slug === '') { header('Location: /bill-guides/', true, 302); exit; }
require __DIR__ . '/index.php';
