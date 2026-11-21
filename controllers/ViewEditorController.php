<?php
namespace Novel\Controllers;
use Novel\Core\Auth;
use Novel\Core\Csrf;
use Novel\Core\HttpException;
use Novel\Core\Lang;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\Sanitizer;
use Novel\Core\Store;
use Novel\Core\Validator;
use Novel\Core\View;
use Novel\Core\ViewScanner;/**
 * View editor (designers only). Edits views/*.php. Every save is syntax-checked
 * and backed up first. The preview shows the page with source text, before translation.
 */
class ViewEditorController
{
    private const SKIP_TAGS = ['html', 'head', 'meta', 'link', 'title', 'script', 'style', 'base', 'noscript'];

    public function index(Request $r): Response
    {
        return new Response(View::core('view_editor', [
            'views' => ViewScanner::viewNames(),
            'rules' => Validator::rules(),
            'lang'  => config('default_lang'),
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
            'source' => $source,
            'backups' => Store::backups($this->group($name)),
        ]);
    }

    /** Live preview of unsaved source. Syntax errors come back as data, not as a failed request. */
    public function draft(Request $r): Response
    {
        $name = $this->name($r);
        $source = (string) $r->input('source', '');
        $analysis = $this->analysis($name, $source);
        try {
            $html = $this->render($name, $source);
            return Response::json(['ok' => true, 'html' => $html, 'parse' => null] + $analysis);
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

    /** The saved view as a visitor's preview, with source text (GET, opens in a new tab). */
    public function preview(Request $r): Response
    {
        $name = $this->name($r);
        try {
            return new Response($this->render($name, (string) file_get_contents($this->file($name))));
        } catch (\Throwable $e) {
            return new Response('<pre>' . e($e->getMessage()) . '</pre>', 500);
        }
    }

    /** Renders the view with the source passed in and sample data, without touching the file. */
    private function render(string $name, string $source): string
    {
        View::$preview = ['overrides' => [$name => $source], 'seen' => []];
        Lang::$raw = false;
        try {
            return View::render($name, PreviewData::for($name));
        } finally {
            View::$preview = null;
            Lang::$raw = false;
        }
    }

    /** Everything the editor panels need: problems, fields, keys, variables and the tags for click-to-edit. */
    private function analysis(string $name, string $source): array
    {
        $fields = ViewScanner::fields($source);
        $values = [];
        foreach ($fields as $f) {
            $values[$f['key']] = Lang::get($f['key']);
        }
        return [
            'errors' => Validator::check($source),
            'fields' => $fields,
            'values' => $values,
            'keys' => ViewScanner::keys($source),
            'vars' => PreviewData::names($name),
            'tags' => $this->tagList($source),
        ];
    }

    /** Tags with the UTF-16 offset of '<', so the browser can locate them in the textarea. */
    private function tagList(string $source): array
    {
        $out = [];
        foreach (ViewScanner::tags($source) as $t) {
            if (in_array($t['name'], self::SKIP_TAGS, true)) {
                continue;
            }
            $out[] = [
                'cpos' => $t['cpos'],
                'name' => $t['rawName'],
                'attrs' => array_map(fn($a) => $a['value'], $t['attrs']),
                'allowed' => Validator::allowedFor($t['name']),
            ];
        }
        return $out;
    }

    private function name(Request $r): string
    {
        $name = (string) ($r->input('name') ?? '');
        if (!View::validName($name)) {
            throw new HttpException(400, 'Bad view name');
        }
        $this->file($name);   // throws when the view doesn't exist
        return $name;
    }

    private function file(string $name): string
    {
        $file = VIEWS . "/$name.php";
        if (!View::validName($name) || !is_file($file)) {
            throw new HttpException(404, 'View not found');
        }
        return $file;
    }

    private function group(string $name): string
    {
        return 'view-' . str_replace('/', '-', $name);
    }
}
