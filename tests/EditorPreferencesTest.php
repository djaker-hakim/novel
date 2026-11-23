<?php
namespace Novel\Tests;

use Novel\Core\EditorPreferences;
use PHPUnit\Framework\TestCase;

class EditorPreferencesTest extends TestCase
{
    protected function setUp(): void
    {
        unset($_SESSION['editor_prefs']);
    }

    protected function tearDown(): void
    {
        unset($_SESSION['editor_prefs']);
    }

    public function testCleansViewPreferences(): void
    {
        $prefs = EditorPreferences::clean('views', [
            'view'  => '../secret',
            'width' => '120',
            'rtl'   => 'true',
            'panel' => 1,
        ], ['home', 'about']);

        $this->assertNull($prefs['view']);
        $this->assertSame(320, $prefs['width']);
        $this->assertTrue($prefs['rtl']);
        $this->assertTrue($prefs['panel']);
    }

    public function testKeepsValidViewAndCodeTab(): void
    {
        $views = EditorPreferences::clean('views', [
            'view' => 'about', 'width' => 'full', 'rtl' => false, 'panel' => false,
        ], ['home', 'about']);
        $code = EditorPreferences::clean('code', [
            'view' => 'home', 'tab' => 'css',
        ], ['home', 'about']);

        $this->assertSame('about', $views['view']);
        $this->assertSame('full', $views['width']);
        $this->assertSame('home', $code['view']);
        $this->assertSame('css', $code['tab']);
        $this->assertSame('php', EditorPreferences::clean('code', ['tab' => 'evil'])['tab']);
    }

    public function testSaveMergesPartialsAndKeepsBothEditors(): void
    {
        EditorPreferences::save('views', ['view' => 'about', 'width' => 768], ['home', 'about']);
        EditorPreferences::save('views', ['rtl' => true], ['home', 'about']);
        EditorPreferences::save('code', ['view' => 'home', 'tab' => 'js'], ['home', 'about']);

        $all = EditorPreferences::all();
        $this->assertSame('about', $all['views']['view']);
        $this->assertSame(768, $all['views']['width']);
        $this->assertTrue($all['views']['rtl']);
        $this->assertSame('home', $all['code']['view']);
        $this->assertSame('js', $all['code']['tab']);
    }
}
