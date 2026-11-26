<?php
namespace Novel\Core;

use stm\jmm\Database;

class PageStore
{
    private static function legacyFile(): string
    {
        return STORAGE . '/pages.json';
    }

    private static function table(bool $autoGenerate = true): Database
    {
        AppDb::ensureTable('pages');
        self::migrateLegacy();
        self::migrateSchema();
        return AppDb::table('pages', $autoGenerate);
    }

    private static function migrateLegacy(): void
    {
        $legacy = self::legacyFile();
        if (!is_file($legacy)) {
            return;
        }
        $table = AppDb::table('pages', false);
        if (!$table->isEmpty()) {
            @rename($legacy, $legacy . '.migrated');
            return;
        }
        $data = Store::readJson($legacy);
        $pages = $data['pages'] ?? $data;
        if (!is_array($pages) || !$pages) {
            @rename($legacy, $legacy . '.migrated');
            return;
        }
        foreach ($pages as $page) {
            if (!is_array($page)) {
                continue;
            }
            $record = self::normalizeImportedPage($page);
            if ($record === null) {
                continue;
            }
            AppDb::table('pages', false)->create($record);
        }
        @rename($legacy, $legacy . '.migrated');
    }

    /** Migrate old non-UUID page ids to UUIDs. */
    private static function migrateSchema(): void
    {
        $rows = self::rawRows();
        if (!$rows) {
            return;
        }
        $needs = false;
        foreach ($rows as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id !== '' && !self::isModernId($id)) {
                $needs = true;
                break;
            }
        }
        if (!$needs) {
            return;
        }

