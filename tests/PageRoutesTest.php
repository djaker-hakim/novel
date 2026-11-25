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

    public function testRegistersEnabledPages(): void
    {
        PageStore::save([
            'title' => 'Pricing', 'slug' => 'pricing', 'route' => '/pricing',
            'methods' => ['GET'], 'view' => 'pages/pricing', 'handler' => 'pricing.php', 'enabled' => true,
        ]);
        PageStore::save([
            'title' => 'Contact2', 'slug' => 'contact2', 'route' => '/contact2',
            'methods' => ['GET', 'POST'], 'view' => 'pages/contact2', 'handler' => 'contact2.php', 'enabled' => true,
        ]);
        PageStore::save([
            'title' => 'Disabled', 'slug' => 'disabled', 'route' => '/disabled',
            'methods' => ['GET'], 'view' => 'pages/disabled', 'handler' => 'disabled.php', 'enabled' => false,
        ]);

        $router = new Router();
        $L = '{lang:en|fr|ar}';
        PageRoutes::register($router, $L);

        $routes = $router->routes();
        $this->assertCount(3, $routes); // pricing GET + contact2 GET + contact2 POST

        $patterns = array_map(fn($r) => [$r['methods'], $r['pattern']], $routes);
        $this->assertContains([['GET'], '/{lang:en|fr|ar}/pricing'], $patterns);
        $this->assertContains([['GET'], '/{lang:en|fr|ar}/contact2'], $patterns);
        $this->assertContains([['POST'], '/{lang:en|fr|ar}/contact2'], $patterns);

        foreach ($routes as $route) {
            $this->assertSame([\Novel\Controllers\SiteController::class, 'dynamic'], $route['handler']);
            $this->assertContains('lang', $route['middleware']);
        }
    }
}
