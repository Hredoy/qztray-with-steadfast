<?php

namespace Tests\Feature\Inventory;

use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use App\Models\PurchaseImportItem;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LedgerCommandsTest extends TestCase
{
    use RefreshDatabase;

    private function purchase(string $status, ProductVariant $v, int $qty, string $date = '2026-03-01'): PurchaseImportItem
    {
        $p = PurchaseImport::create(['original_filename' => 'x.xlsx', 'status' => $status, 'invoice_date' => $date]);

        return PurchaseImportItem::create([
            'purchase_import_id' => $p->id, 'product_variant_id' => $v->id, 'product_name' => 'P',
            'quantity' => $qty, 'unit_cost' => 4, 'total_cost' => 4 * $qty,
        ]);
    }

    public function test_import_builds_ledger_matching_legacy_stock_and_is_idempotent(): void
    {
        $a = ProductVariant::factory()->create(['stock' => 7]);  // bought 10, sold 3 -> adjustment -3
        $b = ProductVariant::factory()->create(['stock' => 8]);  // bought 5, over-stock -> adjustment +3
        $c = ProductVariant::factory()->create(['stock' => 2]);  // no purchase -> adjustment +2
        $this->purchase('confirmed', $a, 10);
        $this->purchase('confirmed', $b, 5);
        $this->purchase('pending', $c, 99); // ignored

        $this->artisan('erp:import-ledger')->assertSuccessful();

        $wh = Warehouse::default();
        foreach ([[$a, 7], [$b, 8], [$c, 2]] as [$v, $stock]) {
            $this->assertSame($stock, StockLevel::forVariant($v, $wh)->on_hand);
            $this->assertSame($stock, $v->fresh()->stock);
        }
        $this->assertSame(2, StockMovement::where('type', 'purchase')->count());
        $this->assertSame(3, StockMovement::where('type', 'adjustment')->count());
        $this->assertDatabaseHas('stock_movements', ['type' => 'purchase', 'created_at' => '2026-03-01 00:00:00', 'unit_cost' => 4]);

        $this->artisan('erp:check-invariants')->assertSuccessful();

        $before = StockMovement::count();
        $this->artisan('erp:import-ledger')->assertSuccessful();
        $this->assertSame($before, StockMovement::count());
    }

    public function test_dry_run_writes_nothing(): void
    {
        $a = ProductVariant::factory()->create(['stock' => 7]);
        $this->purchase('confirmed', $a, 10);

        $this->artisan('erp:import-ledger', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, StockMovement::count());
        $this->assertSame(0, StockLevel::count());
    }

    public function test_check_invariants_detects_drift(): void
    {
        $a = ProductVariant::factory()->create(['stock' => 7]);
        $this->purchase('confirmed', $a, 7);
        $this->artisan('erp:import-ledger')->assertSuccessful();

        $a->forceFill(['stock' => 99])->saveQuietly();
        $this->artisan('erp:check-invariants')->assertFailed();
    }

    public function test_check_invariants_detects_level_without_movements(): void
    {
        $a = ProductVariant::factory()->create(['stock' => 0]);
        StockLevel::create(['product_variant_id' => $a->id, 'warehouse_id' => Warehouse::default()->id, 'on_hand' => 0, 'reserved' => -1, 'damaged' => 0]);
        $this->artisan('erp:check-invariants')->assertFailed();
    }
}
