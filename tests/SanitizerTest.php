<?php
namespace Novel\Tests;

use Novel\Core\Sanitizer;
use PHPUnit\Framework\TestCase;

class SanitizerTest extends TestCase
{
    public function testPlainEscapesHtml(): void
    {
        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', Sanitizer::plain('<script>alert(1)</script>'));
    }

    public function testHtmlStripsDisallowedTags(): void
    {
        $out = Sanitizer::html('<p>ok</p><script>alert(1)</script>');
        $this->assertStringContainsString('<p>ok</p>', $out);
        $this->assertStringNotContainsString('script', $out);
    }

    public function testHasMarkup(): void
    {
        $this->assertTrue(Sanitizer::hasMarkup('<p>hi</p>'));
        $this->assertFalse(Sanitizer::hasMarkup('plain text'));
    }

    public function testEmptyRichBecomesEmpty(): void
    {
        $this->assertSame('', Sanitizer::html('<p><br></p>'));
    }
}