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

    public static function findByView(string $view): ?array
    {
        $view = self::normalizeView($view);
        foreach (self::all() as $page) {
            if (self::normalizeView((string) ($page['view'] ?? '')) === $view) {
                return $page;
            }
        }
        return null;
    }

    public static function handlerFile(string $handler): ?string
    {
        $handler = self::normalizeHandler($handler);
        if (!self::isValidHandler($handler)) {
            return null;
        }
        return PAGE_SCRIPTS_DIR . '/' . $handler;
    }

    public static function matchRequest(Request $request): ?array
    {
        $path = self::normalizePath($request->path);
        $method = strtoupper($request->method === 'HEAD' ? 'GET' : $request->method);
        $lang = self::requestLang($path);

        foreach (self::enabled() as $page) {
            $route = self::normalizeRoute((string) ($page['route'] ?? ''));
            $methods = array_map('strtoupper', $page['methods'] ?? ['GET']);
            if (!in_array($method, $methods, true)) {
                continue;
            }
            if (self::routeHasLang($route)) {
                if ($lang !== null && self::replaceLang($route, $lang) === $path) {
                    return $page;
                }
                continue;
            }
            if ($route === $path) {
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
        $route = self::normalizeRoute($routeIn !== '' ? $routeIn : ($existing['route'] ?? '/{lang}/' . $slug));
        $viewIn = trim((string) ($input['view'] ?? ''));
        $view = self::normalizeView($viewIn !== '' ? $viewIn : ($existing['view'] ?? $slug));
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
        if ($route === '' || $route === '/') {
            return ['ok' => false, 'error' => 'Route is required'];
        }
        if (!self::isValidRoute($route)) {
            return ['ok' => false, 'error' => 'Route must look like /{lang}, /{lang}/pricing or /pricing'];
        }
        if (self::isReservedRoute($route)) {
            return ['ok' => false, 'error' => 'Route is reserved'];
        }
        if (!View::validName($view)) {
            return ['ok' => false, 'error' => 'View must be a valid view name'];
        }
        if (!self::isValidHandler($handler)) {
            return ['ok' => false, 'error' => 'Script must be a valid .php file name'];
        }

        foreach (self::all() as $otherId => $other) {
            if ($id !== null && $otherId === $id) {
                continue;
            }
            if (($other['slug'] ?? '') === $slug) {
                return ['ok' => false, 'error' => 'Slug already exists'];
            }
            $otherRoute = self::normalizeRoute((string) ($other['route'] ?? ''));
            if ($otherRoute === $route) {
                $otherMethods = array_map('strtoupper', $other['methods'] ?? ['GET']);
                if (array_intersect($methods, $otherMethods)) {
                    return ['ok' => false, 'error' => 'Route + method already exists'];
                }
            }
            if (($other['view'] ?? '') === $view) {
                return ['ok' => false, 'error' => 'View already used by another page'];
            }
            if (self::normalizeHandler((string) ($other['handler'] ?? '')) === $handler) {
                return ['ok' => false, 'error' => 'Script already used by another page'];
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
        $route = trim(str_replace('\\', '/', $route));
        $route = preg_replace('#/+#', '/', $route) ?? $route;
        $route = '/' . ltrim($route, '/');
        $route = preg_replace('#/\{lang\}#i', '/{lang}', $route) ?? $route;
        if ($route !== '/' && $route !== '/{lang}') {
            $route = rtrim($route, '/');
        }
        return $route === '' ? '/' : $route;
    }

    public static function normalizePath(string $path): string
    {
        $path = '/' . trim(str_replace('\\', '/', $path), '/');
        return $path === '' ? '/' : preg_replace('#/+#', '/', $path);
    }

    public static function normalizeView(string $view): string
    {
        $view = trim(str_replace('\\', '/', $view), '/');
        return preg_replace('#/+#', '/', $view) ?? $view;
    }

    public static function normalizeHandler(string $handler): string
    {
        $handler = trim(str_replace('\\', '/', $handler), '/');
        $handler = preg_replace('#/+#', '/', $handler) ?? $handler;
        if (str_starts_with($handler, 'controllers/pages/')) {
            $handler = substr($handler, strlen('controllers/pages/'));
        }
        return $handler;
    }

    public static function routeHasLang(string $route): bool
    {
        return str_contains(self::normalizeRoute($route), '{lang}');
    }

    public static function replaceLang(string $route, string $lang): string
    {
        return str_replace('{lang}', $lang, self::normalizeRoute($route));
    }

    private static function requestLang(string $path): ?string
    {
        $parts = explode('/', trim($path, '/'));
        $first = $parts[0] ?? '';
        return $first !== '' && Lang::valid($first) ? $first : null;
    }

    private static function isValidRoute(string $route): bool
    {
        if ($route === '/{lang}') {
            return true;
        }
        return (bool) preg_match('#^/(?:\{lang\}/)?[a-z0-9]+(?:[/-][a-z0-9]+)*$#', $route);
    }

    private static function isValidHandler(string $handler): bool
    {
        return $handler !== ''
            && !str_contains($handler, '..')
            && preg_match('#^[a-z0-9][a-z0-9_/-]*\.php$#', $handler);
    }

    private static function isReservedRoute(string $route): bool
    {
        $route = self::normalizeRoute($route);
        $local = self::routeHasLang($route)
            ? '/' . ltrim(substr($route, strlen('/{lang}')), '/')
            : $route;
        $local = self::normalizePath($local);

        foreach (['/admin', '/api'] as $reserved) {
            if ($local === $reserved || str_starts_with($local, $reserved . '/')) {
                return true;
            }
        }
        if (!self::routeHasLang($route)) {
            $first = explode('/', trim($route, '/'))[0] ?? '';
            if ($first !== '' && Lang::valid($first)) {
                return true; // would collide with /{lang}/... space
            }
        }
        return false;
    }

    private static function id(): string
    {
        return 'page_' . bin2hex(random_bytes(8));
    }
}
