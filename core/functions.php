<?php
use Novel\Core\Csrf;
use Novel\Core\Lang;
use Novel\Core\Router;
use Novel\Core\Response;
use Novel\Core\View;

/**
 * Global helpers. Everything a view or controller needs lives here.
 */

function config(string $key, $default = null)
{
    $value = $GLOBALS['config'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

/** Escape for HTML text and attributes. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Translate. The first argument is the key (the source text), the second
 * fills :placeholders with values (escaped). Example:
 *   __('Hello, :name', ['name' => $name])
 */
if (!function_exists('__')) {
    function __(string $key, array $replace = []): string
    {
        return Lang::get($key, $replace);
    }
}

function base_url(): string
{
    static $base = null;
    if ($base === null) {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $dir = str_replace('\\', '/', dirname($script));
        $dir = rtrim($dir, '/');
        $base = preg_replace('#/public$#', '', $dir);
    }
    return $base;
}

/** Build a URL. Absolute URLs, mailto:, data: and #anchors pass through untouched. */
function url(string $path = ''): string
{
    if ($path !== '' && preg_match('#^([a-z][a-z0-9+.\-]*:|//|\#)#i', $path)) {
        return $path;
    }
    return base_url() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $file = PUBLIC_DIR . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? '?v=' . filemtime($file) : '';
    return url('assets/' . ltrim($path, '/')) . $v;
}

function locale(): string
{
    return Lang::$locale;
}

function text_dir(): string
{
    return Lang::dir();
}

/** Same page, other language: /en/about -> /fr/about */
function lang_url(string $lang): string
{
    $path = Router::$currentPath ?? '/';
    $langs = config('langs');
    $parts = explode('/', trim($path, '/'));
    if ($parts[0] !== '' && in_array($parts[0], $langs, true)) {
        $parts[0] = $lang;
    } else {
        array_unshift($parts, $lang);
    }
    return url(implode('/', array_filter($parts, fn($p) => $p !== '')));
}

function layout(string $name, array $data = []): void
{
    View::setLayout($name, $data);
}

function partial(string $name, array $data = []): void
{
    echo View::partial($name, $data);
}

function view(string $name, array $data = [], int $status = 200): Response
{
    return new Response(View::render($name, $data), $status);
}

function redirect(string $to, int $status = 302): Response
{
    return new Response('', $status, ['Location' => url($to)]);
}

function json_response($data, int $status = 200): Response
{
    return Response::json($data, $status);
}

function abort(int $status, string $message = ''): void
{
    throw new HttpException($status, $message);
}

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
}

/**
 * Locate a per-view CSS/JS file: public/assets/views/<name>.<type>.
 * Returns path, url and whether the file exists. Nested names create folders.
 */
function view_asset_path(string $name, string $type): array
{
    $type = strtolower($type);
    if (!in_array($type, ['css', 'js'], true)) {
        throw new InvalidArgumentException('Asset type must be css or js');
    }
    if ($name === '' || str_contains($name, '...')
        || !preg_match('#^[A-Za-z0-9_/-]+$#', $name)
        || str_starts_with($name, '/') || str_ends_with($name, '/') || str_contains($name, '//')) {
        throw new InvalidArgumentException('Bad view asset name');
    }

    $relative = $name . '.' . $type;
    $path = PUBLIC_DIR . '/assets/views/' . $relative;
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create asset folder');
    }

    return [
        'path'   => $path,
        'url'    => asset('views/' . $relative),
        'exists' => is_file($path),
    ];
}
