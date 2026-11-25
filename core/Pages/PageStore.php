<?php
namespace Novel\Core;

class PageStore
{
    private static function file(): string
    {
        return STORAGE . '/pages.json';
    }

    /** @return array<string,array> */
    public static function all(): array
    {
        $data = Store::readJson(self::file());
        $pages = $data['pages'] ?? $data;
        return is_array($pages) ? $pages : [];
    }

    /** @return array<int,array> */
    public static function enabled(): array
    {
        return array_values(array_filter(self::all(), fn($p) => !empty($p['enabled'])));
    }

    public static function find(string $id): ?array
    {
        $pages = self::all();
        return $pages[$id] ?? null;
    }

    public static function matchRequest(Request $request): ?array
    {
        $path = self::normalizeRoute(self::stripLang($request->path));
        $method = strtoupper($request->method === 'HEAD' ? 'GET' : $request->method);

        foreach (self::enabled() as $page) {
            $route = self::normalizeRoute((string) ($page['route'] ?? ''));
            $methods = array_map('strtoupper', $page['methods'] ?? ['GET']);
            if ($route === $path && in_array($method, $methods, true)) {
                return $page;
            }
        }
        return null;
    }

    /** @return array{ok:bool,error?:string,page?:array} */
    public static function save(array $input, ?string $id = null): array
    {
        $v = self::validate($input, $id);
        if (!$v['ok']) {
            return $v;
        }
        $page = $v['page'];

        $saved = null;
        Store::mutateJson(self::file(), function ($data) use ($page, &$saved) {
            $pages = $data['pages'] ?? $data;
            if (!is_array($pages)) {
                $pages = [];
            }
            $pages[$page['id']] = $page;
            $saved = $page;
            return ['pages' => $pages];
        }, 'pages');

        return ['ok' => true, 'page' => $saved];
    }

    /** @return array{ok:bool,error?:string} */
    public static function delete(string $id): array
    {
        $found = false;
        Store::mutateJson(self::file(), function ($data) use ($id, &$found) {
            $pages = $data['pages'] ?? $data;
            if (!is_array($pages)) {
                $pages = [];
            }
            if (isset($pages[$id])) {
                unset($pages[$id]);
                $found = true;
            }
            return ['pages' => $pages];
        }, 'pages');

        return $found ? ['ok' => true] : ['ok' => false, 'error' => 'Page not found'];
    }

