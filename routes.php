<?php
use Novel\Controllers\AdminController;
use Novel\Controllers\AuthController;
use Novel\Controllers\CodeEditorController;
use Novel\Controllers\EditorPreferencesController;
use Novel\Controllers\LangEditorController;
use Novel\Controllers\PageController;
use Novel\Controllers\ViewEditorController;
use Novel\Core\Router;

/** @var Router $router */

// ---------------------------------------------------------------- admin
$router->get('/admin/login', [AuthController::class, 'loginForm']);
$router->post('/admin/login', [AuthController::class, 'login']);
$router->get('/admin/setup', [AuthController::class, 'setupForm']);
$router->post('/admin/setup', [AuthController::class, 'setup']);
$router->post('/admin/logout', [AuthController::class, 'logout'], ['auth']);

// content editor: designers and editors
$router->group('/admin', ['auth', 'role:editor|designer'], function (Router $r) {
    $r->get('', [AdminController::class, 'index']);
    $r->get('/lang', [LangEditorController::class, 'index']);
    $r->get('/lang/{lang}', [LangEditorController::class, 'show']);
    $r->get('/api/lang/{lang}', [LangEditorController::class, 'list']);
    $r->post('/api/lang/{lang}/save', [LangEditorController::class, 'save']);
    $r->post('/api/lang/{lang}/delete', [LangEditorController::class, 'delete']);
    $r->post('/api/lang/{lang}/sync', [LangEditorController::class, 'sync']);
    $r->get('/api/fields', [LangEditorController::class, 'fields']);
    $r->post('/api/upload', [LangEditorController::class, 'upload']);
});

// shared editor preferences: designers only (session-backed UI state)
$router->group('/admin', ['auth', 'role:designer'], function (Router $r) {
    $r->post('/api/prefs', [EditorPreferencesController::class, 'save']);
});

// code editor: designers only (raw PHP source + backups)
$router->group('/admin', ['auth', 'role:designer'], function (Router $r) {
    $r->get('/code', [CodeEditorController::class, 'index']);
    $r->get('/api/code', [CodeEditorController::class, 'files']);
    $r->get('/api/code/read', [CodeEditorController::class, 'read']);
    $r->post('/api/code/draft', [CodeEditorController::class, 'draft']);
    $r->post('/api/code/save', [CodeEditorController::class, 'save']);
    $r->post('/api/code/asset/save', [CodeEditorController::class, 'saveAsset']);
    $r->get('/api/code/backups', [CodeEditorController::class, 'backups']);
    $r->post('/api/code/restore', [CodeEditorController::class, 'restore']);
    $r->get('/code/preview', [CodeEditorController::class, 'preview']);
});

// view editor: designers only (field values; button labels and links are written into the template)
$router->group('/admin', ['auth', 'role:designer'], function (Router $r) {
    $r->get('/views', [ViewEditorController::class, 'index']);
    $r->get('/api/views/show', [ViewEditorController::class, 'show']);
    $r->post('/api/views/button', [ViewEditorController::class, 'saveButton']);
    $r->post('/api/views/link', [ViewEditorController::class, 'saveLink']);
});

// ---------------------------------------------------------------- site
// {lang} only matches the languages from config.php, so it never swallows /admin.
$L = '{lang:' . implode('|', array_map('preg_quote', config('langs'))) . '}';

$router->get('/', [PageController::class, 'root']);
$router->get("/$L", [PageController::class, 'home'], ['lang']);
$router->get("/$L/about", [PageController::class, 'about'], ['lang']);
$router->get("/$L/contact", [PageController::class, 'contact'], ['lang']);
$router->post("/$L/contact", [PageController::class, 'send'], ['lang']);
