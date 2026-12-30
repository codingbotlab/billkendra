<?php
declare(strict_types=1);
$name = (string)($_GET['file'] ?? '');
if ($name === '' || basename($name) !== $name || preg_match('/[\\x00-\\x1F\\x7F]/', $name)) {
    http_response_code(400); exit('Invalid file name.');
}
$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
if (!in_array($ext, ['mp4','webm','mov','m4v'], true)) {
    http_response_code(404); exit('Video not found.');
}
$path = __DIR__ . '/videos/' . $name;
if (!is_file($path) || !is_readable($path)) {
    http_response_code(404); exit('Video not found.');
}
$mime = match ($ext) {
    'webm' => 'video/webm',
    'mov' => 'video/quicktime',
    default => 'video/mp4',
};
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($path));
header('Content-Disposition: attachment; filename="' . str_replace(['"', "\\", "\r", "\n"], '_', $name) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, no-store');
readfile($path);
exit;
