<?php

namespace Tests\Feature\Mobile;

use App\Models\ApiToken;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OpeningStockTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_adds_product_with_opening_stock_as_adjustment_and_no_cost(): void
    {
        $u = User::factory()->create();
        ApiToken::create(['user_id' => $u->id, 'name' => 't', 'token_hash' => hash('sha256', 'tok')]);

        $this->withToken('tok')->postJson('/api/mobile/products', ['name' => 'Cap', 'sale_price' => 250, 'opening_stock' => 12])->assertCreated();

        $v = ProductVariant::whereHas('product', fn ($q) => $q->where('name', 'Cap'))->firstOrFail();
        $this->assertSame(12, (int) DB::table('stock_levels')->where('product_variant_id', $v->id)->sum('on_hand'));
        $m = DB::table('stock_movements')->where('product_variant_id', $v->id)->first();
        $this->assertSame('adjust', $m->type);
        $this->assertSame('Opening stock on product add', $m->reason);
        $this->assertEquals(0, $v->cost_price);
    }

    public function test_web_add_without_cost_and_zero_stock_records_no_movement(): void
    {
        $this->actingAs($this->superAdmin())->post('/products', ['name' => 'Belt', 'sale_price' => 100, 'type' => 'simple'])->assertRedirect();
        $p = Product::where('name', 'Belt')->firstOrFail();
        $this->assertSame(0, DB::table('stock_movements')->where('product_variant_id', $p->variants->first()->id)->count());

        $this->actingAs($this->superAdmin())->post('/products', ['name' => 'Scarf', 'sale_price' => 100, 'type' => 'simple', 'opening_stock' => 7])->assertRedirect();
        $v = Product::where('name', 'Scarf')->firstOrFail()->variants->first();
        $this->assertSame('adjust', DB::table('stock_movements')->where('product_variant_id', $v->id)->value('type'));
        $this->assertSame(7, (int) DB::table('stock_levels')->where('product_variant_id', $v->id)->sum('on_hand'));
    }

    public function test_variable_product_opening_stock_is_per_variant_on_web_and_app(): void
    {
        $this->actingAs($this->superAdmin())->post('/products', [
            'name' => 'Shirt', 'type' => 'variable', 'sale_price' => 500,
            'options' => [['name' => 'Size', 'values' => ['S', 'M']]],
            'variants' => [['option_values' => ['Size' => 'S'], 'opening_stock' => 3], ['option_values' => ['Size' => 'M']]],
        ])->assertRedirect();
        $stock = fn ($name, $size) => (int) DB::table('stock_levels')->whereIn('product_variant_id', ProductVariant::whereHas('product', fn ($q) => $q->where('name', $name))->where('variant_name', $size)->pluck('id'))->sum('on_hand');
        $this->assertSame(3, $stock('Shirt', 'S'));
        $this->assertSame(0, $stock('Shirt', 'M'));

        $u = User::factory()->create();
        ApiToken::create(['user_id' => $u->id, 'name' => 't', 'token_hash' => hash('sha256', 'tok2')]);
        $this->withToken('tok2')->postJson('/api/mobile/products', ['name' => 'Mug', 'sale_price' => 90, 'option_name' => 'Color', 'variants' => [['value' => 'Red', 'opening_stock' => 5], ['value' => 'Blue', 'opening_stock' => 2]]])->assertCreated();
        $this->assertSame(5, $stock('Mug', 'Red'));
        $this->assertSame(2, $stock('Mug', 'Blue'));
    }
}
