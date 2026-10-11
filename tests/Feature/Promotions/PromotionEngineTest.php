<?php

namespace Tests\Feature\Promotions;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Services\Promotions\PromotionEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromotionEngineTest extends TestCase
{
    use RefreshDatabase;

    private function variant(string $name, array $product = []): ProductVariant
    {
        return ProductVariant::create(['product_id' => Product::create(['name' => $name] + $product)->id, 'sku' => $name.uniqid(), 'sale_price' => 100, 'stock' => 0]);
    }

    private function promo(array $a, array $targets = []): Promotion
    {
        $p = Promotion::create($a + ['name' => 'P'.uniqid()]);
        $targets && $p->syncTargets($targets);

        return $p;
    }

    private function engine(array $lines, array $opts = []): array
    {
        return app(PromotionEngine::class)->apply(array_map(fn ($l) => ['variant_id' => $l[0]->id, 'qty' => $l[1], 'unit_price' => $l[2] ?? 100] + (isset($l[3]) ? ['discount' => $l[3]] : []), $lines), $opts);
    }

    public function test_percent_on_everything(): void
    {
        $a = $this->variant('A');
        $b = $this->variant('B');
        $this->promo(['value' => 10]);

        $r = $this->engine([[$a, 2, 100], [$b, 1, 50]]);

        $this->assertEquals([20, 5], [$r['lines'][0]['discount'], $r['lines'][1]['discount']]);
        $this->assertEquals(25, $r['applied'][0]['amount']);
    }

    public function test_fixed_is_per_unit_and_never_exceeds_the_line(): void
    {
        $a = $this->variant('A');
        $this->promo(['value_type' => 'fixed', 'value' => 30]);

        $this->assertEquals(90, $this->engine([[$a, 3, 100]])['lines'][0]['discount']);
        $this->assertEquals(20, $this->engine([[$a, 1, 20]])['lines'][0]['discount']); // capped at the line
    }

    public function test_scopes_product_category_brand(): void
    {
        $cat = Category::create(['name' => 'Tees']);
        $brand = Brand::create(['name' => 'Acme']);
        $in = $this->variant('In', ['category_id' => $cat->id, 'brand_id' => $brand->id]);
        $out = $this->variant('Out');
        $this->promo(['value' => 10, 'scope' => 'product'], ['product' => [$in->product_id]]);
        $this->promo(['value' => 20, 'scope' => 'category'], ['category' => [$cat->id]]);
        $this->promo(['value' => 5, 'scope' => 'brand'], ['brand' => [$brand->id]]);

        $r = $this->engine([[$in, 1, 100], [$out, 1, 100]]);

        $this->assertEquals(31.6, $r['lines'][0]['discount']); // 10% of 100, 20% of 90, 5% of 72, applied in order
        $this->assertCount(3, $r['lines'][0]['applied']);
        $this->assertEquals(0, $r['lines'][1]['discount']);
    }

