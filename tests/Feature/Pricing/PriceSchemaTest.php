<?php

namespace Tests\Feature\Pricing;

use App\Models\PriceList;
use App\Models\Product;
use App\Models\VariantPrice;
use App\Services\Pricing\VariantPriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function variant(float $sale = 100)
    {
        return Product::create(['name' => 'P'])->variants()->create(['sale_price' => $sale, 'stock' => 0, 'cost_price' => 0]);
    }

    public function test_seeded_lists(): void
    {
        $this->assertSame('retail', PriceList::default()->code);
        $this->assertTrue(PriceList::where('code', 'wholesale')->exists());
    }

    public function test_migration_backfills_every_variant_incl_zero_and_down_works(): void
    {
        $a = $this->variant(55);
        $b = $this->variant(0);
        $m = require database_path('migrations/2026_10_20_100001_create_price_lists.php');
        $m->down();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('variant_prices'));
        $m->up();
        $this->assertEquals(55, VariantPrice::where('product_variant_id', $a->id)->value('price'));
        $this->assertEquals(0, VariantPrice::where('product_variant_id', $b->id)->value('price'));
        $this->assertEquals(55, $a->fresh()->sale_price);
    }

    public function test_sale_price_writes_mirror_to_retail_row(): void
    {
        $v = $this->variant(100);
        $this->assertEquals(100, VariantPrice::where('product_variant_id', $v->id)->value('price'));
        $v->update(['sale_price' => 120]);
        $this->assertEquals(120, VariantPrice::where('product_variant_id', $v->id)->value('price'));
        $this->assertSame(1, VariantPrice::where('product_variant_id', $v->id)->count());
    }

    public function test_service_mirrors_back_to_sale_price_only_for_retail_tier_one(): void
    {
        $v = $this->variant(100);
        $svc = new VariantPriceService;
        $svc->setPrice($v, 90, null, 10);
        $this->assertEquals(100, $v->fresh()->sale_price);
        $svc->setPrice($v, 95);
        $this->assertEquals(95, $v->fresh()->sale_price);
        $svc->setPrice($v, 80, PriceList::where('code', 'wholesale')->first());
        $this->assertEquals(95, $v->fresh()->sale_price);
    }
}
