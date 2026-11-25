<?php
namespace Novel\Tests;

require_once __DIR__ . '/PageEnv.php';

use Novel\Controllers\SiteController;
use Novel\Core\HttpException;
use Novel\Core\PageStore;
use Novel\Core\Request;
use Novel\Core\Response;
use PHPUnit\Framework\TestCase;

class SiteControllerDynamicTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PageEnv::boot();
    }

    protected function setUp(): void
    {
        PageEnv::reset();
    }

    private function seedPage(array $overrides = [], ?string $handlerCode = null, ?string $viewCode = null): array
    {
        $base = [
            'title' => 'Pricing', 'slug' => 'pricing', 'route' => '/{lang}/pricing',
            'methods' => ['GET'], 'view' => 'pricing', 'handler' => 'pricing.php', 'enabled' => true,
        ];
        $page = PageStore::save(array_merge($base, $overrides))['page'];

        $viewFile = VIEWS . '/' . $page['view'] . '.php';
        @mkdir(dirname($viewFile), 0775, true);
        file_put_contents($viewFile, $viewCode ?? '<?php echo "VIEW:" . ($msg ?? "default");');

        $handlerFile = PAGE_SCRIPTS_DIR . '/' . $page['handler'];
        @mkdir(dirname($handlerFile), 0775, true);
        file_put_contents($handlerFile, $handlerCode ?? "<?php\nreturn ['msg' => 'hello'];");

        return $page;
    }

    public function testRendersArrayHandler(): void
    {
        $this->seedPage();
        $res = (new SiteController())->dynamic(new Request('GET', '/en/pricing'));
        $this->assertSame(200, $res->status);
        $this->assertSame('VIEW:hello', $res->body);
    }

    public function testClosureHandlerReceivesRequestAndPage(): void
    {
        $this->seedPage([], "<?php\nreturn function(\\Novel\\Core\\Request \$r, array \$p) { return ['msg' => \$r->method . ':' . \$p['slug']]; };");
        $res = (new SiteController())->dynamic(new Request('GET', '/en/pricing'));
        $this->assertSame('VIEW:GET:pricing', $res->body);
    }

    public function testHandlerCanReturnResponse(): void
    {
        $this->seedPage([], "<?php\nreturn function() { return new \\Novel\\Core\\Response('DIRECT', 201); };");
        $res = (new SiteController())->dynamic(new Request('GET', '/en/pricing'));
        $this->assertSame(201, $res->status);
        $this->assertSame('DIRECT', $res->body);
    }

    public function testDirectRouteRenders(): void
    {
        $this->seedPage(['slug' => 'promo', 'route' => '/promo', 'view' => 'promo', 'handler' => 'promo.php'], "<?php\nreturn ['msg' => 'promo'];", '<?php echo "PROMO:" . ($msg ?? "");');
        $res = (new SiteController())->dynamic(new Request('GET', '/promo'));
        $this->assertSame('PROMO:promo', $res->body);
    }

    public function testMissingPageIs404(): void
    {
        try {
            (new SiteController())->dynamic(new Request('GET', '/en/nope'));
            $this->fail('Expected 404');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->status);
        }
    }

    public function testMissingHandlerIs500(): void
    {
        PageStore::save([
            'title' => 'Pricing', 'slug' => 'pricing', 'route' => '/{lang}/pricing',
            'methods' => ['GET'], 'view' => 'pricing', 'handler' => 'pricing.php', 'enabled' => true,
        ]);
        @mkdir(VIEWS, 0775, true);
        file_put_contents(VIEWS . '/pricing.php', 'ok');

        try {
            (new SiteController())->dynamic(new Request('GET', '/en/pricing'));
            $this->fail('Expected 500');
        } catch (HttpException $e) {
            $this->assertSame(500, $e->status);
            $this->assertStringContainsString('script', strtolower($e->getMessage()));
        }
    }

    public function testInvalidHandlerReturnIs500(): void
    {
        $this->seedPage([], "<?php\nreturn 'bad';");
        try {
            (new SiteController())->dynamic(new Request('GET', '/en/pricing'));
            $this->fail('Expected 500');
        } catch (HttpException $e) {
            $this->assertSame(500, $e->status);
        }
    }
}
