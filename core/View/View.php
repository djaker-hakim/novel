<?php
namespace Novel\Core;
class View
{
    private static ?array $layout = null;
    private static ?string $base = null;

    /**
     * Preview mode (view editor). ['overrides' => [name => unsaved code], 'seen' => [name => vars]]
     * Templates are instrumented with data-cms-pos markers so a click can be mapped back to the source.
     */
    public static ?array $preview = null;

    private static function base(): string
    {
        return self::$base ?? VIEWS;
    }

    public static function setLayout(string $name, array $data = []): void
    {
        self::$layout = [$name, $data];
    }

    public static function render(string $name, array $data = []): string
    {
        $previous = self::$layout;
        self::$layout = null;
        try {
            $content = self::capture($name, $data);
            if (self::$layout !== null) {
                [$layoutName, $layoutData] = self::$layout;
                self::$layout = null;
                $content = self::render($layoutName, array_merge($data, $layoutData, ['content' => $content]));
            }
            return $content;
        } finally {
            self::$layout = $previous;
        }
    }

    public static function partial(string $name, array $data = []): string
    {
        $previous = self::$layout;
        try {
            return self::capture($name, $data);
        } finally {
            self::$layout = $previous;
        }
    }

    /** Render one of the built-in admin screens from core/views. */
    public static function core(string $name, array $data = []): string
    {
        $old = self::$base;
        self::$base = ROOT . '/core/views';
        try {
            return self::render($name, $data);
        } finally {
            self::$base = $old;
        }
    }

    public static function validName(string $name): bool
    {
        return $name !== '' && preg_match('#^[A-Za-z0-9_\-/]+$#', $name) && strpos($name, '..') === false && $name[0] !== '/';
    }

    private static function resolve(string $name): string
    {
        if (!self::validName($name)) {
            throw new \InvalidArgumentException("Bad view name '$name'");
        }
        $file = self::base() . "/$name.php";
        if (!is_file($file)) {
            throw new \RuntimeException("View '$name' not found");
        }
        if (self::$preview !== null && self::base() === VIEWS) {
            $code = self::$preview['overrides'][$name] ?? file_get_contents($file);
            $dir = STORAGE . '/cache/preview';
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $cached = $dir . '/' . sha1($name . "\0" . $code) . '.php';
            if (!is_file($cached)) {
                file_put_contents($cached, ViewScanner::instrument($code, $name));
                if (random_int(1, 20) === 1) {
                    foreach (glob($dir . '/*.php') ?: [] as $old) {
                        if (filemtime($old) < time() - 3600) {
                            @unlink($old);
                        }
                    }
                }
            }
            return $cached;
        }
        return $file;
    }

    private static function capture(string $name, array $data): string
    {
        $file = self::resolve($name);
        if (self::$preview !== null && self::base() === VIEWS) {
            self::$preview['seen'][$name] = self::describe($data);
        }
        return (static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                include $__file;
            } catch (\Throwable $t) {
                ob_end_clean();
                throw $t;
            }
            return (string) ob_get_clean();
        })($file, $data);
    }

    /** Variable names (and a short sample) available inside a view, for the editor's variable picker. */
    private static function describe(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if ($k === 'content') {
                continue;
            }
            if (is_scalar($v) || $v === null) {
                $out[$k] = mb_substr((string) $v, 0, 50);
            } elseif (is_array($v)) {
                $out[$k] = 'array(' . count($v) . ')';
            } else {
                $out[$k] = get_class($v);
            }
        }
        return $out;
    }
}
