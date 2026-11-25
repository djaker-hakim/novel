<?php
use Novel\Core\PageRoutes;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\Router;

/** @var Router $router */

$L = '{lang:' . implode('|', array_map('preg_quote', config('langs'))) . '}';

$router->get('/', function (Request $request): Response {
    return redirect('/' . config('default_lang'));
});

// CMS-created pages
PageRoutes::register($router, $L);
