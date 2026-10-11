<?php

namespace Tests\Feature\Purchasing;

use App\Models\Product;
use App\Models\PurchaseImport;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase 4 end to end: create -> partial receive -> (return blocked) -> full receive -> return -> invariants. */
class PurchasingScenarioTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_lifecycle_keeps_invariants(): void
    {
        $this->actingAs(User::factory()->create());
        $v = Product::create(['name' => 'Tee'])->variants()->create(['sku' => 'T1', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
        $s = Supplier::create(['name' => 'Acme']);

        $this->post(route('purchases.store'), ['supplier_id' => $s->id, 'status' => 'ordered',
            'items' => [['product_variant_id' => $v->id, 'quantity' => 10, 'unit_cost' => 8]]])->assertRedirect();
        $po = PurchaseImport::firstOrFail();
        $item = $po->items()->first();

        $this->post(route('purchases.receive', $po), ['lines' => [['item_id' => $item->id, 'quantity' => 4]]])->assertRedirect();
        $this->assertSame('partial', $po->fresh()->status);
        $this->artisan('erp:check-invariants')->assertExitCode(0);

        $this->post(route('purchase-returns.store'), ['purchase_import_id' => $po->id, 'returned_at' => '2026-02-01', 'items' => [$item->id => 1]])
            ->assertSessionHasErrors('purchase');

        $this->post(route('purchases.receive', $po), ['lines' => [['item_id' => $item->id, 'quantity' => 6]]])->assertRedirect();
        $this->assertSame('received', $po->fresh()->status);
        $this->assertSame(10, StockLevel::totalOnHand($v->id));

        $this->post(route('purchase-returns.store'), ['purchase_import_id' => $po->id, 'returned_at' => '2026-02-01', 'items' => [$item->id => 3]])->assertRedirect();
        $this->assertSame(7, StockLevel::totalOnHand($v->id));
        $this->artisan('erp:check-invariants')->assertExitCode(0);
    }
}
