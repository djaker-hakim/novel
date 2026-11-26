<?php
namespace Novel\Tests;

require_once __DIR__ . '/PageEnv.php';

use Novel\Controllers\SettingsController;
use Novel\Core\AppConfig;
use Novel\Core\HttpException;
use Novel\Core\Request;
use PHPUnit\Framework\TestCase;

class SettingsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PageEnv::boot();
    }

    protected function setUp(): void
    {
        PageEnv::reset();
        @unlink(AppConfig::path());
        $GLOBALS['config'] = array_merge($GLOBALS['config'] ?? [], [
            'app_name'     => 'Novel',
            'db_name'      => 'novel',
            'session_name' => 'novel',
            'default_lang' => 'en',
            'langs'        => ['en', 'fr', 'ar'],
            'rtl'          => ['ar'],
            'debug'        => true,
            'backups'      => 10,
            'per_page'     => 25,
            'upload_max'   => 5 * 1024 * 1024,
            'upload_width' => 2000,
        ]);
    }

    private function jsonBody(\Novel\Core\Response $res): array
    {
        $data = json_decode($res->body, true);
        $this->assertIsArray($data);
        return $data;
    }

    public function testSavePersistsWhitelistedSettings(): void
    {
        $controller = new SettingsController();
        $res = $controller->save(new Request('POST', '/admin/api/settings/save', [], [
            'app_name'      => 'My Site',
            'default_lang'  => 'fr',
            'langs'         => 'en, fr, ar',
            'rtl'           => 'ar',
            'debug'         => false,
            'backups'       => 15,
            'per_page'      => 50,
            'upload_max_mb' => 8,
            'upload_width'  => 1600,
            'db_name'       => 'evil', // should not be persisted
        ]));

        $this->assertSame(200, $res->status);
        $data = $this->jsonBody($res);
        $this->assertTrue($data['ok']);
        $this->assertSame('My Site', $data['settings']['app_name']);
        $this->assertSame('fr', $data['settings']['default_lang']);
        $this->assertSame(['en', 'fr', 'ar'], $data['settings']['langs']);
        $this->assertSame(['ar'], $data['settings']['rtl']);
        $this->assertFalse($data['settings']['debug']);
        $this->assertSame(15, $data['settings']['backups']);
        $this->assertSame(50, $data['settings']['per_page']);
        $this->assertSame(8 * 1024 * 1024, $data['settings']['upload_max']);
        $this->assertSame(1600, $data['settings']['upload_width']);

        $saved = AppConfig::read();
        $this->assertSame('My Site', $saved['app_name']);
        $this->assertArrayNotHasKey('db_name', $saved);
        $this->assertArrayNotHasKey('session_name', $saved);
    }

    public function testSaveRejectsInvalidDefaultLang(): void
    {
        $controller = new SettingsController();
        try {
            $controller->save(new Request('POST', '/admin/api/settings/save', [], [
                'app_name' => 'Novel',
                'langs' => 'en, fr',
                'default_lang' => 'ar',
            ]));
            $this->fail('Expected 422');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
        }
    }

    public function testSaveRejectsInvalidLangCode(): void
    {
        $controller = new SettingsController();
        try {
            $controller->save(new Request('POST', '/admin/api/settings/save', [], [
                'app_name' => 'Novel',
                'langs' => 'en, bad code!',
                'default_lang' => 'en',
            ]));
            $this->fail('Expected 422');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
            $this->assertStringContainsString('language', strtolower($e->getMessage()));
        }
    }

    public function testAppConfigMergePreservesExistingKeys(): void
    {
        AppConfig::write(['db_name' => 'novel', 'custom' => 'keep']);
        AppConfig::merge(['app_name' => 'Changed']);
        $data = AppConfig::read();
        $this->assertSame('novel', $data['db_name']);
        $this->assertSame('keep', $data['custom']);
        $this->assertSame('Changed', $data['app_name']);
    }
}