    /** @return array{ok:bool,error?:string,page?:array} */
    public static function validate(array $input, ?string $id = null): array
    {
        $existing = $id ? self::find($id) : null;
        if ($id !== null && !$existing) {
            return ['ok' => false, 'error' => 'Page not found'];
        }

        $title = trim((string) ($input['title'] ?? ($existing['title'] ?? '')));
        $slug = self::normalizeSlug((string) ($input['slug'] ?? ($existing['slug'] ?? '')));
        $routeIn = trim((string) ($input['route'] ?? ''));
        $route = self::normalizeRoute($routeIn !== '' ? $routeIn : ($existing['route'] ?? '/' . $slug));
        $viewIn = trim((string) ($input['view'] ?? ''));
        $view = self::normalizeView($viewIn !== '' ? $viewIn : ($existing['view'] ?? 'pages/' . $slug));
        $handlerIn = trim((string) ($input['handler'] ?? ''));
        $handler = self::normalizeHandler($handlerIn !== '' ? $handlerIn : ($existing['handler'] ?? $slug . '.php'));
        $enabled = array_key_exists('enabled', $input) ? (bool) $input['enabled'] : (bool) ($existing['enabled'] ?? true);

        $methods = $input['methods'] ?? ($existing['methods'] ?? ['GET']);
        if (!is_array($methods)) {
            return ['ok' => false, 'error' => 'methods must be an array'];
        }
        $methods = array_values(array_unique(array_map(fn($m) => strtoupper(trim((string) $m)), $methods)));
        $methods = array_filter($methods, fn($m) => in_array($m, ['GET', 'POST'], true));
        if (!$methods) {
            return ['ok' => false, 'error' => 'At least one valid method is required (GET, POST)'];
        }

        if ($title === '') {
            return ['ok' => false, 'error' => 'Title is required'];
        }
        if ($slug === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            return ['ok' => false, 'error' => 'Slug must use lowercase letters, numbers and hyphens'];
        }
        if ($route === '/' || $route === '') {
            return ['ok' => false, 'error' => 'Route is required'];
        }
        if (!preg_match('#^/[a-z0-9]+(?:[/-][a-z0-9]+)*$#', $route)) {
            return ['ok' => false, 'error' => 'Route must look like /pricing or /team/about'];
        }
        if (self::isReservedRoute($route)) {
            return ['ok' => false, 'error' => 'Route is reserved'];
        }
        if (!View::validName($view) || !str_starts_with($view, 'pages/')) {
            return ['ok' => false, 'error' => 'View must be a valid name under pages/'];
        }
        if ($handler === '' || !preg_match('/^[a-z0-9][a-z0-9_\/-]*\.php$/', $handler) || str_contains($handler, '..')) {
            return ['ok' => false, 'error' => 'Handler must be a valid .php file name'];
        }

        foreach (self::all() as $otherId => $other) {
            if ($id !== null && $otherId === $id) {
                continue;
            }
            if (($other['slug'] ?? '') === $slug) {
                return ['ok' => false, 'error' => 'Slug already exists'];
            }
            if (self::normalizeRoute((string) ($other['route'] ?? '')) === $route) {
                $otherMethods = array_map('strtoupper', $other['methods'] ?? ['GET']);
                if (array_intersect($methods, $otherMethods)) {
                    return ['ok' => false, 'error' => 'Route + method already exists'];
                }
            }
            if (($other['view'] ?? '') === $view) {
                return ['ok' => false, 'error' => 'View already used by another page'];
            }
            if (($other['handler'] ?? '') === $handler) {
                return ['ok' => false, 'error' => 'Handler already used by another page'];
            }
        }

        $now = gmdate('c');
        $page = [
            'id'         => $existing['id'] ?? self::id(),
            'slug'       => $slug,
            'title'      => $title,
            'route'      => $route,
            'methods'    => array_values($methods),
            'view'       => $view,
            'handler'    => $handler,
            'enabled'    => $enabled,
            'created_at' => $existing['created_at'] ?? $now,
            'updated_at' => $now,
        ];

        return ['ok' => true, 'page' => $page];
    }

    public static function normalizeSlug(string $slug): string
    {
        $slug = strtolower(trim($slug));
        $slug = preg_replace('/[^a-z0-9-]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-');
        return preg_replace('/-+/', '-', $slug) ?? '';
    }

    public static function normalizeRoute(string $route): string
    {
        $route = '/' . trim(strtolower($route), '/');
        return $route === '/' ? '/' : preg_replace('#/+#', '/', $route);
    }

    public static function normalizeView(string $view): string
    {
        $view = trim(str_replace('\\', '/', $view), '/');
        return preg_replace('#/+#', '/', $view);
    }

    public static function normalizeHandler(string $handler): string
    {
        $handler = trim(str_replace('\\', '/', $handler), '/');
        return preg_replace('#/+#', '/', $handler);
    }

    private static function stripLang(string $path): string
    {
        $parts = explode('/', trim($path, '/'));
        if ($parts && Lang::valid($parts[0])) {
            array_shift($parts);
        }
        return '/' . implode('/', $parts);
    }

    private static function isReservedRoute(string $route): bool
    {
        $reserved = ['/admin', '/api'];
        foreach ($reserved as $r) {
            if ($route === $r || str_starts_with($route, $r . '/')) {
                return true;
            }
        }
        // Static site routes currently defined
        if (in_array($route, ['/about', '/contact'], true)) {
            return true;
        }
        return false;
    }

    private static function id(): string
    {
        return 'page_' . bin2hex(random_bytes(8));
    }
}
