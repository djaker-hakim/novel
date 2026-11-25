<?php
namespace Novel\Tests;

require_once __DIR__ . '/PageEnv.php';

use Novel\Core\PageRoutes;
use Novel\Core\PageStore;
use Novel\Core\Router;
use PHPUnit\Framework\TestCase;

class PageRoutesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PageEnv::boot();
    }

    protected function setUp(): void
    {
        PageEnv::reset();
    }

    public function testRegistersLocalizedAndDirectPages(): void
    {
        PageStore::save([
            'title' => 'Pricing', 'slug' => 'pricing', 'route' => '/{lang}/pricing',
            'methods' => ['GET'], 'view' => 'pricing', 'handler' => 'pricing.php', 'enabled' => true,
        ]);
        PageStore::save([
            'title' => 'Promo', 'slug' => 'promo', 'route' => '/promo',
            'methods' => ['GET', 'POST'], 'view' => 'promo', 'handler' => 'promo.php', 'enabled' => true,
        ]);
        PageStore::save([
            'title' => 'Disabled', 'slug' => 'disabled', 'route' => '/{lang}/disabled',
            'methods' => ['GET'], 'view' => 'disabled', 'handler' => 'disabled.php', 'enabled' => false,
        ]);

        $router = new Router();
        $L = '{lang:en|fr|ar}';
        PageRoutes::register($router, $L);

        $routes = $router->routes();
        $this->assertCount(3, $routes);

        $this->assertSame(['GET'], $routes[0]['methods']);
        $this->assertSame('/{lang:en|fr|ar}/pricing', $routes[0]['pattern']);
        $this->assertContains('lang', $routes[0]['middleware']);

        $this->assertSame('/promo', $routes[1]['pattern']);
        $this->assertSame([], $routes[1]['middleware']);
        $this->assertSame('/promo', $routes[2]['pattern']);
        $this->assertSame(['POST'], $routes[2]['methods']);

        foreach ($routes as $route) {
            $this->assertSame([\Novel\Controllers\SiteController::class, 'dynamic'], $route['handler']);
        }
    }
}
