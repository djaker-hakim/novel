<?php
namespace Novel\Controllers;

use Novel\Core\HttpException;
use Novel\Core\PageStore;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\Store;
use Novel\Core\View;

class PagesController
{
    public function index(Request $r): Response
    {
        $pages = array_values(PageStore::all());
        usort($pages, fn($a, $b) => strcmp((string) ($a['route'] ?? ''), (string) ($b['route'] ?? '')));
        return new Response(View::core('pages_editor', [
            'title' => 'Pages',
            'bodyClass' => 'admin pages',
            'pages' => $pages,
            'langs' => config('langs'),
        ]));
    }

    public function list(Request $r): Response
    {
        $pages = array_values(PageStore::all());
        usort($pages, fn($a, $b) => strcmp((string) ($a['route'] ?? ''), (string) ($b['route'] ?? '')));
        return Response::json(['pages' => $pages]);
    }

    public function show(Request $r): Response
    {
        $id = trim((string) $r->input('id', ''));
        $page = PageStore::find($id);
        if (!$page) {
            throw new HttpException(404, 'Page not found');
        }
        $page['handler_code'] = $this->readHandler((string) ($page['handler'] ?? ''));
        $page['view_exists'] = View::validName((string) ($page['view'] ?? '')) && is_file(VIEWS . '/' . $page['view'] . '.php');
        return Response::json(['page' => $page]);
    }

    public function save(Request $r): Response
    {
        $id = trim((string) $r->input('id', ''));
        $id = $id !== '' ? $id : null;
        $existing = $id ? PageStore::find($id) : null;
        if ($id !== null && !$existing) {
            throw new HttpException(404, 'Page not found');
        }

        $input = [
            'title'   => $r->input('title', $existing['title'] ?? ''),
            'slug'    => $r->input('slug', $existing['slug'] ?? ''),
            'route'   => $r->input('route', $existing['route'] ?? ''),
            'methods' => $r->input('methods', $existing['methods'] ?? ['GET']),
            'view'    => $r->input('view', $existing['view'] ?? ''),
            'handler' => $r->input('handler', $existing['handler'] ?? ''),
            'enabled' => $r->input('enabled', $existing['enabled'] ?? true),
        ];

        $result = PageStore::save($input, $id);
        if (!$result['ok']) {
            throw new HttpException(422, $result['error'] ?? 'Invalid page');
        }
        $page = $result['page'];

        $this->ensureView($page, $r->input('view_code', null));
        $this->writeHandler($page, $r->input('handler_code', null), $existing === null);

        $page['handler_code'] = $this->readHandler((string) $page['handler']);
        $page['view_exists'] = is_file(VIEWS . '/' . $page['view'] . '.php');
        return Response::json(['ok' => true, 'page' => $page]);
    }

    public function delete(Request $r): Response
    {
        $id = trim((string) $r->input('id', ''));
        $page = PageStore::find($id);
        if (!$page) {
            throw new HttpException(404, 'Page not found');
        }

        $deleteFiles = (bool) $r->input('delete_files', false);
        $result = PageStore::delete($id);
        if (!$result['ok']) {
            throw new HttpException(404, $result['error'] ?? 'Page not found');
        }

        if ($deleteFiles) {
            $this->deleteFiles($page);
        }

        return Response::json(['ok' => true]);
    }

    private function ensureView(array $page, $viewCode): void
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
            Store::writeText($file, $viewCode, 'view-' . str_replace('/', '-', $view));
            return;
        }

        if (!is_file($file)) {
            Store::writeText($file, $this->defaultView($page), 'view-' . str_replace('/', '-', $view));
        }
    }

    private function writeHandler(array $page, $handlerCode, bool $isNew): void
    {
        $handler = $this->handlerPath($page);
        $dir = dirname($handler);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new HttpException(500, 'Cannot create script directory');
        }

        if (is_string($handlerCode)) {
            Store::writeText($handler, $handlerCode, 'page-handler-' . ($page['slug'] ?? 'page'));
            return;
        }

        if ($isNew && !is_file($handler)) {
            Store::writeText($handler, $this->defaultHandler($page), 'page-handler-' . ($page['slug'] ?? 'page'));
        }
    }

    private function readHandler(string $handler): string
    {
        $handler = ltrim(str_replace('\\', '/', $handler), '/');
        if (str_starts_with($handler, 'controllers/pages/')) {
            $handler = substr($handler, strlen('controllers/pages/'));
        }
        if ($handler === '' || str_contains($handler, '..') || !preg_match('#^[a-z0-9][a-z0-9_/-]*\.php$#', $handler)) {
            return '';
        }
        $file = PAGE_SCRIPTS_DIR . '/' . $handler;
        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    private function handlerPath(array $page): string
    {
        $handler = ltrim(str_replace('\\', '/', (string) ($page['handler'] ?? '')), '/');
        if (str_starts_with($handler, 'controllers/pages/')) {
            $handler = substr($handler, strlen('controllers/pages/'));
        }
        if ($handler === '' || str_contains($handler, '..') || !preg_match('#^[a-z0-9][a-z0-9_/-]*\.php$#', $handler)) {
            throw new HttpException(422, 'Invalid page script');
        }
        return PAGE_SCRIPTS_DIR . '/' . $handler;
    }

    private function deleteFiles(array $page): void
    {
        $view = (string) ($page['view'] ?? '');
        if (View::validName($view)) {
            $file = VIEWS . '/' . $view . '.php';
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $handler = ltrim(str_replace('\\', '/', (string) ($page['handler'] ?? '')), '/');
        if (str_starts_with($handler, 'controllers/pages/')) {
            $handler = substr($handler, strlen('controllers/pages/'));
        }
        if ($handler !== '' && !str_contains($handler, '..') && preg_match('#^[a-z0-9][a-z0-9_/-]*\.php$#', $handler)) {
            $file = PAGE_SCRIPTS_DIR . '/' . $handler;
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    private function defaultView(array $page): string
    {
        $title = addslashes((string) ($page['title'] ?? 'Page'));
        return "<?php layout('layouts/main') ?>\n\n<section class=\"section\">\n  <div class=\"container\">\n    <h1 data-title=\"{$title}\"><?= e(__('{$title}')) ?></h1>\n    <p data-text=\"{$title} description\"><?= __('{$title} description') ?></p>\n  </div>\n</section>\n";
    }

    private function defaultHandler(array $page): string
    {
        $methods = array_map('strtoupper', $page['methods'] ?? ['GET']);
        $hasGet = in_array('GET', $methods, true);
        $hasPost = in_array('POST', $methods, true);

        if ($hasGet && $hasPost) {
            return <<<'PHP'
<?php

return function (\Novel\Core\Request $request, array $page): array {
    if ($request->method === 'POST') {
        // logic for post here 
        return [];
    }

    // logic for get here
    return [];
};

PHP;
        }

        if ($hasPost) {
            return <<<'PHP'
<?php

return function (\Novel\Core\Request $request, array $page): array {
    // logic for post here 
    return [];
};

PHP;
        }

        return <<<'PHP'
<?php

return function (\Novel\Core\Request $request, array $page): array {
    // logic for get here
    return [];
};

PHP;
    }
}
