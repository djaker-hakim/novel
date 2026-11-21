<?php
namespace Novel\Core;
/**
 * Translations live in lang/<code>.json as a flat { "key": "translation" } map.
 * The key is the source text, so a missing translation simply shows the key.
 */
class Lang
{
    public static string $locale = 'en';
    /** Preview mode: ignore translation files and show the source text. */
    public static bool $raw = false;
    private static array $memo = [];

    public static function setLocale(string $lang): void
    {
        if (self::valid($lang)) {
            self::$locale = $lang;
        }
    }

    public static function valid(string $lang): bool
    {
        return in_array($lang, config('langs'), true);
    }

    public static function dir(?string $lang = null): string
    {
        return in_array($lang ?? self::$locale, config('rtl'), true) ? 'rtl' : 'ltr';
    }

    public static function path(string $lang): string
    {
        if (!preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $lang)) {
            throw new \InvalidArgumentException('Bad language code');
        }
        return LANG_DIR . "/$lang.json";
    }

    /** All strings for a language, served from a PHP-array cache (opcache friendly). */
    public static function all(string $lang): array
    {
        if (isset(self::$memo[$lang])) {
            return self::$memo[$lang];
        }
        $json = self::path($lang);
        if (!is_file($json)) {
            return self::$memo[$lang] = [];
        }
        $cache = STORAGE . "/cache/lang.$lang.php";
        if (is_file($cache) && filemtime($cache) >= filemtime($json)) {
            $data = include $cache;
            if (is_array($data)) {
                return self::$memo[$lang] = $data;
            }
        }
        $data = json_decode((string) file_get_contents($json), true);
        $data = is_array($data) ? $data : [];
        if (is_dir(dirname($cache)) && is_writable(dirname($cache))) {
            $tmp = $cache . '.' . getmypid();
            if (@file_put_contents($tmp, '<?php return ' . var_export($data, true) . ';') !== false) {
                @rename($tmp, $cache);
            }
        }
        return self::$memo[$lang] = $data;
    }

    public static function forget(string $lang): void
    {
        unset(self::$memo[$lang]);
        $cache = STORAGE . "/cache/lang.$lang.php";
        if (is_file($cache)) {
            @unlink($cache);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($cache, true);
            }
        }
    }

    public static function get(string $key, array $replace = []): string
    {
        $text = '';
        if (!self::$raw) {
            $value = self::all(self::$locale)[$key] ?? '';
            $text = is_string($value) ? $value : '';
        }
        if ($text === '') {
            $text = $key;   // untranslated: fall back to the source text
        }
        if ($replace) {
            $map = [];
            foreach ($replace as $name => $value) {
                if (is_scalar($value) || $value === null) {
                    $map[':' . ltrim((string) $name, ':')] = e($value);
                }
            }
            $text = strtr($text, $map);   // strtr tries longest names first
        }
        return $text;
    }

    /** :placeholders found in a string. */
    public static function placeholders(string $text): array
    {
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $text, $m);
        return array_values(array_unique($m[0]));
    }
}
