<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user=bk_require_login();
?><!doctype html><html lang="en"><head><?php require_once __DIR__.'/includes/theme-runtime.php'; ?><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>BillKendra Workspace</title><style>html,body{margin:0;min-height:100%;background:#888;font:13px Tahoma,"Segoe UI",Arial,sans-serif}.bk-workspace-blank{min-height:calc(100vh - 94px);background:#888}</style></head><body><?php require __DIR__.'/includes/main-nav.php'; ?><main class="bk-workspace-blank" aria-label="Workspace"></main><script src="/assets/js/mobile-nav.js?v=1" defer></script></body></html>