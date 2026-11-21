<?php
namespace Novel\Tests;

use Novel\Core\Validator;
use PHPUnit\Framework\TestCase;

class ValidatorTest extends TestCase
{
    public function testRulesExist(): void
    {
        $this->assertArrayHasKey('data-title', Validator::rules());
        $this->assertArrayHasKey('data-text', Validator::rules());
        $this->assertArrayHasKey('data-img', Validator::rules());
        $this->assertArrayHasKey('data-href', Validator::rules());
    }

    public function testAllowsDataTitleOnH1(): void
    {
        $this->assertTrue(Validator::allows('data-title', 'h1'));
    }

    public function testAllowsDataTextOnDiv(): void
    {
        $this->assertTrue(Validator::allows('data-text', 'div'));
        $this->assertTrue(Validator::allows('data-text', 'p'));
    }

    public function testDisallowDataTextOnH1(): void
    {
        $this->assertFalse(Validator::allows('data-text', 'h1'));
    }

    public function testDisallowDataImgOnDiv(): void
    {
        $this->assertFalse(Validator::allows('data-img', 'div'));
    }
}