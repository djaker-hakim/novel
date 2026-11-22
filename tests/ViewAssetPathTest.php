<?php
namespace Novel\Tests;

use PHPUnit\Framework\TestCase;

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__));
}
if (!defined('PUBLIC_DIR')) {
    define('PUBLIC_DIR', ROOT . '/public');
}

class ViewAssetPathTest extends TestCase
{
    public function testBuildsPathAndUrl(): void
    {
        $asset = view_asset_path('home', 'css');
        $this->assertSame(PUBLIC_DIR . '/assets/views/home.css', $asset['path']);
        $this->assertStringEndsWith('/assets/views/home.css', $asset['url']);
        $this->assertIsBool($asset['exists']);
    }

    public function testRejectsBadNamesAndTypes(): void
    {
        foreach (['../etc', 'a...b', 'a b', 'a.js', '/abs', 'shop//item', ''] as $name) {
            try {
                view_asset_path($name, 'css');
                $this->fail('Expected bad name to be rejected: ' . $name);
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(\InvalidArgumentException::class);
        view_asset_path('home', 'php');
    }

    public function testNestedNameCreatesFolderAndReportsExistence(): void
    {
        $name = 'test-' . bin2hex(random_bytes(3)) . '/widget';
        $css = view_asset_path($name, 'css');
        $this->assertDirectoryExists(dirname($css['path']));
        $this->assertFalse($css['exists']);

        file_put_contents($css['path'], 'body{}');
        $this->assertTrue(view_asset_path($name, 'css')['exists']);

        @unlink($css['path']);
        @rmdir(dirname($css['path']));
    }
}
