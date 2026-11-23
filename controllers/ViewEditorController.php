<?php
namespace Novel\Controllers;
use Novel\Core\EditorPreferences;
use Novel\Core\Lang;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\Validator;
use Novel\Core\View;
use Novel\Core\ViewScanner;
/**
 * View editor (designers only). Edits the values of the data-* fields declared in
 * Validator::rules() through the translations for the default language. It never
 * writes view source: raw PHP editing lives in CodeEditorController.
 */
class ViewEditorController extends ViewSourceController
{
    public function index(Request $r): Response
    {
        $views = ViewScanner::viewNames();
        return new Response(View::core('view_editor', [
            'views' => $views,
            'rules' => Validator::rules(),
            'lang'  => config('default_lang'),
            'prefs' => EditorPreferences::for('views', $views),
        ]));
    }

    /**
     * One call loads everything the visual editor needs: the editable fields, their
     * current values and a preview. No source, tags or backups are exposed here.
     */
    public function show(Request $r): Response
    {
        $name = $this->name($r);
        $source = (string) file_get_contents($this->file($name));

        $fields = ViewScanner::fields($source);
        $values = [];
        $byPos = [];
        foreach ($fields as $f) {
            $values[$f['key']] = Lang::get($f['key']);
            $byPos[(string) $f['cpos']][] = $f;
        }

        try {
            $html = $this->render($name, $source);
        } catch (\Throwable $e) {
            $html = '<pre>' . e($e->getMessage()) . '</pre>';
        }

        return Response::json([
            'name' => $name,
            'fields' => $fields,
            'values' => $values,
            'byPos' => $byPos,
            'html' => $html,
        ]);
    }
}
