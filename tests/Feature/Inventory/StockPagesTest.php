<?php

namespace Tests\Feature\Inventory;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockPagesTest extends TestCase
{
    use RefreshDatabase;

    private function variant(string $name, int $onHand, int $reserved, int $damaged = 0): ProductVariant
    {
        $p = Product::create(['name' => $name]);
        $v = ProductVariant::create(['product_id' => $p->id, 'variant_name' => 'M', 'sku' => 'SKU-'.$name, 'cost_price' => 10, 'sale_price' => 20, 'stock' => $onHand]);
        StockLevel::create(['product_variant_id' => $v->id, 'warehouse_id' => Warehouse::default()->id, 'on_hand' => $onHand, 'reserved' => $reserved, 'damaged' => $damaged]);

        return $v;
    }

    private function movement(ProductVariant $v, string $type, string $at): void
    {
        StockMovement::create(['product_variant_id' => $v->id, 'warehouse_id' => Warehouse::default()->id, 'type' => $type, 'qty' => 1,
            'on_hand_after' => 1, 'reserved_after' => 0, 'ref_type' => 'purchase', 'ref_id' => 7, 'created_at' => $at]);
    }

    public function test_guests_are_redirected(): void
    {
        $this->get(route('inventory.overview'))->assertRedirect(route('login'));
        $this->get(route('inventory.movements'))->assertRedirect(route('login'));
    }

    public function test_overview_lists_available_and_filters(): void
    {
        $this->variant('Shirt', 50, 10, 2);
        $this->variant('Cap', 3, 1);
        $user = User::factory()->create();
        $get = fn (array $q) => $this->actingAs($user)->get(route('inventory.overview', $q))->assertOk()->viewData('page')['props']['rows']['data'];

        $rows = $get([]);
        $this->assertCount(2, $rows);
        $shirt = collect($rows)->firstWhere('name', 'Shirt');
        $this->assertSame([50, 10, 40, 2], [$shirt['on_hand'], $shirt['reserved'], $shirt['available'], $shirt['damaged']]);

        $this->assertSame(['Cap'], array_column($get(['low' => 1]), 'name'));
        $this->assertSame(['Shirt'], array_column($get(['search' => 'SKU-Shirt']), 'name'));
    }

    public function test_movements_filter_by_variant_type_and_date(): void
    {
        $a = $this->variant('A', 5, 0);
        $b = $this->variant('B', 5, 0);
        $this->movement($a, 'purchase_receipt', '2026-01-01 10:00:00');
        $this->movement($b, 'sale', '2026-02-01 10:00:00');
        $user = User::factory()->create();
        $get = fn (array $q) => $this->actingAs($user)->get(route('inventory.movements', $q))->assertOk()->viewData('page')['props']['rows']['data'];

        $this->assertCount(2, $get([]));
        $this->assertCount(1, $get(['variant' => $a->id]));
        $this->assertSame('sale', $get(['type' => 'sale'])[0]['type']);
        $this->assertCount(1, $get(['from' => '2026-01-15']));
        $this->assertCount(1, $get(['to' => '2026-01-15']));
        $this->assertSame('purchase #7', $get(['variant' => $a->id])[0]['ref']);
    }
}
