<?php
use Novel\Controllers\AdminController;
use Novel\Controllers\AuthController;
use Novel\Controllers\CodeEditorController;
use Novel\Controllers\EditorPreferencesController;
use Novel\Controllers\LangEditorController;
use Novel\Controllers\PagesController;
use Novel\Controllers\ProfileController;
use Novel\Controllers\UsersController;
use Novel\Controllers\MediaController;
use Novel\Controllers\SettingsController;
use Novel\Controllers\AgentController;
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
    $r->post('/api/lang-file/create', [LangEditorController::class, 'create']);
    $r->post('/api/lang-file/delete', [LangEditorController::class, 'deleteFile']);
    $r->get('/api/lang/{lang}', [LangEditorController::class, 'list']);
    $r->get('/api/lang/{lang}/export', [LangEditorController::class, 'export']);
    $r->post('/api/lang/{lang}/import', [LangEditorController::class, 'import']);
    $r->post('/api/lang/{lang}/save', [LangEditorController::class, 'save']);
    $r->post('/api/lang/{lang}/delete', [LangEditorController::class, 'delete']);
    $r->post('/api/lang/{lang}/sync', [LangEditorController::class, 'sync']);

    $r->get('/profile', [ProfileController::class, 'index']);
    $r->post('/api/profile/save', [ProfileController::class, 'save']);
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
    $r->post('/api/code/script/draft', [CodeEditorController::class, 'scriptDraft']);
    $r->post('/api/code/script/save', [CodeEditorController::class, 'scriptSave']);
    $r->post('/api/code/asset/save', [CodeEditorController::class, 'saveAsset']);
    $r->get('/api/code/backups', [CodeEditorController::class, 'backups']);
    $r->post('/api/code/restore', [CodeEditorController::class, 'restore']);
    $r->get('/code/preview', [CodeEditorController::class, 'preview']);
});

// view editor: designers only (field values; button labels and links are written into the template)
$router->group('/admin', ['auth', 'role:designer'], function (Router $r) {
    $r->get('/views', [ViewEditorController::class, 'index']);
    $r->get('/api/views/show', [ViewEditorController::class, 'show']);
    $r->post('/api/views/field', [ViewEditorController::class, 'saveField']);
    $r->post('/api/views/button', [ViewEditorController::class, 'saveButton']);
    $r->post('/api/views/link', [ViewEditorController::class, 'saveLink']);
});

// pages CRUD: designers only (backend API, no frontend)
$router->group('/admin', ['auth', 'role:designer'], function (Router $r) {
    $r->get('/pages', [PagesController::class, 'index']);
    $r->get('/api/pages', [PagesController::class, 'list']);
    $r->get('/api/pages/show', [PagesController::class, 'show']);
    $r->post('/api/pages/save', [PagesController::class, 'save']);
    $r->post('/api/pages/delete', [PagesController::class, 'delete']);
});

// users CRUD: designers only
$router->group('/admin', ['auth', 'role:designer'], function (Router $r) {
    $r->get('/users', [UsersController::class, 'index']);
    $r->get('/api/users', [UsersController::class, 'list']);
    $r->get('/api/users/show', [UsersController::class, 'show']);
    $r->post('/api/users/save', [UsersController::class, 'save']);
    $r->post('/api/users/delete', [UsersController::class, 'delete']);
});

// media gallery: designers only
$router->group('/admin', ['auth', 'role:designer'], function (Router $r) {
    $r->get('/media', [MediaController::class, 'index']);
    $r->get('/api/media', [MediaController::class, 'list']);
    $r->post('/api/media/upload', [MediaController::class, 'upload']);
    $r->post('/api/media/delete', [MediaController::class, 'delete']);
});

// settings: designers only
$router->group('/admin', ['auth', 'role:designer'], function (Router $r) {
    $r->get('/settings', [SettingsController::class, 'index']);
    $r->post('/api/settings/save', [SettingsController::class, 'save']);
});

// ai mode: designers only
$router->group('/admin', ['auth', 'role:designer'], function (Router $r) {
    $r->get('/ai', [AgentController::class, 'index']);
    $r->get('/api/ai/status', [AgentController::class, 'status']);
    $r->post('/api/ai/chat', [AgentController::class, 'chat']);
    $r->post('/api/ai/reset', [AgentController::class, 'reset']);
});

// ---------------------------------------------------------------- site
require ROOT . '/routes/web.php';
