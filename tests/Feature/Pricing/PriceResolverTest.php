<?php

namespace Tests\Feature\Pricing;

use App\Exceptions\NoPriceDefined;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\PriceList;
use App\Models\Product;
use App\Services\PriceResolver;
use App\Services\Pricing\VariantPriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceResolverTest extends TestCase
{
    use RefreshDatabase;

    private $v;

    private PriceList $wholesale;

    private Customer $wholesaler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->v = Product::create(['name' => 'P'])->variants()->create(['sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
        $this->wholesale = PriceList::where('code', 'wholesale')->first();
        $g = CustomerGroup::create(['name' => 'W', 'price_list_id' => $this->wholesale->id]);
        $this->wholesaler = Customer::create(['name' => 'C', 'phone' => '01', 'customer_group_id' => $g->id]);
    }

    private function r(int $qty = 1, ?Customer $c = null): array
    {
        return app(PriceResolver::class)->resolve($this->v, $qty, $c);
    }

    public function test_retail_default_without_customer(): void
    {
        $r = $this->r();
        $this->assertEquals(100, $r['unit_price']);
        $this->assertSame('retail', $r['list']);
        $this->assertSame('default', $r['source']);
    }

    public function test_group_list_overrides_default(): void
    {
        (new VariantPriceService)->setPrice($this->v, 80, $this->wholesale, 1, 100);
        $r = $this->r(1, $this->wholesaler);
        $this->assertEquals(80, $r['unit_price']);
        $this->assertEquals(100, $r['compare_at']);
        $this->assertSame('wholesale', $r['list']);
        $this->assertSame('group', $r['source']);
        $this->assertEquals(100, $this->r()['unit_price']); // retail customers unaffected
    }

    public function test_quantity_tier_picks_highest_min_qty_not_above_qty(): void
    {
        $s = new VariantPriceService;
        $s->setPrice($this->v, 90, null, 10);
        $s->setPrice($this->v, 80, null, 50);
        $this->assertEquals(100, $this->r(9)['unit_price']);
        $this->assertEquals(90, $this->r(10)['unit_price']);
        $this->assertEquals(90, $this->r(49)['unit_price']);
        $this->assertEquals(80, $this->r(500)['unit_price']);
    }

    public function test_group_without_price_for_variant_falls_back_to_retail(): void
    {
        $r = $this->r(1, $this->wholesaler);
        $this->assertEquals(100, $r['unit_price']);
        $this->assertSame('default', $r['source']);
    }

    public function test_group_tier_not_reached_falls_back_to_retail(): void
    {
        (new VariantPriceService)->setPrice($this->v, 70, $this->wholesale, 20);
        $this->assertEquals(100, $this->r(5, $this->wholesaler)['unit_price']);
        $this->assertEquals(70, $this->r(20, $this->wholesaler)['unit_price']);
    }

    public function test_missing_price_throws(): void
    {
        \App\Models\VariantPrice::query()->delete();
        $this->expectException(NoPriceDefined::class);
        $this->r();
    }

    public function test_zero_price_is_defined(): void
    {
        $this->v->update(['sale_price' => 0]); // Day 29 cleans the 52 zero prices; resolver does not judge them
        $this->assertEquals(0, $this->r()['unit_price']);
    }
}
