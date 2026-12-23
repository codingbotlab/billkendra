<?php
declare(strict_types=1);

/*
 * Temporary Sales POS diagnostic wrapper.
 * Access this file instead of sales.php to catch parse/startup errors from
 * sales.php itself, which an error handler inside sales.php cannot catch.
 */
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
}
register_shutdown_function(static function (): void {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) http_response_code(500);
        echo '<pre style="white-space:pre-wrap;background:#fff3f3;color:#900;padding:16px">';
        echo 'FATAL: ' . htmlspecialchars($e['message'], ENT_QUOTES, 'UTF-8');
        echo "\nFILE: " . htmlspecialchars($e['file'], ENT_QUOTES, 'UTF-8');
        echo "\nLINE: " . (int)$e['line'] . '</pre>';
    }
});
echo '<div style="padding:10px;background:#eef6ff;font:14px Arial">Sales diagnostic wrapper started. PHP ' . PHP_VERSION . '</div>';
try {
    require __DIR__ . '/sales.php';
} catch (Throwable $e) {
    if (!headers_sent()) http_response_code(500);
    echo '<pre style="white-space:pre-wrap;background:#fff3f3;color:#900;padding:16px">';
    echo htmlspecialchars(get_class($e) . ': ' . $e->getMessage(), ENT_QUOTES, 'UTF-8');
    echo "\nFILE: " . htmlspecialchars($e->getFile(), ENT_QUOTES, 'UTF-8');
    echo "\nLINE: " . (int)$e->getLine() . '</pre>';
    $sourcePath = $e->getFile();
    $sourceLines = @file($sourcePath);
    if (is_array($sourceLines)) {
        $from = max(1, (int)$e->getLine() - 5);
        $to = min(count($sourceLines), (int)$e->getLine() + 5);
        echo '<pre style="white-space:pre-wrap;background:#f4f7fb;color:#182334;padding:16px">';
        echo "Actual server source around the error:\n";
        for ($n = $from; $n <= $to; $n++) {
            echo str_pad((string)$n, 4, ' ', STR_PAD_LEFT) . ' ' . htmlspecialchars(rtrim($sourceLines[$n - 1]), ENT_QUOTES, 'UTF-8') . "\n";
        }
        echo '</pre>';
    }
}
