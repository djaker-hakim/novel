<?php
use Novel\Controllers\PageController;
use Novel\Core\PageRoutes;
use Novel\Core\Router;

/** @var Router $router */

// ---------------------------------------------------------------- site
// {lang} only matches the languages from config.php, so it never swallows /admin.
$L = '{lang:' . implode('|', array_map('preg_quote', config('langs'))) . '}';

$router->get('/', [PageController::class, 'root']);
$router->get("/$L", [PageController::class, 'home'], ['lang']);
$router->get("/$L/about", [PageController::class, 'about'], ['lang']);
$router->get("/$L/contact", [PageController::class, 'contact'], ['lang']);
$router->post("/$L/contact", [PageController::class, 'send'], ['lang']);

// CMS-created pages
PageRoutes::register($router, $L);
