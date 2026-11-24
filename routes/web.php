<?php
use Novel\Controllers\SiteController;
use Novel\Core\PageRoutes;
use Novel\Core\Router;

/** @var Router $router */

// ---------------------------------------------------------------- site
// {lang} only matches the languages from config.php, so it never swallows /admin.
$L = '{lang:' . implode('|', array_map('preg_quote', config('langs'))) . '}';

$router->get('/', [SiteController::class, 'root']);
$router->get("/$L", [SiteController::class, 'home'], ['lang']);
$router->get("/$L/about", [SiteController::class, 'about'], ['lang']);
$router->get("/$L/contact", [SiteController::class, 'contact'], ['lang']);
$router->post("/$L/contact", [SiteController::class, 'send'], ['lang']);

// CMS-created pages
PageRoutes::register($router, $L);
