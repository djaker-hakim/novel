<?php
namespace Novel\Tests;

use Novel\Core\Validator;
use PHPUnit\Framework\TestCase;

class ValidatorTest extends TestCase
{
    public function testRulesExist(): void
    {
        $this->assertArrayHasKey('data-text', Validator::rules());
        $this->assertArrayHasKey('data-rich', Validator::rules());
    }

    public function testAllowsDataTextOnH1(): void
    {
        $this->assertTrue(Validator::allows('data-text', 'h1'));
    }

    public function testDisallowDataImgOnDiv(): void
    {
        $this->assertFalse(Validator::allows('data-img', 'div'));
    }
}