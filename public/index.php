<?php
use Novel\Core\Request;
use Novel\Core\Router;
use Novel\Middleware\AuthMiddleware;
use Novel\Middleware\CsrfMiddleware;
use Novel\Middleware\LangMiddleware;
use Novel\Middleware\RoleMiddleware;

// The only entry point. Every request lands here (see .htaccess).
require dirname(__DIR__) . '/core/bootstrap.php';

$router = new Router();
$router->alias('auth', AuthMiddleware::class);
$router->alias('role', RoleMiddleware::class);
$router->alias('csrf', CsrfMiddleware::class);
$router->alias('lang', LangMiddleware::class);
$router->globalMiddleware(['csrf']);

require ROOT . '/core/routes/routes.php';

$router->handle(Request::capture())->send();
