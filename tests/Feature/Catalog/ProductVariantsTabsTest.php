<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductVariantsTabsTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $over = []): array
    {
        return array_merge([
            'name' => 'Tee', 'type' => 'variable', 'status' => 'active', 'force_create' => true,
            'options' => [
                ['name' => 'Size', 'values' => ['S', 'M', 'L']],
                ['name' => 'Color', 'values' => ['Red', 'Blue']],
            ],
            'defaults' => ['sale_price' => 500, 'cost_price' => 300, 'reorder_level' => 2],
        ], $over);
    }

    public function test_create_size_by_color_generates_six_variants(): void
    {
        $this->actingAs(User::factory()->create())->post('/products', $this->payload())->assertRedirect();

        $p = Product::firstWhere('name', 'Tee');
        $this->assertSame(2, $p->options()->count());
        $this->assertCount(6, $p->variants);
        $v = $p->variants->firstWhere('variant_name', 'S / Red');
        $this->assertSame(['Size' => 'S', 'Color' => 'Red'], $v->option_values);
        $this->assertEquals(500, $v->sale_price);
        $this->assertSame(2, $v->reorder_level);
    }

    public function test_edit_preserves_ids_and_adds_new_combos(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->post('/products', $this->payload());
        $p = Product::firstWhere('name', 'Tee');
        $ids = $p->variants()->pluck('id', 'variant_name');

        $this->actingAs($u)->put("/products/{$p->id}", $this->payload([
            'options' => [
                ['name' => 'Size', 'values' => ['S', 'M', 'L', 'XL']],
                ['name' => 'Color', 'values' => ['Red', 'Blue']],
            ],
            'variants' => [['option_values' => ['Size' => 'S', 'Color' => 'Red'], 'sale_price' => 650, 'is_active' => true]],
        ]))->assertRedirect();

        $p->refresh();
        $this->assertCount(8, $p->variants);
        foreach ($ids as $name => $id) {
            $this->assertSame($name, ProductVariant::find($id)->variant_name);
        }
        $this->assertEquals(650, ProductVariant::find($ids['S / Red'])->sale_price);
    }

    public function test_removed_combo_is_deleted_unless_referenced(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->post('/products', $this->payload());
        $p = Product::firstWhere('name', 'Tee');
        $used = $p->variants()->where('variant_name', 'L / Red')->first();
        $unused = $p->variants()->where('variant_name', 'L / Blue')->first();
        StockMovement::create([
            'product_variant_id' => $used->id, 'warehouse_id' => Warehouse::default()->id,
            'type' => 'opening', 'qty' => 1, 'on_hand_after' => 1, 'reserved_after' => 0,
        ]);

        $this->actingAs($u)->put("/products/{$p->id}", $this->payload([
            'options' => [['name' => 'Size', 'values' => ['S', 'M']], ['name' => 'Color', 'values' => ['Red', 'Blue']]],
        ]))->assertRedirect();

        $this->assertNull(ProductVariant::find($unused->id));
        $this->assertNotNull(ProductVariant::find($used->id));
        $this->assertFalse((bool) $used->fresh()->is_active);
        $this->assertCount(5, $p->fresh()->variants);
    }

    public function test_enable_disable_and_simple_product_unchanged(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->post('/products', $this->payload());
        $p = Product::firstWhere('name', 'Tee');
        $v = $p->variants()->first();
        $this->actingAs($u)->put("/products/{$p->id}", $this->payload([
            'variants' => [['id' => $v->id, 'option_values' => $v->option_values, 'is_active' => false]],
        ]));
        $this->assertFalse((bool) $v->fresh()->is_active);

        $this->actingAs($u)->post('/products', ['name' => 'Plain', 'cost_price' => 1, 'sale_price' => 2]);
        $this->assertCount(1, Product::firstWhere('name', 'Plain')->variants);
    }

    public function test_edit_page_exposes_lookups_options_and_stock(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->post('/products', $this->payload());
        $p = Product::firstWhere('name', 'Tee');
        $this->actingAs($u)->get("/products/{$p->id}/edit")->assertInertia(fn ($page) => $page
            ->component('Products/Edit')->has('brands')->has('units')->has('taxes')
            ->has('product.options', 2)->has('product.variants', 6)->has('movements')->has('levels'));
    }
}
