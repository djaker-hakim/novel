<?php
namespace Novel\Tests;

use Novel\Controllers\ViewEditorController;
use Novel\Core\HttpException;
use Novel\Core\ViewScanner;
use PHPUnit\Framework\TestCase;

class LinkRewriteTest extends TestCase
{
    public function testRewritesTextAndHref(): void
    {
        $source = '<a class="btn" href="<?= e(url(__(\'/contact\'))) ?>" data-href="/contact">Get started</a>';
        $field = ViewScanner::fields($source)[0];

        $out = ViewEditorController::rewriteLink($source, (string) $field['cpos'], 'Contact us', '/support');

        $this->assertStringContainsString('href="/support"', $out);
        $this->assertStringContainsString('>Contact us</a>', $out);
        $this->assertStringNotContainsString('<?= e(url', $out);
    }

    public function testEscapesTextAndHref(): void
    {
        $source = '<a href="/old" data-href="/old">Old</a>';
        $field = ViewScanner::fields($source)[0];

        $out = ViewEditorController::rewriteLink($source, (string) $field['cpos'], 'A & B', '/x?a=1&b=2');

        $this->assertStringContainsString('>A &amp; B</a>', $out);
        $this->assertStringContainsString('href="/x?a=1&amp;b=2"', $out);
    }

    public function testKeepsDollarSignsLiteral(): void
    {
        $source = '<a href="/old" data-href="/old">Old</a>';
        $field = ViewScanner::fields($source)[0];

        $out = ViewEditorController::rewriteLink($source, (string) $field['cpos'], 'New', '/search?q=$1');

        $this->assertStringContainsString('href="/search?q=$1"', $out);
    }

    public function testRejectsUnknownLink(): void
    {
        $this->expectException(HttpException::class);
        ViewEditorController::rewriteLink('<a href="/old" data-href="/old">Old</a>', '99999', 'New', '/new');
    }
}