    public function test_schedule_and_disabled(): void
    {
        $a = $this->variant('A');
        $this->promo(['value' => 10, 'starts_at' => now()->addDay()]);
        $this->promo(['value' => 10, 'ends_at' => now()->subDay()]);
        $this->promo(['value' => 10, 'active' => false]);
        $live = $this->promo(['value' => 5, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);

        $r = $this->engine([[$a, 1, 100]]);

        $this->assertEquals(5, $r['lines'][0]['discount']);
        $this->assertSame([$live->id], array_column($r['applied'], 'promotion_id'));
        $this->assertSame('active', $live->status());
    }

    public function test_usage_limits_total_and_per_customer(): void
    {
        $a = $this->variant('A');
        $c = Customer::create(['name' => 'C', 'phone' => '01711111111']);
        $other = Customer::create(['name' => 'D', 'phone' => '01722222222']);
        $total = $this->promo(['value' => 10, 'usage_limit' => 1]);
        $per = $this->promo(['value' => 5, 'per_customer_limit' => 1]);
        PromotionRedemption::create(['promotion_id' => $per->id, 'customer_id' => $c->id, 'amount' => 5]);

        $this->assertEquals(10, $this->engine([[$a, 1]], ['customer' => $c])['lines'][0]['discount']);      // per-customer promotion used up for this customer
        $this->assertEquals(14.5, $this->engine([[$a, 1]], ['customer' => $other])['lines'][0]['discount']); // 10%, then 5% of 90
        $this->assertEquals(10, $this->engine([[$a, 1]])['lines'][0]['discount']);                           // no customer: per-customer limits cannot be checked

        PromotionRedemption::create(['promotion_id' => $total->id, 'amount' => 10]);
        $this->assertSame('exhausted', $total->fresh()->status());
        $this->assertEquals(5, $this->engine([[$a, 1]], ['customer' => $other])['lines'][0]['discount']);
    }

    public function test_min_qty_and_min_order_amount_on_a_line_promotion(): void
    {
        $a = $this->variant('A');
        $this->promo(['value' => 10, 'min_qty' => 3]);
        $this->promo(['value' => 5, 'min_order_amount' => 500]);

        $this->assertEquals(0, $this->engine([[$a, 2, 100]])['lines'][0]['discount']);
        $this->assertEquals(30, $this->engine([[$a, 3, 100]])['lines'][0]['discount']);  // 10% only: subtotal 300 < 500
        $this->assertEquals(60 + 0.05 * 540, $this->engine([[$a, 6, 100]])['lines'][0]['discount']); // 10% then 5% of the rest
    }

    public function test_percent_applies_to_what_is_left_after_manual_discount(): void
    {
        $a = $this->variant('A');
        $this->promo(['value' => 10]);

        $this->assertEquals(8, $this->engine([[$a, 1, 100, 20]])['lines'][0]['discount']); // 10% of 80
    }

    public function test_max_discount_caps_the_promotion_across_lines(): void
    {
        $a = $this->variant('A');
        $b = $this->variant('B');
        $this->promo(['value' => 50, 'max_discount' => 60]);

        $r = $this->engine([[$a, 1, 100], [$b, 1, 100]]);

        $this->assertEquals([50, 10], [$r['lines'][0]['discount'], $r['lines'][1]['discount']]);
    }

    public function test_priority_decides_order_and_non_stackable_applies_alone(): void
    {
        $a = $this->variant('A');
        $this->promo(['value' => 10, 'priority' => 10, 'stackable' => true]);
        $this->promo(['value' => 50, 'priority' => 20, 'stackable' => false]);   // skips a line that is already discounted
        $this->promo(['value' => 5, 'priority' => 30]);

        $r = $this->engine([[$a, 1, 100]]);

        $this->assertEquals(14.5, $r['lines'][0]['discount']); // 10, then (50% skipped), then 5% of 90

        $solo = $this->variant('Solo');
        Promotion::query()->delete();
        $this->promo(['value' => 50, 'priority' => 1, 'stackable' => false]);
        $this->promo(['value' => 10, 'priority' => 2]);
        $this->assertEquals(50, $this->engine([[$solo, 1, 100]])['lines'][0]['discount']); // the lock keeps later promotions off
    }

    public function test_buy_x_get_y_makes_the_cheapest_units_free(): void
    {
        $a = $this->variant('A');
        $b = $this->variant('B');
        $this->promo(['kind' => 'bxgy', 'buy_qty' => 2, 'get_qty' => 1, 'value' => 100]);

        $r = $this->engine([[$a, 2, 100], [$b, 1, 40]]); // 3 units: the 40 one is free

        $this->assertEquals([0, 40], [$r['lines'][0]['discount'], $r['lines'][1]['discount']]);
        $this->assertEquals(0, $this->engine([[$a, 2, 100]])['lines'][0]['discount']);   // 2 units: not enough
        $this->assertEquals(200, $this->engine([[$a, 6, 100]])['lines'][0]['discount']); // 6 units: two free
    }

    public function test_buy_x_get_y_partial_percent_and_scope(): void
    {
        $in = $this->variant('In');
        $out = $this->variant('Out');
        $this->promo(['kind' => 'bxgy', 'buy_qty' => 1, 'get_qty' => 1, 'value' => 50, 'scope' => 'product'], ['product' => [$in->product_id]]);

        $r = $this->engine([[$in, 2, 100], [$out, 2, 100]]);

        $this->assertEquals([50, 0], [$r['lines'][0]['discount'], $r['lines'][1]['discount']]);
    }

    public function test_order_discount_needs_the_minimum_and_uses_the_post_line_subtotal(): void
    {
        $a = $this->variant('A');
        $this->promo(['kind' => 'order', 'value' => 10, 'min_order_amount' => 450]);
        $this->promo(['value' => 10, 'priority' => 1]); // line promo runs first: 500 -> 450

        $r = $this->engine([[$a, 5, 100]]);

        $this->assertEquals(50, $r['lines'][0]['discount']);
        $this->assertEquals(45, $r['order_discount']);
        $this->assertEquals(0, $this->engine([[$a, 1, 100]])['order_discount']);
    }

    public function test_fixed_order_discount_and_non_stackable_order_promotion_needs_a_clean_order(): void
    {
        $a = $this->variant('A');
        $this->promo(['kind' => 'order', 'value_type' => 'fixed', 'value' => 75, 'stackable' => false]);

        $this->assertEquals(75, $this->engine([[$a, 2, 100]])['order_discount']);

        $this->promo(['value' => 10]); // now a line promotion applies, so the non-stackable order promotion stands down
        $this->assertEquals(0, $this->engine([[$a, 2, 100]])['order_discount']);
    }

    public function test_free_delivery_uses_the_discounted_subtotal(): void
    {
        $a = $this->variant('A');
        $this->promo(['kind' => 'free_delivery', 'min_order_amount' => 200]);

        $this->assertTrue($this->engine([[$a, 2, 100]], ['delivery_charge' => 60])['free_delivery']);
        $this->assertFalse($this->engine([[$a, 1, 100]], ['delivery_charge' => 60])['free_delivery']);
        $this->assertFalse($this->engine([[$a, 2, 100]], ['delivery_charge' => 0])['free_delivery']); // nothing to waive
        $this->promo(['value' => 20]); // 200 -> 160: below the minimum
        $this->assertFalse($this->engine([[$a, 2, 100]], ['delivery_charge' => 60])['free_delivery']);
    }

    public function test_coupon_only_applies_when_entered_and_reports_why_not(): void
    {
        $a = $this->variant('A');
        $this->promo(['value' => 20, 'code' => 'SAVE20']);
        $this->promo(['value' => 10, 'code' => 'OLD', 'ends_at' => now()->subDay()]);

        $this->assertEquals(0, $this->engine([[$a, 1, 100]])['lines'][0]['discount']);

        $r = $this->engine([[$a, 1, 100]], ['coupons' => ['save20 ', 'OLD', 'nope']]);

        $this->assertEquals(20, $r['lines'][0]['discount']);
        $byCode = collect($r['coupons'])->keyBy('code');
        $this->assertTrue($byCode['SAVE20']['valid']);
        $this->assertSame('expired', $byCode['OLD']['reason']);
        $this->assertSame('unknown', $byCode['NOPE']['reason']);
    }

    public function test_coupon_that_matches_nothing_is_reported_as_not_applicable(): void
    {
        $in = $this->variant('In');
        $out = $this->variant('Out');
        $this->promo(['value' => 20, 'code' => 'ONLYIN', 'scope' => 'product'], ['product' => [$in->product_id]]);

        $r = $this->engine([[$out, 1, 100]], ['coupons' => ['ONLYIN']]);

        $this->assertFalse($r['coupons'][0]['valid']);
        $this->assertSame('not_applicable', $r['coupons'][0]['reason']);
    }
}
