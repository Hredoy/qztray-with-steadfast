<?php

namespace Tests\Unit\Erp;

use App\Support\Erp\VariantNameParser;
use PHPUnit\Framework\TestCase;

class VariantNameParserTest extends TestCase
{
    public function test_single_key_value(): void
    {
        $this->assertSame(['Color number' => '06'], VariantNameParser::parse('Color number: 06'));
    }

    public function test_multiple_key_values(): void
    {
        $this->assertSame(
            ['Net content' => '10g', 'Color classification' => '02 # Natural color'],
            VariantNameParser::parse('Net content: 10g Color classification: 02 # Natural color')
        );
    }

    public function test_numbered_style(): void
    {
        $this->assertSame(['Style' => '6#Autumn has arrived'], VariantNameParser::parse('6#Autumn has arrived'));
    }

    public function test_other_text_becomes_variant(): void
    {
        $this->assertSame(['Variant' => 'Red / XL'], VariantNameParser::parse('Red / XL'));
    }

    public function test_null_and_empty_have_no_options(): void
    {
        $this->assertSame([], VariantNameParser::parse(null));
        $this->assertSame([], VariantNameParser::parse('  '));
        $this->assertSame([], VariantNameParser::parse('NULL'));
        $this->assertSame([], VariantNameParser::parse(' null '));
    }
}
