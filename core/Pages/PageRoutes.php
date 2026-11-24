<?php
namespace Novel\Core;

use Novel\Controllers\PageController;

class PageRoutes
{
    public static function register(Router $router, string $langPattern): void
    {
        foreach (PageStore::enabled() as $page) {
            $route = '/' . ltrim((string) ($page['route'] ?? ''), '/');
            if ($route === '/') {
                continue;
            }
            $methods = array_map('strtoupper', $page['methods'] ?? ['GET']);
            $handler = [PageController::class, 'dynamic'];

            foreach ($methods as $method) {
                if ($method === 'GET') {
                    $router->get("/$langPattern$route", $handler, ['lang']);
                } elseif ($method === 'POST') {
                    $router->post("/$langPattern$route", $handler, ['lang']);
                }
            }
        }
    }
}
