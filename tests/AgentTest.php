<?php
namespace Novel\Tests;

require_once __DIR__ . '/PageEnv.php';

use Novel\Controllers\SettingsController;
use Novel\Core\Agent\Secrets;
use Novel\Core\Agent\ToolRegistry;
use Novel\Core\HttpException;
use Novel\Core\Request;
use PHPUnit\Framework\TestCase;

class AgentTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PageEnv::boot();
    }

    protected function setUp(): void
    {
        PageEnv::reset();
        @unlink(\Novel\Core\AppConfig::path());
        @unlink(Secrets::path());
        $GLOBALS['config'] = array_merge($GLOBALS['config'] ?? [], [
            'app_name' => 'Novel',
            'default_lang' => 'en',
            'langs' => ['en', 'fr'],
            'rtl' => [],
            'debug' => false,
            'backups' => 10,
            'agent_enabled' => false,
            'agent_api_base' => 'https://api.openai.com/v1',
            'agent_model' => '',
            'agent_max_steps' => 8,
            'agent_timeout' => 60,
        ]);
    }

    private function jsonBody(\Novel\Core\Response $res): array
    {
        $data = json_decode($res->body, true);
        $this->assertIsArray($data);
        return $data;
    }

    public function testToolRegistryExposesOnlyAllowedTools(): void
    {
        $registry = new ToolRegistry();
        $names = array_map(fn($d) => $d['function']['name'] ?? '', $registry->definitions());
        sort($names);
        $this->assertSame([
            'create_page',
            'list_media',
            'list_site',
            'read_page_script',
            'read_view',
            'read_view_asset',
            'set_translation',
            'sync_translations',
            'update_page',
            'write_page_script',
            'write_view',
            'write_view_asset',
        ], $names);
    }

    public function testWriteViewRejectsInvalidDataAttribute(): void
    {
        $registry = new ToolRegistry();
        try {
            $registry->call('write_view', [
                'name' => 'home',
                'source' => '<div data-img="Hero"><?= e(__("Hero")) ?></div>',
            ]);
            $this->fail('Expected validation failure');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
        }
    }

    public function testWritePageScriptRejectsUnsafePath(): void
    {
        $registry = new ToolRegistry();
        try {
            $registry->call('write_page_script', [
                'handler' => '../evil.php',
                'source' => "<?php\nreturn [];\n",
            ]);
            $this->fail('Expected path failure');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
        }
    }

    public function testSettingsSaveStoresApiKeyInSecretsAndMasksResponse(): void
    {
        $controller = new SettingsController();
        $res = $controller->save(new Request('POST', '/admin/api/settings/save', [], [
            'app_name' => 'Novel',
            'default_lang' => 'en',
            'langs' => 'en, fr',
            'rtl' => '',
            'debug' => false,
            'backups' => 10,
            'per_page' => 25,
            'upload_max_mb' => 5,
            'upload_width' => 2000,
            'agent_enabled' => true,
            'agent_api_base' => 'https://api.openai.com/v1',
            'agent_model' => 'gpt-test',
            'agent_api_key' => 'sk-secret-test',
            'agent_max_steps' => 8,
            'agent_timeout' => 60,
        ]));

        $data = $this->jsonBody($res);
        $this->assertTrue($data['ok']);
        $this->assertTrue($data['settings']['agent_api_key_configured']);
        $this->assertArrayNotHasKey('agent_api_key', $data['settings']);
        $this->assertSame('sk-secret-test', Secrets::get('agent_api_key'));
        $app = \Novel\Core\AppConfig::read();
        $this->assertArrayNotHasKey('agent_api_key', $app);
        $this->assertSame('gpt-test', $app['agent_model']);
    }
}