        Store::backup(AppDb::file(), 'pages');
        $pdo = \stm\jmm\Sqlite::connect(AppDb::file());
        $pdo->beginTransaction();
        try {
            $pdo->exec('DELETE FROM "pages"');
            $insert = $pdo->prepare('INSERT INTO "pages" (id, body) VALUES (:id, :body)');
            foreach ($rows as $row) {
                $body = self::decodeBody($row['body'] ?? '');
                if (!is_array($body)) {
                    continue;
                }
                $oldId = (string) ($row['id'] ?? ($body['id'] ?? ''));
                $id = self::isModernId((string) ($body['id'] ?? '')) ? (string) $body['id'] : self::uuid();
                $body['id'] = $id;
                $insert->execute(['id' => $id, 'body' => json_encode($body, JSON_UNESCAPED_SLASHES)]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        AppDb::reset();
    }

    /** @return array<int,array{id:string,body:string}> */
    private static function rawRows(): array
    {
        AppDb::ensureTable('pages');
        $pdo = \stm\jmm\Sqlite::connect(AppDb::file());
        $rows = $pdo->query('SELECT id, body FROM "pages"')->fetchAll(\PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /** @return array<string,mixed>|null */
    private static function decodeBody(string $body): ?array
    {
        $decoded = json_decode($body, true);
        return is_array($decoded) ? $decoded : null;
    }

    private static function isModernId(string $id): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $id)
            || (bool) preg_match('/^[0-9a-f]{13,32}$/i', $id);
    }

    private static function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    /** @param array<string,mixed> $page @return array<string,mixed>|null */
    private static function normalizeImportedPage(array $page): ?array
    {
        $page['slug'] = self::normalizeSlug((string) ($page['slug'] ?? ''));
        if (($page['slug'] ?? '') === '' && !empty($page['id'])) {
            $page['slug'] = self::normalizeSlug((string) $page['id']);
        }
        if (($page['slug'] ?? '') === '') {
            return null;
        }
        $page['title'] = trim((string) ($page['title'] ?? ucfirst($page['slug'])));
        $page['route'] = self::normalizeRoute((string) ($page['route'] ?? '/{lang}/' . $page['slug']));
        $page['view'] = self::normalizeView((string) ($page['view'] ?? $page['slug']));
        $page['handler'] = self::normalizeHandler((string) ($page['handler'] ?? $page['slug'] . '.php'));
        $page['methods'] = array_values(array_filter(array_map(fn($m) => strtoupper(trim((string) $m)), is_array($page['methods'] ?? null) ? $page['methods'] : ['GET']), fn($m) => in_array($m, ['GET', 'POST'], true)));
        if (!$page['methods']) {
            $page['methods'] = ['GET'];
        }
        $page['enabled'] = (bool) ($page['enabled'] ?? true);
        $now = gmdate('c');
        $page['created_at'] = (string) ($page['created_at'] ?? $now);
        $page['updated_at'] = (string) ($page['updated_at'] ?? $now);
        $page['id'] = self::uuid();
        return $page;
    }

    /** @return array<string,array> */
    public static function all(): array
    {
        $rows = [];
        foreach (self::table()->all() as $record) {
            $page = self::toArray($record);
            $id = (string) ($page['id'] ?? '');
            if ($id !== '') {
                $rows[$id] = $page;
            }
        }
        return $rows;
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

        Store::backup(AppDb::file(), 'pages');
        $isUpdate = $id !== null && isset($page['id']) && $page['id'] !== '';
        if ($isUpdate) {
            $pageId = (string) $page['id'];
            self::table(true)->where('id', $pageId)->update($page);
            $saved = self::find($pageId);
            return ['ok' => true, 'page' => $saved ?? $page];
        }

        $create = $page;
        $create['id'] = self::uuid();
        $created = self::table(false)->create($create);
        $saved = self::toArray($created);
        return ['ok' => true, 'page' => $saved];
    }

    /** @return array{ok:bool,error?:string} */
    public static function delete(string $id): array
    {
        $db = self::table();
        $existing = $db->where('id', $id)->first();
        if ($existing === null) {
            return ['ok' => false, 'error' => 'Page not found'];
        }
        Store::backup(AppDb::file(), 'pages');
        self::table()->delete($id);
        return ['ok' => true];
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
        if ($existing) {
            $page['id'] = $existing['id'];
        }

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

    /** @param mixed $record */
    private static function toArray($record): array
    {
        if (is_array($record)) {
            return $record;
        }
        if (is_object($record) && method_exists($record, 'toArray')) {
            return $record->toArray();
        }
        return (array) $record;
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

    /** Seed default demo pages (no pricing). Respects existing view/script files. */
    public static function seedDemo(): void
    {
        $demo = [
            ['slug' => 'home',     'title' => 'Home',     'route' => '/{lang}',          'methods' => ['GET'],        'view' => 'home',     'handler' => 'home.php'],
            ['slug' => 'about',    'title' => 'About',    'route' => '/{lang}/about',    'methods' => ['GET'],        'view' => 'about',    'handler' => 'about.php'],
            ['slug' => 'contact',  'title' => 'Contact',  'route' => '/{lang}/contact',  'methods' => ['GET', 'POST'], 'view' => 'contact',  'handler' => 'contact.php'],
            ['slug' => 'services', 'title' => 'Services', 'route' => '/{lang}/services', 'methods' => ['GET'],        'view' => 'services', 'handler' => 'services.php'],
        ];

        foreach ($demo as $page) {
            $slug = self::normalizeSlug($page['slug']);
            $exists = false;
            foreach (self::all() as $existing) {
                if (($existing['slug'] ?? '') === $slug) { $exists = true; break; }
            }
            if ($exists) {
                continue;
            }

            $view = self::normalizeView($page['view']);
            $handler = self::normalizeHandler($page['handler']);
            $viewFile = VIEWS . '/' . $view . '.php';
            $handlerFile = PAGE_SCRIPTS_DIR . '/' . $handler;
            if (!is_file($viewFile) || !is_file($handlerFile)) {
                continue; // respect existing project files; don't fabricate missing templates/scripts
            }

            self::save([
                'slug' => $slug,
                'title' => $page['title'],
                'route' => $page['route'],
                'methods' => $page['methods'],
                'view' => $view,
                'handler' => $handler,
                'enabled' => true,
            ]);
        }
    }
}
