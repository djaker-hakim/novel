<?php
define('ROOT', dirname(__DIR__));
define('STORAGE', ROOT . '/storage');
define('DATABASE_DIR', ROOT . '/database');
define('VIEWS', ROOT . '/views');
define('LANG_DIR', ROOT . '/lang');
define('PUBLIC_DIR', ROOT . '/public');
define('PAGE_SCRIPTS_DIR', ROOT . '/controllers/pages');

$config = require ROOT . '/config.php';
$appConfig = STORAGE . '/app.json';
if (is_file($appConfig)) {
    $local = json_decode((string) @file_get_contents($appConfig), true);
    if (is_array($local)) {
        $config = array_merge($config, $local);
    }
}
$GLOBALS['config'] = $config;

// Composer autoloader (PSR-4 + classmap + helper functions).
require ROOT . '/vendor/autoload.php';

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

if (config('debug')) {
    error_reporting(E_ALL);
    ini_set('display_errors', '0'); // errors go through the handler below, never raw
} else {
    error_reporting(0);
}

set_error_handler(function (int $no, string $msg, string $file, int $line) {
    if (!(error_reporting() & $no)) {
        return false;
    }
    throw new \ErrorException($msg, 0, $no, $file, $line);
});
