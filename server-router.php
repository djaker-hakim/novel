<?php
/**
 * Router for PHP's built-in server: serves real files from public/,
 * everything else goes through the front controller.
 */
$public = __DIR__ . '/public';
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$path = $public . $uri;

if ($uri !== '/' && is_file($path)) {
    return false; // let the built-in server serve the static file
}

require $public . '/index.php';