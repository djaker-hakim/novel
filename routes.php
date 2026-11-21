<?php
use Novel\Controllers\AdminController;
use Novel\Controllers\AuthController;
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

// view editor: designers only
$router->group('/admin', ['auth', 'role:designer'], function (Router $r) {
    $r->get('/views', [ViewEditorController::class, 'index']);
    $r->get('/api/views', [ViewEditorController::class, 'files']);
    $r->get('/api/views/read', [ViewEditorController::class, 'read']);
    $r->post('/api/views/draft', [ViewEditorController::class, 'draft']);
    $r->post('/api/views/save', [ViewEditorController::class, 'save']);
    $r->get('/api/views/backups', [ViewEditorController::class, 'backups']);
    $r->post('/api/views/restore', [ViewEditorController::class, 'restore']);
    $r->get('/views/preview', [ViewEditorController::class, 'preview']);
});

// ---------------------------------------------------------------- site
// {lang} only matches the languages from config.php, so it never swallows /admin.
$L = '{lang:' . implode('|', array_map('preg_quote', config('langs'))) . '}';

$router->get('/', [PageController::class, 'root']);
$router->get("/$L", [PageController::class, 'home'], ['lang']);
$router->get("/$L/about", [PageController::class, 'about'], ['lang']);
$router->get("/$L/contact", [PageController::class, 'contact'], ['lang']);
$router->post("/$L/contact", [PageController::class, 'send'], ['lang']);
