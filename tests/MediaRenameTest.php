<?php
namespace Novel\Tests;

require_once __DIR__ . '/PageEnv.php';

use Novel\Controllers\MediaController;
use Novel\Core\HttpException;
use Novel\Core\Media;
use Novel\Core\Request;
use PHPUnit\Framework\TestCase;

class MediaRenameTest extends TestCase
{
    /** @var list<string> */
    private array $created = [];

    public static function setUpBeforeClass(): void
    {
        PageEnv::boot();
    }

    protected function setUp(): void
    {
        PageEnv::reset();
        $this->created = [];
    }

    protected function tearDown(): void
    {
        foreach ($this->created as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    private function makeImage(string $name): string
    {
        $dir = PUBLIC_DIR . '/media';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $path = $dir . '/' . $name;
        $img = imagecreatetruecolor(1, 1);
        imagepng($img, $path);
        imagedestroy($img);
        $this->created[] = $path;
        return $path;
    }

    public function testRenameChangesFileAndReturnsItem(): void
    {
        $old = 'test-rename-' . bin2hex(random_bytes(3)) . '.png';
        $newBase = 'test-renamed-' . bin2hex(random_bytes(3));
        $this->makeImage($old);

        $item = Media::rename($old, $newBase);

        $this->assertSame($newBase . '.png', $item['name']);
        $this->assertSame('media/' . $newBase . '.png', $item['path']);
        $this->assertFileDoesNotExist(PUBLIC_DIR . '/media/' . $old);
        $this->assertFileExists(PUBLIC_DIR . '/media/' . $newBase . '.png');
        $this->created[] = PUBLIC_DIR . '/media/' . $newBase . '.png';
    }

    public function testRenameRejectsExtensionChangeAndCollision(): void
    {
        $a = 'test-rename-a-' . bin2hex(random_bytes(3)) . '.png';
        $b = 'test-rename-b-' . bin2hex(random_bytes(3)) . '.png';
        $this->makeImage($a);
        $this->makeImage($b);

        try {
            Media::rename($a, 'other.jpg');
            $this->fail('Expected extension change to fail');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
        }

        try {
            Media::rename($a, $b);
            $this->fail('Expected collision to fail');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
        }
    }

    public function testControllerRenameEndpoint(): void
    {
        $old = 'test-rename-ctl-' . bin2hex(random_bytes(3)) . '.png';
        $newBase = 'test-renamed-ctl-' . bin2hex(random_bytes(3));
        $this->makeImage($old);

        $controller = new MediaController();
        $res = $controller->rename(new Request('POST', '/admin/api/media/rename', [], [
            'name' => $old,
            'new_name' => $newBase,
        ]));

        $this->assertSame(200, $res->status);
        $data = json_decode($res->body, true);
        $this->assertIsArray($data);
        $this->assertTrue($data['ok']);
        $this->assertSame($old, $data['old_name']);
        $this->assertSame($newBase . '.png', $data['item']['name']);
        $this->created[] = PUBLIC_DIR . '/media/' . $newBase . '.png';
    }
}
