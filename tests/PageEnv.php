<?php
namespace Novel\Tests;

final class PageEnv
{
    public static string $root;
    public static string $storage;
    public static string $database;
    public static string $views;
    public static string $pages;

    public static function boot(): void
    {
        if (defined('PAGE_ENV_BOOTED')) {
            return;
        }

        self::$root = dirname(__DIR__);
        $tmp = sys_get_temp_dir() . '/novel-pages-test-' . bin2hex(random_bytes(4));
        self::$storage = $tmp . '/storage';
        self::$database = $tmp . '/database';
        self::$views = $tmp . '/views';
        self::$pages = $tmp . '/controllers/pages';

        foreach ([self::$storage . '/cache', self::$storage . '/backups', self::$database, self::$views, self::$pages] as $dir) {
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
        }

        if (!defined('ROOT')) {
            define('ROOT', self::$root);
        }
        if (!defined('STORAGE')) {
            define('STORAGE', self::$storage);
        }
        if (!defined('DATABASE_DIR')) {
            define('DATABASE_DIR', self::$database);
        }
        if (!defined('VIEWS')) {
            define('VIEWS', self::$views);
        }
        if (!defined('LANG_DIR')) {
            define('LANG_DIR', self::$root . '/lang');
        }
        if (!defined('PUBLIC_DIR')) {
            define('PUBLIC_DIR', self::$root . '/public');
        }
        if (!defined('PAGE_SCRIPTS_DIR')) {
            define('PAGE_SCRIPTS_DIR', self::$pages);
        }

        $GLOBALS['config'] = array_merge($GLOBALS['config'] ?? [], [
            'langs'        => ['en', 'fr', 'ar'],
            'default_lang' => 'en',
            'rtl'          => ['ar'],
            'backups'      => 10,
            'debug'        => false,
        ]);

        define('PAGE_ENV_BOOTED', true);
    }

    public static function reset(): void
    {
        // Clear page store
        $file = STORAGE . '/pages.json';
        if (is_file($file)) {
            @unlink($file);
        }
        $dbDir = defined('DATABASE_DIR') ? DATABASE_DIR : (STORAGE);
        foreach (glob($dbDir . '/*.sqlite*') ?: [] as $dbFile) {
            if (is_file($dbFile)) {
                @unlink($dbFile);
            }
        }
        foreach (glob(STORAGE . '/*.sqlite*') ?: [] as $dbFile) {
            if (is_file($dbFile)) {
                @unlink($dbFile);
            }
        }
        foreach (glob(STORAGE . '/*.json.migrated') ?: [] as $migrated) {
            if (is_file($migrated)) {
                @unlink($migrated);
            }
        }
        foreach (glob(STORAGE . '/backups/*') ?: [] as $dir) {
            self::rrmdir($dir);
        }
        foreach (glob(STORAGE . '/cache/*') ?: [] as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        // Clear generated views/scripts
        self::rrmdir(VIEWS);
        @mkdir(VIEWS, 0775, true);
        self::rrmdir(self::$pages);
        @mkdir(self::$pages, 0775, true);

        if (class_exists(\Novel\Core\AppDb::class)) {
            \Novel\Core\AppDb::reset();
        }
        \Novel\Core\Lang::$locale = 'en';
        \Novel\Core\Lang::$raw = false;
        \Novel\Core\View::$preview = null;
    }

    public static function cleanup(): void
    {
        $tmp = dirname(self::$storage);
        if (is_dir($tmp)) {
            self::rrmdir($tmp);
        }
    }

    public static function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if (!$items) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                self::rrmdir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
