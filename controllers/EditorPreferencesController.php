<?php
namespace Novel\Controllers;

use Novel\Core\EditorPreferences;
use Novel\Core\HttpException;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\ViewScanner;

/** Stores designer editor UI preferences in the current PHP session. */
class EditorPreferencesController
{
    public function save(Request $r): Response
    {
        $editor = (string) $r->input('editor', '');
        if (!in_array($editor, ['views', 'code'], true)) {
            throw new HttpException(400, 'Unknown editor');
        }

        $prefs = $r->input('prefs', []);
        if (!is_array($prefs)) {
            throw new HttpException(400, 'Bad preferences');
        }

        return Response::json([
            'ok'    => true,
            'prefs' => EditorPreferences::save($editor, $prefs, ViewScanner::viewNames()),
        ]);
    }
}
