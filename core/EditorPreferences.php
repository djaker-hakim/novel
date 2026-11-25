<?php
namespace Novel\Core;

/**
 * Small per-session preferences for the two designer editors.
 *
 * The URL owns the selected page (?page=name); these preferences are only a
 * fallback for that, plus UI state that would be noise in the URL (preview
 * width, RTL, panel, active code tab). Values are whitelisted so a crafted
 * request cannot store arbitrary strings.
 */
class EditorPreferences
{
    private const KEY = 'editor_prefs';
    private const EDITORS = ['views', 'code'];
    private const MIN_WIDTH = 320;
    private const MAX_WIDTH = 2000;

    /** Everything currently stored for the signed-in session. */
    public static function all(): array
    {
        return (isset($_SESSION[self::KEY]) && is_array($_SESSION[self::KEY]))
            ? $_SESSION[self::KEY]
            : [];
    }

    /** Safe preferences for one editor, ready to pass into a view config. */
    public static function for(string $editor, array $views = []): array
    {
        if (!in_array($editor, self::EDITORS, true)) {
            return [];
        }
        $all = self::all();
        return self::clean($editor, $all[$editor] ?? [], $views);
    }

    /** Merge a partial update into the session and return the cleaned result. */
    public static function save(string $editor, array $input, array $views = []): array
    {
        if (!in_array($editor, self::EDITORS, true)) {
            throw new \InvalidArgumentException('Unknown editor');
        }

        $all = self::all();
        $current = self::clean($editor, $all[$editor] ?? [], $views);
        $all[$editor] = self::clean($editor, array_replace($current, $input), $views);
        $_SESSION[self::KEY] = $all;

        return $all[$editor];
    }

    /** Normalise raw preferences. Public so it can be unit tested without a session. */
    public static function clean(string $editor, array $raw, array $views = []): array
    {
        $page = self::page($raw['page'] ?? $raw['view'] ?? null, $views);

        if ($editor === 'code') {
            return [
                'page' => $page,
                'tab'  => self::tab($raw['tab'] ?? null),
            ];
        }

        if ($editor === 'views') {
            return [
                'page'  => $page,
                'width' => self::width($raw['width'] ?? null),
                'rtl'   => self::flag($raw['rtl'] ?? false),
                'panel' => self::flag($raw['panel'] ?? false),
            ];
        }

        return [];
    }

    private static function page($value, array $views): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        return ($views && in_array($value, $views, true)) ? $value : null;
    }

    private static function width($value)
    {
        if ($value === 'full') {
            return 'full';
        }
        if (is_int($value) || is_float($value) || (is_string($value) && ctype_digit($value))) {
            return max(self::MIN_WIDTH, min(self::MAX_WIDTH, (int) $value));
        }
        return 'full';
    }

    private static function tab($value): string
    {
        if ($value === 'php') {
            return 'view';
        }
        return in_array($value, ['view', 'script', 'css', 'js'], true) ? $value : 'view';
    }

    private static function flag($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        return $value === 1 || $value === '1' || $value === 'true';
    }
}
