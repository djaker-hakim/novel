<?php
namespace Novel\Tests;

require_once __DIR__ . '/PageEnv.php';

use Novel\Core\PageStore;
use Novel\Core\Request;
use PHPUnit\Framework\TestCase;

class PageStoreTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PageEnv::boot();
    }

    protected function setUp(): void
    {
        PageEnv::reset();
    }

    public function testNormalizeHelpers(): void
    {
        $this->assertSame('my-page', PageStore::normalizeSlug('  My Page!! '));
        $this->assertSame('/pricing/team', PageStore::normalizeRoute('pricing/team/'));
        $this->assertSame('pages/pricing', PageStore::normalizeView('/pages/pricing/'));
        $this->assertSame('pricing.php', PageStore::normalizeHandler('/pricing.php'));
    }

    public function testSaveAndFind(): void
    {
        $res = PageStore::save([
            'title' => 'Pricing',
            'slug' => 'pricing',
            'route' => '/pricing',
            'methods' => ['GET'],
            'view' => 'pages/pricing',
            'handler' => 'pricing.php',
            'enabled' => true,
        ]);

        $this->assertTrue($res['ok']);
        $this->assertSame('pricing', $res['page']['slug']);
        $this->assertSame('/pricing', $res['page']['route']);
        $this->assertSame(['GET'], $res['page']['methods']);
        $this->assertSame('pages/pricing', $res['page']['view']);
        $this->assertSame('pricing.php', $res['page']['handler']);
        $this->assertTrue($res['page']['enabled']);
        $this->assertNotEmpty($res['page']['id']);
        $this->assertNotEmpty($res['page']['created_at']);
        $this->assertNotEmpty($res['page']['updated_at']);

        $found = PageStore::find($res['page']['id']);
        $this->assertNotNull($found);
        $this->assertSame('Pricing', $found['title']);

        $all = PageStore::all();
        $this->assertCount(1, $all);
        $this->assertArrayHasKey($res['page']['id'], $all);
    }

    public function testValidationRejectsBadInput(): void
    {
        $bad = fn(array $input, string $msg) => function () use ($input, $msg) {
            $res = PageStore::save($input);
            $this->assertFalse($res['ok']);
            $this->assertStringContainsString($msg, (string) ($res['error'] ?? ''));
        };

        $bad(['title' => '', 'slug' => 'a', 'route' => '/a', 'view' => 'pages/a', 'handler' => 'a.php'], 'Title')();
        $bad(['title' => 'A', 'slug' => '!!!', 'route' => '/a', 'view' => 'pages/a', 'handler' => 'a.php'], 'Slug')();
        $bad(['title' => 'A', 'slug' => 'a', 'route' => '/A B', 'view' => 'pages/a', 'handler' => 'a.php'], 'Route')();
        $bad(['title' => 'A', 'slug' => 'a', 'route' => '/admin', 'view' => 'pages/a', 'handler' => 'a.php'], 'reserved')();
        $bad(['title' => 'A', 'slug' => 'a', 'route' => '/about', 'view' => 'pages/a', 'handler' => 'a.php'], 'reserved')();
        $bad(['title' => 'A', 'slug' => 'a', 'route' => '/a', 'view' => 'home', 'handler' => 'a.php'], 'pages/')();
        $bad(['title' => 'A', 'slug' => 'a', 'route' => '/a', 'view' => 'pages/a', 'handler' => '../a.php'], 'Handler')();
        $bad(['title' => 'A', 'slug' => 'a', 'route' => '/a', 'view' => 'pages/a', 'handler' => 'a.php', 'methods' => ['PUT']], 'method')();
    }

    public function testCollisions(): void
    {
        $ok = PageStore::save([
            'title' => 'Pricing', 'slug' => 'pricing', 'route' => '/pricing',
            'methods' => ['GET'], 'view' => 'pages/pricing', 'handler' => 'pricing.php',
        ]);
        $this->assertTrue($ok['ok']);

        $dupSlug = PageStore::save([
            'title' => 'Other', 'slug' => 'pricing', 'route' => '/other',
            'methods' => ['GET'], 'view' => 'pages/other', 'handler' => 'other.php',
        ]);
        $this->assertFalse($dupSlug['ok']);
        $this->assertStringContainsString('Slug', (string) $dupSlug['error']);

        $dupRoute = PageStore::save([
            'title' => 'Other', 'slug' => 'other', 'route' => '/pricing',
            'methods' => ['GET'], 'view' => 'pages/other', 'handler' => 'other.php',
        ]);
        $this->assertFalse($dupRoute['ok']);
        $this->assertStringContainsString('Route', (string) $dupRoute['error']);

        // same route, different method is allowed
        $postOk = PageStore::save([
            'title' => 'Pricing Post', 'slug' => 'pricing-post', 'route' => '/pricing',
            'methods' => ['POST'], 'view' => 'pages/pricing-post', 'handler' => 'pricing-post.php',
        ]);
        $this->assertTrue($postOk['ok']);

        $dupView = PageStore::save([
            'title' => 'Other2', 'slug' => 'other2', 'route' => '/other2',
            'methods' => ['GET'], 'view' => 'pages/pricing', 'handler' => 'other2.php',
        ]);
        $this->assertFalse($dupView['ok']);

        $dupHandler = PageStore::save([
            'title' => 'Other3', 'slug' => 'other3', 'route' => '/other3',
            'methods' => ['GET'], 'view' => 'pages/other3', 'handler' => 'pricing.php',
        ]);
        $this->assertFalse($dupHandler['ok']);
    }

    public function testUpdateKeepsIdAndCreatedAt(): void
    {
        $created = PageStore::save([
            'title' => 'Pricing', 'slug' => 'pricing', 'route' => '/pricing',
            'methods' => ['GET'], 'view' => 'pages/pricing', 'handler' => 'pricing.php',
        ])['page'];

        $updated = PageStore::save([
            'title' => 'Pricing Updated', 'slug' => 'pricing', 'route' => '/pricing-new',
            'methods' => ['GET', 'POST'], 'view' => 'pages/pricing', 'handler' => 'pricing.php',
        ], $created['id']);

        $this->assertTrue($updated['ok']);
        $this->assertSame($created['id'], $updated['page']['id']);
        $this->assertSame($created['created_at'], $updated['page']['created_at']);
        $this->assertSame('/pricing-new', $updated['page']['route']);
        $this->assertSame(['GET', 'POST'], $updated['page']['methods']);
    }

    public function testDelete(): void
    {
        $page = PageStore::save([
            'title' => 'Pricing', 'slug' => 'pricing', 'route' => '/pricing',
            'methods' => ['GET'], 'view' => 'pages/pricing', 'handler' => 'pricing.php',
        ])['page'];

        $this->assertTrue(PageStore::delete($page['id'])['ok']);
        $this->assertNull(PageStore::find($page['id']));
        $this->assertFalse(PageStore::delete($page['id'])['ok']);
    }

    public function testMatchRequest(): void
    {
        PageStore::save([
            'title' => 'Pricing', 'slug' => 'pricing', 'route' => '/pricing',
            'methods' => ['GET'], 'view' => 'pages/pricing', 'handler' => 'pricing.php',
            'enabled' => true,
        ]);
        PageStore::save([
            'title' => 'Disabled', 'slug' => 'disabled', 'route' => '/disabled',
            'methods' => ['GET'], 'view' => 'pages/disabled', 'handler' => 'disabled.php',
            'enabled' => false,
        ]);

        $req = new Request('GET', '/en/pricing');
        $match = PageStore::matchRequest($req);
        $this->assertNotNull($match);
        $this->assertSame('pricing', $match['slug']);

        $head = new Request('HEAD', '/en/pricing');
        $this->assertNotNull(PageStore::matchRequest($head));

        $post = new Request('POST', '/en/pricing');
        $this->assertNull(PageStore::matchRequest($post));

        $disabled = new Request('GET', '/en/disabled');
        $this->assertNull(PageStore::matchRequest($disabled));

        $other = new Request('GET', '/en/other');
        $this->assertNull(PageStore::matchRequest($other));
    }
}
