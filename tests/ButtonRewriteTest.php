<?php
namespace Novel\Tests;

use Novel\Controllers\ViewEditorController;
use Novel\Core\HttpException;
use Novel\Core\ViewScanner;
use PHPUnit\Framework\TestCase;

class ButtonRewriteTest extends TestCase
{
    public function testRewritesInnerText(): void
    {
        $source = '<button data-btn="btn">Click</button>';
        $field = ViewScanner::fields($source)[0];
        $out = ViewEditorController::rewriteButton($source, (string) $field['cpos'], 'Save');
        $this->assertSame('<button data-btn="btn">Save</button>', $out);
    }

    public function testEscapesHtml(): void
    {
        $source = '<button data-btn="btn">Click</button>';
        $field = ViewScanner::fields($source)[0];
        $out = ViewEditorController::rewriteButton($source, (string) $field['cpos'], '<b>Save</b> & go');
        $this->assertStringContainsString('&lt;b&gt;Save&lt;/b&gt; &amp; go', $out);
    }

    public function testRejectsUnknownButton(): void
    {
        $this->expectException(HttpException::class);
        ViewEditorController::rewriteButton('<button data-btn="btn">Click</button>', '99999', 'Save');
    }
}