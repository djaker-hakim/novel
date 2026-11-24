<?php
namespace Novel\Controllers;

use Novel\Core\HttpException;
use Novel\Core\Lang;
use Novel\Core\Request;
use Novel\Core\Validator;
use Novel\Core\View;
use Novel\Core\ViewScanner;

/**
 * Shared view-source plumbing for the two designer screens.
 *
 * The code editor uses it to read/render/save raw templates. The view editor only
 * uses it to render a saved template and describe its editable fields, plus two
 * narrow routes that rewrite button text and link text/href.
 */
abstract class ViewSourceController
{
    protected const SKIP_TAGS = ['html', 'head', 'meta', 'link', 'title', 'script', 'style', 'base', 'noscript'];

    /** Renders a view with the source passed in and sample data, without touching the file. */
    protected function render(string $name, string $source): string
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

    /** Everything the code editor needs: problems, fields, keys, variables and the tags for click-to-navigate. */
    protected function analysis(string $name, string $source): array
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

    /** Tags with the UTF-16 offset of '<', so the browser can locate them in the source. */
    protected function tagList(string $source): array
    {
        $out = [];
        foreach (ViewScanner::tags($source) as $t) {
            if (in_array($t['name'], self::SKIP_TAGS, true)) {
                continue;
            }
            $out[] = [
                'cpos' => $t['cpos'],
                'line' => $t['line'],
                'name' => $t['rawName'],
                'attrs' => array_map(fn($a) => $a['value'], $t['attrs']),
                'allowed' => Validator::allowedFor($t['name']),
            ];
        }
        return $out;
    }

    protected function name(Request $r): string
    {
        $name = (string) ($r->input('name') ?? '');
        if (!View::validName($name)) {
            throw new HttpException(400, 'Bad view name');
        }
        $this->file($name);   // throws when the view doesn't exist
        return $name;
    }

    protected function file(string $name): string
    {
        $file = VIEWS . "/$name.php";
        if (!View::validName($name) || !is_file($file)) {
            throw new HttpException(404, 'View not found');
        }
        return $file;
    }

    protected function group(string $name): string
    {
        return 'view-' . str_replace('/', '-', $name);
    }
}
