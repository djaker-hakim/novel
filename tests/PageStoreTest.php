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
        $this->assertSame('/{lang}/pricing', PageStore::normalizeRoute('/{lang}/pricing/'));
        $this->assertSame('/pricing', PageStore::normalizeRoute('pricing/'));
        $this->assertSame('pricing', PageStore::normalizeView('/pricing/'));
        $this->assertSame('pricing.php', PageStore::normalizeHandler('/pricing.php'));
    }

    public function testSaveAndFindDefaults(): void
    {
        $res = PageStore::save([
            'title' => 'Pricing',
            'slug' => 'pricing',
        ]);

        $this->assertTrue($res['ok']);
        $this->assertSame('pricing', $res['page']['slug']);
        $this->assertSame('/{lang}/pricing', $res['page']['route']);
        $this->assertSame(['GET'], $res['page']['methods']);
        $this->assertSame('pricing', $res['page']['view']);
        $this->assertSame('pricing.php', $res['page']['handler']);
        $this->assertTrue($res['page']['enabled']);
        $this->assertNotEmpty($res['page']['id']);

        $found = PageStore::find($res['page']['id']);
        $this->assertNotNull($found);
        $this->assertSame('Pricing', $found['title']);
        $this->assertCount(1, PageStore::all());
    }

    public function testValidationRejectsBadInput(): void
    {
        $bad = fn(array $input, string $msg) => function () use ($input, $msg) {
            $res = PageStore::save($input);
            $this->assertFalse($res['ok']);
            $this->assertStringContainsString($msg, (string) ($res['error'] ?? ''));
        };

        $bad(['title' => '', 'slug' => 'a'], 'Title')();
        $bad(['title' => 'A', 'slug' => '!!!'], 'Slug')();
        $bad(['title' => 'A', 'slug' => 'a', 'route' => '/A B'], 'Route')();
        $bad(['title' => 'A', 'slug' => 'a', 'route' => '/{lang}/admin'], 'reserved')();
        $bad(['title' => 'A', 'slug' => 'a', 'view' => '../bad'], 'View')();
        $bad(['title' => 'A', 'slug' => 'a', 'handler' => '../a.php'], 'Script')();
        $bad(['title' => 'A', 'slug' => 'a', 'handler' => 'Bad Name.php'], 'Script')();
        $bad(['title' => 'A', 'slug' => 'a', 'methods' => ['PUT']], 'method')();
    }

    public function testDirectAndLocalizedRoutes(): void
    {
        $localized = PageStore::save([
            'title' => 'Pricing', 'slug' => 'pricing', 'route' => '/{lang}/pricing',
            'view' => 'pricing', 'handler' => 'pricing.php',
        ]);
        $this->assertTrue($localized['ok']);

        $direct = PageStore::save([
            'title' => 'Promo', 'slug' => 'promo', 'route' => '/promo',
            'view' => 'promo', 'handler' => 'promo.php',
        ]);
        $this->assertTrue($direct['ok']);

        $dupLocalized = PageStore::save([
            'title' => 'Other', 'slug' => 'other', 'route' => '/{lang}/pricing',
            'view' => 'other', 'handler' => 'other.php',
        ]);
        $this->assertFalse($dupLocalized['ok']);
        $this->assertStringContainsString('Route', (string) $dupLocalized['error']);
    }

    public function testCollisions(): void
    {
        $ok = PageStore::save([
            'title' => 'Pricing', 'slug' => 'pricing', 'route' => '/{lang}/pricing',
            'view' => 'pricing', 'handler' => 'pricing.php',
        ]);
        $this->assertTrue($ok['ok']);

        $dupSlug = PageStore::save([
            'title' => 'Other', 'slug' => 'pricing', 'route' => '/{lang}/other',
            'view' => 'other', 'handler' => 'other.php',
        ]);
        $this->assertFalse($dupSlug['ok']);

        $dupView = PageStore::save([
            'title' => 'Other2', 'slug' => 'other2', 'route' => '/{lang}/other2',
            'view' => 'pricing', 'handler' => 'other2.php',
        ]);
        $this->assertFalse($dupView['ok']);

        $dupHandler = PageStore::save([
            'title' => 'Other3', 'slug' => 'other3', 'route' => '/{lang}/other3',
            'view' => 'other3', 'handler' => 'pricing.php',
        ]);
        $this->assertFalse($dupHandler['ok']);
    }

    public function testUpdateKeepsIdAndCreatedAt(): void
    {
        $created = PageStore::save([
            'title' => 'Pricing', 'slug' => 'pricing', 'route' => '/{lang}/pricing',
            'view' => 'pricing', 'handler' => 'pricing.php',
        ])['page'];

        $updated = PageStore::save([
            'title' => 'Pricing Updated', 'slug' => 'pricing', 'route' => '/{lang}/pricing-new',
            'methods' => ['GET', 'POST'], 'view' => 'pricing', 'handler' => 'pricing.php',
        ], $created['id']);

        $this->assertTrue($updated['ok']);
        $this->assertSame($created['id'], $updated['page']['id']);
        $this->assertSame($created['created_at'], $updated['page']['created_at']);
        $this->assertSame('/{lang}/pricing-new', $updated['page']['route']);
        $this->assertSame(['GET', 'POST'], $updated['page']['methods']);
    }

    public function testDelete(): void
    {
        $page = PageStore::save([
            'title' => 'Pricing', 'slug' => 'pricing',
        ])['page'];
        $this->assertTrue(PageStore::delete($page['id'])['ok']);
        $this->assertNull(PageStore::find($page['id']));
        $this->assertFalse(PageStore::delete($page['id'])['ok']);
    }

    public function testMatchRequestLocalizedAndDirect(): void
    {
        PageStore::save([
            'title' => 'Pricing', 'slug' => 'pricing', 'route' => '/{lang}/pricing',
            'methods' => ['GET'], 'view' => 'pricing', 'handler' => 'pricing.php', 'enabled' => true,
        ]);
        PageStore::save([
            'title' => 'Promo', 'slug' => 'promo', 'route' => '/promo',
            'methods' => ['GET'], 'view' => 'promo', 'handler' => 'promo.php', 'enabled' => true,
        ]);
        PageStore::save([
            'title' => 'Disabled', 'slug' => 'disabled', 'route' => '/{lang}/disabled',
            'methods' => ['GET'], 'view' => 'disabled', 'handler' => 'disabled.php', 'enabled' => false,
        ]);

        $this->assertSame('pricing', PageStore::matchRequest(new Request('GET', '/en/pricing'))['slug'] ?? null);
        $this->assertSame('pricing', PageStore::matchRequest(new Request('HEAD', '/fr/pricing'))['slug'] ?? null);
        $this->assertNull(PageStore::matchRequest(new Request('POST', '/en/pricing')));
        $this->assertSame('promo', PageStore::matchRequest(new Request('GET', '/promo'))['slug'] ?? null);
        $this->assertNull(PageStore::matchRequest(new Request('GET', '/en/promo'))); // direct route should not match localized path
        $this->assertNull(PageStore::matchRequest(new Request('GET', '/en/disabled')));
    }
}
