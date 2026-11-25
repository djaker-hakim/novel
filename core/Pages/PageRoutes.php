<?php
namespace Novel\Core;

use Novel\Controllers\SiteController;

class PageRoutes
{
    public static function register(Router $router, string $langPattern): void
    {
        foreach (PageStore::enabled() as $page) {
            $route = PageStore::normalizeRoute((string) ($page['route'] ?? ''));
            if ($route === '/' || $route === '') {
                continue;
            }
            $methods = array_map('strtoupper', $page['methods'] ?? ['GET']);
            $handler = [SiteController::class, 'dynamic'];

            if (PageStore::routeHasLang($route)) {
                $pattern = str_replace('{lang}', $langPattern, $route);
                $middleware = ['lang'];
            } else {
                $pattern = $route;
                $middleware = [];
            }

            foreach ($methods as $method) {
                if ($method === 'GET') {
                    $router->get($pattern, $handler, $middleware);
                } elseif ($method === 'POST') {
                    $router->post($pattern, $handler, $middleware);
                }
            }
        }
    }
}
