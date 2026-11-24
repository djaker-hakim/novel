<?php
/**
 * Serve Novel with PHP's built-in server.
 *
 * Usage:  php serve.php [port]
 * Then open http://127.0.0.1:<port>
 */
$host = '127.0.0.1';
$port = $argv[1] ?? '8080';
$root = __DIR__;

// Make sure the writable folders exist.
foreach (['storage', 'storage/sessions', 'storage/cache', 'storage/backups', 'public/uploads'] as $dir) {
    $full = $root . '/' . $dir;
    if (!is_dir($full)) {
        @mkdir($full, 0775, true);
    }
}

$router = $root . '/core/server-router.php';
$public = $root . '/public';
$cmd = escapeshellarg(PHP_BINARY)
     . ' -S ' . $host . ':' . $port
     . ' -t ' . escapeshellarg($public)
     . ' ' . escapeshellarg($router);

echo "Serving Novel at http://$host:$port\n";
echo "Press Ctrl+C to stop.\n";
passthru($cmd, $code);
exit($code);
