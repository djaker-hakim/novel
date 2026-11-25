<?php
namespace Novel\Controllers;

use Novel\Core\EditorPreferences;
use Novel\Core\HttpException;
use Novel\Core\PageStore;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\Store;
use Novel\Core\Validator;
use Novel\Core\View;
use Novel\Core\ViewScanner;

/**
 * Code editor (designers only). Edits the raw PHP in views/*.php with Monaco.
 * Every save is syntax-checked and backed up first. For field values, use the
 * view editor instead.
 */
class CodeEditorController extends ViewSourceController
{
    public function index(Request $r): Response
    {
        $views = ViewScanner::viewNames();
        return new Response(View::core('code_editor', [
            'views' => $views,
            'lang'  => config('default_lang'),
            'prefs' => EditorPreferences::for('code', $views),
        ]));
    }

    public function files(Request $r): Response
    {
        return Response::json(['views' => ViewScanner::viewNames()]);
    }

    public function read(Request $r): Response
    {
        $name = $this->name($r);
        $source = (string) file_get_contents($this->file($name));
        return Response::json($this->analysis($name, $source) + [
            'source'  => $source,
            'assets'  => $this->assets($name),
            'script'  => $this->script($name),
            'backups' => Store::backups($this->group($name)),
        ]);
    }

    protected function script(string $name): array
    {
        $page = PageStore::findByView($name);
        if (!$page) {
            return ['exists' => false, 'handler' => '', 'source' => '', 'page_id' => null];
        }
        $handler = (string) ($page['handler'] ?? '');
        $file = PageStore::handlerFile($handler);
        $exists = $file !== null && is_file($file);
        return [
            'exists'  => $exists,
            'handler' => $handler,
            'source'  => $exists ? (string) file_get_contents($file) : '',
            'page_id' => $page['id'] ?? null,
        ];
    }

    /** CSS/JS companions for this view, with their current contents for the editor tabs. */
    protected function assets(string $name): array
    {
        $out = [];
        foreach (['css', 'js'] as $type) {
            try {
                $asset = view_asset_path($name, $type);
            } catch (\InvalidArgumentException $e) {
                throw new HttpException(400, $e->getMessage());
            }
            $out[$type] = [
                'exists' => $asset['exists'],
                'url'    => $asset['url'],
                'source' => $asset['exists'] ? (string) file_get_contents($asset['path']) : '',
            ];
        }
        return $out;
    }

    /** Checks unsaved source without writing it. Syntax errors come back as data, not as a failed request. */
    public function draft(Request $r): Response
    {
        $name = $this->name($r);
        $source = (string) $r->input('source', '');
        $analysis = $this->analysis($name, $source);
        try {
            $this->render($name, $source);
            return Response::json(['ok' => true, 'parse' => null] + $analysis);
        } catch (\Throwable $e) {
            return Response::json(['ok' => false, 'parse' => $e->getMessage(), 'line' => $e->getLine()] + $analysis);
        }
    }

    public function save(Request $r): Response
    {
        $name = $this->name($r);
        $source = (string) $r->input('source', '');

        $errors = Validator::check($source);
        if ($errors) {
            return Response::json(['ok' => false, 'error' => 'Fix the data-* problems first', 'errors' => $errors], 422);
        }
        try {
            $this->render($name, $source);
        } catch (\ParseError $e) {
            return Response::json(['ok' => false, 'error' => 'PHP syntax error on line ' . $e->getLine() . ': ' . $e->getMessage()], 422);
        } catch (\Throwable $e) {
            // runtime notices (a variable missing from the preview data) don't block a save
        }

        Store::writeText($this->file($name), $source, $this->group($name));
        return Response::json(['ok' => true, 'backups' => Store::backups($this->group($name))]);
    }

    /** Saves a per-view CSS/JS companion. Creating an empty file is how a new tab is added. */
    public function saveAsset(Request $r): Response
    {
        $name = $this->name($r);
        $type = strtolower((string) $r->input('type', ''));
        try {
            $asset = view_asset_path($name, $type);
        } catch (\InvalidArgumentException $e) {
            throw new HttpException(400, $e->getMessage());
        }

        $source = (string) $r->input('source', '');
        $group = $this->group($name) . '-' . $type;
        Store::writeText($asset['path'], $source, $group);
        return Response::json([
            'ok'      => true,
            'exists'  => true,
            'url'     => asset('views/' . $name . '.' . $type),
            'source'  => $source,
            'backups' => Store::backups($group),
        ]);
    }

    public function scriptDraft(Request $r): Response
    {
        $name = $this->name($r);
        $page = PageStore::findByView($name);
        if (!$page) {
            throw new HttpException(404, 'No page uses this view');
        }
        $source = (string) $r->input('source', '');
        try {
            token_get_all($source, TOKEN_PARSE);
            return Response::json(['ok' => true, 'parse' => null, 'line' => null]);
        } catch (\ParseError $e) {
            return Response::json(['ok' => false, 'parse' => $e->getMessage(), 'line' => $e->getLine()]);
        }
    }

    public function scriptSave(Request $r): Response
    {
        $name = $this->name($r);
        $page = PageStore::findByView($name);
        if (!$page) {
            throw new HttpException(404, 'No page uses this view');
        }
        $handler = (string) ($page['handler'] ?? '');
        $file = PageStore::handlerFile($handler);
        if ($file === null) {
            throw new HttpException(422, 'Invalid page script');
        }
        $source = (string) $r->input('source', '');
        try {
            token_get_all($source, TOKEN_PARSE);
        } catch (\ParseError $e) {
            return Response::json(['ok' => false, 'error' => 'PHP syntax error on line ' . $e->getLine() . ': ' . $e->getMessage()], 422);
        }

        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new HttpException(500, 'Cannot create script directory');
        }
        $group = 'page-handler-' . ($page['slug'] ?? 'page');
        Store::writeText($file, $source, $group);
        return Response::json([
            'ok'      => true,
            'exists'  => true,
            'handler' => $handler,
            'source'  => $source,
            'backups' => Store::backups($group),
        ]);
    }

    public function backups(Request $r): Response
    {
        return Response::json(['backups' => Store::backups($this->group($this->name($r)))]);
    }

    public function restore(Request $r): Response
    {
        $name = $this->name($r);
        $group = $this->group($name);
        $source = (string) file_get_contents(Store::backupPath($group, (string) $r->input('file', '')));
        Store::writeText($this->file($name), $source, $group);
        return Response::json(['ok' => true, 'source' => $source, 'backups' => Store::backups($group)]);
    }

    /** The saved view as a visitor would see it (GET, opens in a new tab). */
    public function preview(Request $r): Response
    {
        $name = $this->name($r);
        try {
            return new Response($this->render($name, (string) file_get_contents($this->file($name))));
        } catch (\Throwable $e) {
            return new Response('<pre>' . e($e->getMessage()) . '</pre>', 500);
        }
    }
}
