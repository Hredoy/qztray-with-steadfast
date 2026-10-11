<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseCost;
use App\Models\PurchaseImport;
use App\Models\User;
use App\Services\Catalog\ProductExcel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2RegressionTest extends TestCase
{
    use RefreshDatabase;

    private function variant(string $name, bool $active, int $stock): ProductVariant
    {
        $p = Product::create(['name' => $name]);

        return ProductVariant::create(['product_id' => $p->id, 'sku' => strtoupper($name), 'sale_price' => 100, 'cost_price' => 60, 'stock' => $stock, 'is_active' => $active]);
    }

    public function test_lookup_hides_disabled_variants_unless_stocked(): void
    {
        $this->variant('Off', false, 0);
        $this->variant('OffStocked', false, 4);
        $this->variant('On', true, 0);
        $u = User::factory()->create();

        $r = $this->actingAs($u)->getJson(route('products.lookup', ['q' => 'O']))->assertOk();
        $this->assertEqualsCanonicalizing(['OFFSTOCKED', 'ON'], $r->collect()->pluck('sku')->all());
        $this->actingAs($u)->getJson(route('products.lookup', ['code' => 'OFF']))->assertExactJson([]);
    }

    public function test_purchase_confirm_writes_cost_history_and_landed_cost(): void
    {
        $u = User::factory()->create();
        $pi = PurchaseImport::create(['original_filename' => 'x.pdf', 'status' => 'pending']);
        $item = $pi->items()->create(['product_name' => 'Hat', 'quantity' => 10, 'unit_cost' => 50, 'total_cost' => 500]);
        PurchaseCost::create(['purchase_import_id' => $pi->id, 'type' => 'freight', 'amount' => 100]);

        $this->actingAs($u)->post(route('purchase-imports.confirm', $pi), ['items' => [[
            'id' => $item->id, 'product_name' => 'Hat', 'quantity' => 10, 'unit_cost' => 50, 'total_cost' => 500,
        ]]])->assertRedirect();

        $v = ProductVariant::firstOrFail();
        $this->assertSame(10, (int) $v->stock);
        $this->assertEquals(60, (float) $v->last_cost); // 50 + 100 freight / 10
        $this->assertSame(['purchase'], $v->costHistory()->pluck('source')->all()); // single row, landed cost
        $this->assertEquals(60, (float) $v->costHistory()->first()->new_cost);
    }

    public function test_excel_apply_writes_import_cost_history_only_when_cost_changes(): void
    {
        $row = ['sku' => 'S1', 'name' => 'Cap', 'sale_price' => 100.0, 'cost_price' => 40.0, 'reorder_level' => 2];
        $x = new ProductExcel;
        $u = User::factory()->create();
        $x->apply([$row], $u);
        $x->apply([$row], $u);

        $v = ProductVariant::where('sku', 'S1')->firstOrFail();
        $this->assertEquals(40, (float) $v->last_cost);
        $this->assertSame(['import'], $v->costHistory()->pluck('source')->all());
        $this->assertSame($u->id, $v->costHistory()->first()->user_id);
    }
}

