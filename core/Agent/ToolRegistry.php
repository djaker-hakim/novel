<?php
namespace Novel\Core\Agent;

use Novel\Core\HttpException;
use Novel\Core\Lang;
use Novel\Core\Media;
use Novel\Core\PageStore;
use Novel\Core\Sanitizer;
use Novel\Core\Store;
use Novel\Core\Validator;
use Novel\Core\View;
use Novel\Core\ViewScanner;

class ToolRegistry
{
    /** @return array<int,array<string,mixed>> */
    public function definitions(): array
    {
        $tools = [];
        foreach ($this->specs() as $spec) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => $spec['name'],
                    'description' => $spec['description'],
                    'parameters' => $spec['parameters'],
                ],
            ];
        }
        return $tools;
    }

    /** @return array<int,array<string,mixed>> */
    public function specs(): array
    {
        return [
            [
                'name' => 'list_site',
                'description' => 'List site pages, views, languages, and media summary. Use this first to understand current state.',
                'parameters' => ['type' => 'object', 'properties' => (object)[], 'additionalProperties' => false],
            ],
            [
                'name' => 'read_view',
                'description' => 'Read a view template source from views/*.php. Use before editing views or adding editable data-* fields.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string', 'description' => 'View name, e.g. home or shop/item'],
                    ],
                    'required' => ['name'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'create_page',
                'description' => 'Create a CMS page. Also creates default view/script files when missing. Use for new site pages.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string'],
                        'slug' => ['type' => 'string'],
                        'route' => ['type' => 'string', 'description' => 'Optional. Default /{lang}/<slug>'],
                        'methods' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'view' => ['type' => 'string', 'description' => 'Optional. Default slug'],
                        'handler' => ['type' => 'string', 'description' => 'Optional. Default <slug>.php'],
                        'enabled' => ['type' => 'boolean'],
                        'view_code' => ['type' => 'string', 'description' => 'Optional full view source'],
                        'handler_code' => ['type' => 'string', 'description' => 'Optional full page script source'],
                    ],
                    'required' => ['title', 'slug'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'update_page',
                'description' => 'Update an existing CMS page metadata/route/methods/view/handler.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'string'],
                        'title' => ['type' => 'string'],
                        'slug' => ['type' => 'string'],
                        'route' => ['type' => 'string'],
                        'methods' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'view' => ['type' => 'string'],
                        'handler' => ['type' => 'string'],
                        'enabled' => ['type' => 'boolean'],
                    ],
                    'required' => ['id'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'write_view',
                'description' => 'Create or update a view template source. Use this to add/edit page markup and editable data-* fields (data-title, data-text, data-img, data-href, data-btn) following Validator rules.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'source' => ['type' => 'string'],
                    ],
                    'required' => ['name', 'source'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'read_page_script',
                'description' => 'Read a CMS page script from controllers/pages/.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'handler' => ['type' => 'string', 'description' => 'Handler path like pricing.php'],
                    ],
                    'required' => ['handler'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'write_page_script',
                'description' => 'Create or update a CMS page PHP script in controllers/pages/. Script must be valid PHP; it is syntax-checked but not executed by the agent.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'handler' => ['type' => 'string', 'description' => 'Handler path like pricing.php'],
                        'source' => ['type' => 'string'],
                    ],
                    'required' => ['handler', 'source'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'read_view_asset',
                'description' => 'Read a per-view CSS or JS companion asset.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'type' => ['type' => 'string', 'enum' => ['css', 'js']],
                    ],
                    'required' => ['name', 'type'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'write_view_asset',
                'description' => 'Create or update a per-view CSS or JS companion asset in public/assets/views.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'type' => ['type' => 'string', 'enum' => ['css', 'js']],
                        'source' => ['type' => 'string'],
                    ],
                    'required' => ['name', 'type', 'source'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'list_media',
                'description' => 'List images in the media gallery (public/media). Use this to pick existing gallery image paths for data-img or content.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'set_translation',
                'description' => 'Create or update a translation key in a language file. Use for editable field values and page copy.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'lang' => ['type' => 'string'],
                        'key' => ['type' => 'string'],
                        'value' => ['type' => 'string'],
                        'oldKey' => ['type' => 'string'],
                    ],
                    'required' => ['lang', 'key', 'value'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'sync_translations',
                'description' => 'Sync missing translation keys used by views/controllers into all language files.',
                'parameters' => ['type' => 'object', 'properties' => (object)[], 'additionalProperties' => false],
            ],
        ];
    }

    /** @param array<string,mixed> $args */
    public function call(string $name, array $args): array
    {
        return match ($name) {
            'list_site' => $this->listSite(),
            'read_view' => $this->readView($args),
            'create_page' => $this->createPage($args),
            'update_page' => $this->updatePage($args),
            'write_view' => $this->writeView($args),
            'read_page_script' => $this->readPageScript($args),
            'write_page_script' => $this->writePageScript($args),
            'read_view_asset' => $this->readViewAsset($args),
            'write_view_asset' => $this->writeViewAsset($args),
            'list_media' => $this->listMedia($args),
            'set_translation' => $this->setTranslation($args),
            'sync_translations' => $this->syncTranslations(),
            default => throw new HttpException(400, 'Unknown tool: ' . $name),
        };
    }

    private function listSite(): array
    {
        $pages = array_values(PageStore::all());
        usort($pages, fn($a, $b) => strcmp((string) ($a['route'] ?? ''), (string) ($b['route'] ?? '')));
        $views = ViewScanner::viewNames();
        $media = Media::all();
        return [
            'pages' => array_map(fn($p) => [
                'id' => $p['id'] ?? '', 'title' => $p['title'] ?? '', 'slug' => $p['slug'] ?? '',
                'route' => $p['route'] ?? '', 'view' => $p['view'] ?? '', 'handler' => $p['handler'] ?? '',
                'methods' => $p['methods'] ?? [], 'enabled' => (bool) ($p['enabled'] ?? true),
            ], $pages),
            'views' => $views,
            'langs' => config('langs', []),
            'default_lang' => config('default_lang', 'en'),
            'media_count' => count($media),
            'media' => array_slice(array_map(fn($m) => ['name' => $m['name'], 'path' => $m['path'], 'width' => $m['width'], 'height' => $m['height']], $media), 0, 50),
        ];
    }

    /** @param array<string,mixed> $args */
    private function readView(array $args): array
    {
        $name = $this->viewName($args['name'] ?? '');
        $file = VIEWS . '/' . $name . '.php';
        if (!is_file($file)) {
            throw new HttpException(404, 'View not found: ' . $name);
        }
        $source = (string) file_get_contents($file);
        return ['name' => $name, 'source' => $source, 'fields' => ViewScanner::fields($source)];
    }

    /** @param array<string,mixed> $args */
    private function createPage(array $args): array
    {
        $input = [
            'title' => (string) ($args['title'] ?? ''),
            'slug' => (string) ($args['slug'] ?? ''),
            'route' => (string) ($args['route'] ?? ''),
            'methods' => $args['methods'] ?? ['GET'],
            'view' => (string) ($args['view'] ?? ''),
            'handler' => (string) ($args['handler'] ?? ''),
            'enabled' => array_key_exists('enabled', $args) ? (bool) $args['enabled'] : true,
        ];
        $result = PageStore::save($input, null);
        if (!$result['ok']) {
            throw new HttpException(422, $result['error'] ?? 'Invalid page');
        }
        $page = $result['page'];
        $this->ensureViewFile($page, isset($args['view_code']) ? (string) $args['view_code'] : null);
        $this->ensureHandlerFile($page, isset($args['handler_code']) ? (string) $args['handler_code'] : null, true);
        $page['view_exists'] = is_file(VIEWS . '/' . $page['view'] . '.php');
        return ['ok' => true, 'page' => $page];
    }

    /** @param array<string,mixed> $args */
    private function updatePage(array $args): array
    {
        $id = trim((string) ($args['id'] ?? ''));
        $existing = PageStore::find($id);
        if (!$existing) {
            throw new HttpException(404, 'Page not found');
        }
        $input = [
            'title' => array_key_exists('title', $args) ? $args['title'] : $existing['title'],
            'slug' => array_key_exists('slug', $args) ? $args['slug'] : $existing['slug'],
            'route' => array_key_exists('route', $args) ? $args['route'] : $existing['route'],
            'methods' => array_key_exists('methods', $args) ? $args['methods'] : $existing['methods'],
            'view' => array_key_exists('view', $args) ? $args['view'] : $existing['view'],
            'handler' => array_key_exists('handler', $args) ? $args['handler'] : $existing['handler'],
            'enabled' => array_key_exists('enabled', $args) ? (bool) $args['enabled'] : (bool) $existing['enabled'],
        ];
        $result = PageStore::save($input, $id);
        if (!$result['ok']) {
            throw new HttpException(422, $result['error'] ?? 'Invalid page');
        }
        return ['ok' => true, 'page' => $result['page']];
    }

    /** @param array<string,mixed> $args */
    private function writeView(array $args): array
    {
        $name = $this->viewName($args['name'] ?? '');
        $source = (string) ($args['source'] ?? '');
        $errors = Validator::check($source);
        if ($errors) {
            $messages = array_map(fn($e) => is_array($e) ? (string) ($e['message'] ?? 'Invalid field') : (string) $e, $errors);
            throw new HttpException(422, 'View has data-* validation errors: ' . implode('; ', $messages));
        }
        $this->assertPhpSyntax($source, 'View');
        // Render check like code editor: parse/runtime preview errors as ParseError block save.
        try {
            $this->renderPreview($name, $source);
        } catch (\ParseError $e) {
            throw new HttpException(422, 'PHP syntax error on line ' . $e->getLine() . ': ' . $e->getMessage());
        } catch (\Throwable $e) {
            // runtime preview issues don't block save
        }
        $file = VIEWS . '/' . $name . '.php';
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new HttpException(500, 'Cannot create view directory');
        }
        Store::writeText($file, $source, 'view-' . str_replace('/', '-', $name));
        return ['ok' => true, 'name' => $name, 'fields' => ViewScanner::fields($source)];
    }

    /** @param array<string,mixed> $args */
    private function readPageScript(array $args): array
    {
        $handler = $this->handlerName((string) ($args['handler'] ?? ''));
        $file = PAGE_SCRIPTS_DIR . '/' . $handler;
        if (!is_file($file)) {
            throw new HttpException(404, 'Script not found: ' . $handler);
        }
        return ['handler' => $handler, 'source' => (string) file_get_contents($file)];
    }

    /** @param array<string,mixed> $args */
    private function writePageScript(array $args): array
    {
        $handler = $this->handlerName((string) ($args['handler'] ?? ''));
        $source = (string) ($args['source'] ?? '');
        $this->assertPhpSyntax($source, 'Script');
        $file = PAGE_SCRIPTS_DIR . '/' . $handler;
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new HttpException(500, 'Cannot create script directory');
        }
        Store::writeText($file, $source, 'page-handler-' . str_replace(['/', '\\'], '-', $handler));
        return ['ok' => true, 'handler' => $handler];
    }

    /** @param array<string,mixed> $args */
    private function readViewAsset(array $args): array
    {
        $name = $this->viewName($args['name'] ?? '');
        $type = $this->assetType($args['type'] ?? '');
        $asset = view_asset_path($name, $type);
        return [
            'name' => $name,
            'type' => $type,
            'exists' => $asset['exists'],
            'url' => $asset['url'],
            'source' => $asset['exists'] ? (string) file_get_contents($asset['path']) : '',
        ];
    }

    /** @param array<string,mixed> $args */
    private function writeViewAsset(array $args): array
    {
        $name = $this->viewName($args['name'] ?? '');
        $type = $this->assetType($args['type'] ?? '');
        $source = (string) ($args['source'] ?? '');
        $asset = view_asset_path($name, $type);
        $dir = dirname($asset['path']);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new HttpException(500, 'Cannot create asset directory');
        }
        Store::writeText($asset['path'], $source, 'view-' . str_replace('/', '-', $name) . '-' . $type);
        $fresh = view_asset_path($name, $type);
        return ['ok' => true, 'name' => $name, 'type' => $type, 'url' => $fresh['url'], 'exists' => $fresh['exists']];
    }

    /** @param array<string,mixed> $args */
    private function listMedia(array $args): array
    {
        $q = mb_strtolower(trim((string) ($args['search'] ?? '')));
        $items = Media::all();
        if ($q !== '') {
            $items = array_values(array_filter($items, fn($m) => str_contains(mb_strtolower((string) ($m['name'] ?? '')), $q)));
        }
        return [
            'items' => array_map(fn($m) => [
                'name' => $m['name'], 'path' => $m['path'], 'url' => $m['url'],
                'width' => $m['width'], 'height' => $m['height'], 'size' => $m['size'], 'mime' => $m['mime'],
            ], $items),
        ];
    }

    /** @param array<string,mixed> $args */
    private function setTranslation(array $args): array
    {
        $lang = trim((string) ($args['lang'] ?? ''));
        if (!in_array($lang, config('langs', []), true)) {
            throw new HttpException(422, 'Unknown language: ' . $lang);
        }
        $key = trim((string) ($args['key'] ?? ''));
        $old = (string) ($args['oldKey'] ?? '');
        if ($key === '' || mb_strlen($key) > 500 || preg_match('/[\r\n]/', $key)) {
            throw new HttpException(422, 'Invalid translation key');
        }
        $value = Sanitizer::html((string) ($args['value'] ?? ''));
        if ($value !== '') {
            $missing = array_diff(Lang::placeholders($key), Lang::placeholders($value));
            if ($missing) {
                throw new HttpException(422, 'Missing placeholders: ' . implode(', ', $missing));
            }
        }
        Store::mutateJson(Lang::path($lang), function (array $data) use ($key, $old, $value) {
            $renaming = $old !== '' && $old !== $key;
            if (($renaming || $old === '') && array_key_exists($key, $data)) {
                throw new HttpException(422, 'This key already exists');
            }
            if ($renaming) {
                unset($data[$old]);
            }
            $data[$key] = $value;
            return $data;
        }, 'lang-' . $lang);
        Lang::forget($lang);
        return ['ok' => true, 'lang' => $lang, 'key' => $key];
    }

    private function syncTranslations(): array
    {
        $def = (string) config('default_lang', 'en');
        $keys = array_unique(array_filter(ViewScanner::allKeys()));
        $added = 0;
        foreach (config('langs', []) as $lang) {
            Store::mutateJson(Lang::path($lang), function (array $data) use ($keys, $lang, $def, &$added) {
                foreach ($keys as $k) {
                    if (array_key_exists($k, $data)) {
                        continue;
                    }
                    $data[$k] = ($lang === $def) ? $k : '';
                    $added++;
                }
                return $data;
            }, 'lang-' . $lang);
            Lang::forget($lang);
        }
        return ['ok' => true, 'added' => $added];
    }

    private function viewName(mixed $name): string
    {
        $name = trim(str_replace('\\', '/', (string) $name), '/');
        if ($name === '' || !View::validName($name)) {
            throw new HttpException(422, 'Invalid view name');
        }
        return $name;
    }

    private function handlerName(string $handler): string
    {
        $handler = ltrim(str_replace('\\', '/', $handler), '/');
        if (str_starts_with($handler, 'controllers/pages/')) {
            $handler = substr($handler, strlen('controllers/pages/'));
        }
        if ($handler === '' || str_contains($handler, '..') || !preg_match('#^[a-z0-9][a-z0-9_/-]*\.php$#', $handler)) {
            throw new HttpException(422, 'Invalid script handler');
        }
        return $handler;
    }

    private function assetType(mixed $type): string
    {
        $type = strtolower(trim((string) $type));
        if (!in_array($type, ['css', 'js'], true)) {
            throw new HttpException(422, 'Invalid asset type');
        }
        return $type;
    }

    private function assertPhpSyntax(string $source, string $label): void
    {
        try {
            token_get_all($source, TOKEN_PARSE);
        } catch (\ParseError $e) {
            throw new HttpException(422, $label . ' PHP syntax error on line ' . $e->getLine() . ': ' . $e->getMessage());
        }
    }

    /** @param array<string,mixed> $page */
    private function ensureViewFile(array $page, ?string $viewCode): void
    {
        $view = (string) ($page['view'] ?? '');
        if (!View::validName($view)) {
            throw new HttpException(422, 'Invalid page view');
        }
        $file = VIEWS . '/' . $view . '.php';
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new HttpException(500, 'Cannot create view directory');
        }
        if (is_string($viewCode)) {
            $this->writeView(['name' => $view, 'source' => $viewCode]);
            return;
        }
        if (!is_file($file)) {
            $title = addslashes((string) ($page['title'] ?? 'Page'));
            $source = "<?php layout('layouts/main') ?>\n\n<section class=\"section\">\n  <div class=\"container\">\n    <h1 data-title=\"{$title}\"><?= e(__('{$title}')) ?></h1>\n    <p data-text=\"{$title} description\"><?= __('{$title} description') ?></p>\n  </div>\n</section>\n";
            Store::writeText($file, $source, 'view-' . str_replace('/', '-', $view));
        }
    }

    /** @param array<string,mixed> $page */
    private function ensureHandlerFile(array $page, ?string $handlerCode, bool $isNew): void
    {
        $handler = $this->handlerName((string) ($page['handler'] ?? ''));
        $file = PAGE_SCRIPTS_DIR . '/' . $handler;
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new HttpException(500, 'Cannot create script directory');
        }
        if (is_string($handlerCode)) {
            $this->writePageScript(['handler' => $handler, 'source' => $handlerCode]);
            return;
        }
        if ($isNew && !is_file($file)) {
            $source = "<?php\n\nreturn function (\\Novel\\Core\\Request \$request, array \$page): array {\n    return [];\n};\n";
            Store::writeText($file, $source, 'page-handler-' . str_replace(['/', '\\'], '-', $handler));
        }
    }

    private function renderPreview(string $name, string $source): void
    {
        $old = View::$preview;
        View::$preview = ['overrides' => [$name => $source], 'seen' => []];
        $prevRaw = Lang::$raw;
        Lang::$raw = false;
        try {
            View::render($name, \Novel\Controllers\PreviewData::for($name));
        } finally {
            View::$preview = $old;
            Lang::$raw = $prevRaw;
        }
    }
}
