<?php

namespace Tests\Feature\Inventory;

use App\Exceptions\InsufficientStock;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private function svc(): InventoryService
    {
        return app(InventoryService::class);
    }

    private function variantWithStock(int $qty): ProductVariant
    {
        $v = ProductVariant::factory()->create();
        $this->svc()->move($v, 'purchase', $qty, ref: ['purchase', 1]);

        return $v;
    }

    public function test_receive_increases_on_hand_and_writes_movement(): void
    {
        $v = ProductVariant::factory()->create();
        $this->svc()->move($v, 'purchase', 10, ref: ['purchase', 1], unitCost: 5);

        $this->assertSame(10, StockLevel::forVariant($v)->on_hand);
        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $v->id, 'type' => 'purchase', 'qty' => 10, 'on_hand_after' => 10,
            'ref_type' => 'purchase', 'ref_id' => 1,
        ]);
    }

    public function test_cannot_reserve_more_than_available(): void
    {
        $v = $this->variantWithStock(3);
        $this->expectException(InsufficientStock::class);
        $this->svc()->reserve($v, 4, ref: ['invoice', 1]);
    }

    public function test_last_unit_can_only_be_reserved_once(): void
    {
        $v = $this->variantWithStock(1);
        $this->svc()->reserve($v, 1, ref: ['invoice', 1]);
        $this->expectException(InsufficientStock::class);
        $this->svc()->reserve($v, 1, ref: ['invoice', 2]);
    }

    public function test_reserve_then_release_restores_available(): void
    {
        $v = $this->variantWithStock(5);
        $this->svc()->reserve($v, 2, ref: ['invoice', 1]);
        $this->assertSame(3, StockLevel::forVariant($v)->available());
        $this->svc()->release($v, 2, ref: ['invoice', 1]);
        $this->assertSame(5, StockLevel::forVariant($v)->available());
    }

    public function test_release_never_goes_below_zero(): void
    {
        $v = $this->variantWithStock(5);
        $this->svc()->release($v, 3, ref: ['invoice', 1]);
        $this->assertSame(0, StockLevel::forVariant($v)->reserved);
    }

    public function test_deduct_converts_reservation_to_sale(): void
    {
        $v = $this->variantWithStock(5);
        $this->svc()->reserve($v, 2, ref: ['invoice', 1]);
        $this->svc()->deduct($v, 2, ref: ['invoice', 1]);

        $l = StockLevel::forVariant($v);
        $this->assertSame(3, $l->on_hand);
        $this->assertSame(0, $l->reserved);
        $this->assertDatabaseHas('stock_movements', ['type' => 'sale', 'qty' => -2, 'reserved_delta' => -2, 'on_hand_after' => 3, 'reserved_after' => 0]);
    }

    public function test_deduct_without_reservation_fails(): void
    {
        $v = $this->variantWithStock(5);
        $this->expectException(InsufficientStock::class);
        $this->svc()->deduct($v, 1, ref: ['invoice', 1]);
    }

    public function test_legacy_stock_column_mirrors_on_hand(): void
    {
        $v = $this->variantWithStock(7);
        $this->assertSame(7, $v->fresh()->stock);
        $this->svc()->move($v, 'adjustment', -2);
        $this->assertSame(5, $v->fresh()->stock);
    }

    public function test_on_hand_never_negative(): void
    {
        $v = ProductVariant::factory()->create();
        $this->expectException(InsufficientStock::class);
        $this->svc()->move($v, 'adjustment', -1);
    }

    public function test_cannot_move_out_reserved_units(): void
    {
        $v = $this->variantWithStock(3);
        $this->svc()->reserve($v, 2, ref: ['invoice', 1]);
        $this->expectException(InsufficientStock::class);
        $this->svc()->move($v, 'adjustment', -2);
    }
}
