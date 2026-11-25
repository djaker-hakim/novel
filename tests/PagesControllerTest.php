<?php
namespace Novel\Tests;

require_once __DIR__ . '/PageEnv.php';

use Novel\Controllers\PagesController;
use Novel\Core\HttpException;
use Novel\Core\PageStore;
use Novel\Core\Request;
use PHPUnit\Framework\TestCase;

class PagesControllerTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PageEnv::boot();
    }

    protected function setUp(): void
    {
        PageEnv::reset();
    }

    private function jsonBody(\Novel\Core\Response $res): array
    {
        $data = json_decode($res->body, true);
        $this->assertIsArray($data);
        return $data;
    }

    public function testSaveCreatesPageViewAndHandler(): void
    {
        $controller = new PagesController();
        $res = $controller->save(new Request('POST', '/admin/api/pages/save', [], [
            'title' => 'Pricing',
            'slug' => 'pricing',
        ]));

        $this->assertSame(200, $res->status);
        $data = $this->jsonBody($res);
        $this->assertTrue($data['ok']);
        $this->assertSame('/{lang}/pricing', $data['page']['route']);
        $this->assertSame('pricing', $data['page']['view']);
        $this->assertSame('pricing.php', $data['page']['handler']);
        $this->assertTrue($data['page']['view_exists']);

        $this->assertFileExists(VIEWS . '/pricing.php');
        $this->assertFileExists(PAGE_SCRIPTS_DIR . '/pricing.php');
    }

    public function testListAndShow(): void
    {
        $controller = new PagesController();
        $controller->save(new Request('POST', '/admin/api/pages/save', [], ['title' => 'Pricing', 'slug' => 'pricing']));
        $controller->save(new Request('POST', '/admin/api/pages/save', [], ['title' => 'About Team', 'slug' => 'about-team', 'route' => '/{lang}/about-team']));

        $list = $this->jsonBody($controller->list(new Request('GET', '/admin/api/pages')));
        $this->assertCount(2, $list['pages']);

        $id = $list[0]['id'] ?? $list['pages'][0]['id'];
        $show = $this->jsonBody($controller->show(new Request('GET', '/admin/api/pages/show', ['id' => $id])));
        $this->assertArrayHasKey('handler_code', $show['page']);
    }

    public function testSaveWithCustomCode(): void
    {
        $controller = new PagesController();
        $res = $controller->save(new Request('POST', '/admin/api/pages/save', [], [
            'title' => 'Pricing',
            'slug' => 'pricing',
            'view_code' => "<?php layout('layouts/main') ?>\n<h1>Custom</h1>",
            'handler_code' => "<?php\nreturn ['custom' => true];",
        ]));
        $data = $this->jsonBody($res);
        $this->assertTrue($data['ok']);
        $this->assertSame("<?php layout('layouts/main') ?>\n<h1>Custom</h1>", (string) file_get_contents(VIEWS . '/pricing.php'));
        $this->assertSame("<?php\nreturn ['custom' => true];", (string) file_get_contents(PAGE_SCRIPTS_DIR . '/pricing.php'));
    }

    public function testDeleteWithoutFilesKeepsFiles(): void
    {
        $controller = new PagesController();
        $save = $this->jsonBody($controller->save(new Request('POST', '/admin/api/pages/save', [], [
            'title' => 'Pricing', 'slug' => 'pricing',
        ])));
        $id = $save['page']['id'];
        $controller->delete(new Request('POST', '/admin/api/pages/delete', [], ['id' => $id]));
        $this->assertNull(PageStore::find($id));
        $this->assertFileExists(VIEWS . '/pricing.php');
        $this->assertFileExists(PAGE_SCRIPTS_DIR . '/pricing.php');
    }

    public function testDeleteWithFilesRemovesFiles(): void
    {
        $controller = new PagesController();
        $save = $this->jsonBody($controller->save(new Request('POST', '/admin/api/pages/save', [], [
            'title' => 'Pricing', 'slug' => 'pricing',
        ])));
        $id = $save['page']['id'];
        $controller->delete(new Request('POST', '/admin/api/pages/delete', [], ['id' => $id, 'delete_files' => true]));
        $this->assertFileDoesNotExist(VIEWS . '/pricing.php');
        $this->assertFileDoesNotExist(PAGE_SCRIPTS_DIR . '/pricing.php');
    }

    public function testShowAndDelete404ForMissingPage(): void
    {
        $controller = new PagesController();
        try { $controller->show(new Request('GET', '/admin/api/pages/show', ['id' => 'nope'])); $this->fail(); }
        catch (HttpException $e) { $this->assertSame(404, $e->status); }
        try { $controller->delete(new Request('POST', '/admin/api/pages/delete', [], ['id' => 'nope'])); $this->fail(); }
        catch (HttpException $e) { $this->assertSame(404, $e->status); }
    }

    public function testSaveInvalidReturns422(): void
    {
        $controller = new PagesController();
        try {
            $controller->save(new Request('POST', '/admin/api/pages/save', [], [
                'title' => 'Bad', 'slug' => 'bad', 'route' => '/{lang}/admin/nope',
            ]));
            $this->fail('Expected 422');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
        }
    }
}
