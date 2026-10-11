<?php

namespace Tests\Feature\Sales;

use App\Models\Product;
use App\Services\Sales\SaleTotalsCalculator;
use App\Support\Erp\TaxSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaleTotalsResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolves_price_and_uses_tax_settings_with_explicit_override(): void
    {
        $v = Product::create(['name' => 'P'])->variants()->create(['sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
        TaxSettings::save(10, false);

        $r = app(SaleTotalsCalculator::class)->calculate(['lines' => [
            ['variant_id' => $v->id, 'qty' => 2],
            ['unit_price' => 50, 'qty' => 1, 'tax_rate' => 0],
        ]]);

        $this->assertSame('100.00', $r['lines'][0]['unit_price']);
        $this->assertSame('20.00', $r['lines'][0]['tax']);
        $this->assertSame('0.00', $r['lines'][1]['tax']);
        $this->assertSame('270.00', $r['grand_total']);
    }
}
