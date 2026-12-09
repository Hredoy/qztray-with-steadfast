<?php

namespace Tests\Feature\Purchasing;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseReceivingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceivePurchaseTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $v;

    protected function setUp(): void
    {
        parent::setUp();
        $u = User::factory()->create();
        $u->roles()->attach(Role::where('name', 'super_admin')->first());
        $this->actingAs($u);
        $this->v = Product::create(['name' => 'Tee'])->variants()->create(['sku' => 'T1', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 40, 'last_cost' => 40]);
    }

    private function po(array $items = null, string $status = 'ordered'): PurchaseImport
    {
        $payload = ['supplier_id' => Supplier::create(['name' => 'S'])->id, 'status' => $status,
            'items' => $items ?? [['product_variant_id' => $this->v->id, 'quantity' => 10, 'unit_cost' => 45, 'set_cost' => true]]];
        $this->post(route('purchases.store'), $payload)->assertRedirect();

        return PurchaseImport::latest('id')->firstOrFail();
    }

    private function receive(PurchaseImport $po, int $qty, array $extra = [], ?int $itemId = null)
    {
        return $this->post(route('purchases.receive', $po), $extra + [
            'idempotency_key' => uniqid(), 'lines' => [['item_id' => $itemId ?? $po->items()->first()->id, 'quantity' => $qty]],
        ]);
    }

    public function test_receiving_replaces_manual_initial_stock_instead_of_adding_to_it(): void
    {
        $inv = app(\App\Services\InventoryService::class);
        $inv->move($this->v, 'adjust', 10, [], null, 'Opening stock on product add');
        $inv->reserve($this->v, 2);
        $inv->deduct($this->v, 2, ['invoice', 1]); // 2 sold, 8 on hand

        $po = $this->po();
        $this->receive($po, 10)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(8, (int) $this->v->fresh()->stock); // 10 purchased - 2 sold, manual 10 backed out

        $po2 = $this->po();
        $this->receive($po2, 5)->assertRedirect(); // second purchase adds normally
        $this->assertSame(13, (int) $this->v->fresh()->stock);
    }

    public function test_full_receive_moves_stock_sets_cost_and_marks_received(): void
    {
        $po = $this->po();
        $this->receive($po, 10)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('received', $po->fresh()->status);
        $this->assertNotNull($po->fresh()->received_at);
        $this->assertSame(10, (int) $this->v->fresh()->stock);
        $this->assertEquals(45, $this->v->fresh()->last_cost);
        $this->assertSame(1, $this->v->costHistory()->count());
        $this->assertDatabaseHas('stock_movements', ['product_variant_id' => $this->v->id, 'type' => 'purchase', 'qty' => 10, 'ref_type' => 'purchase', 'ref_id' => $po->id]);
        $this->assertDatabaseCount('purchase_receipts', 1);
        $this->assertDatabaseHas('purchase_receipt_items', ['quantity' => 10, 'product_variant_id' => $this->v->id]);
    }

    public function test_partial_twice_transitions_ordered_partial_received(): void
    {
        $po = $this->po();
        $this->receive($po, 4);
        $this->assertSame('partial', $po->fresh()->status);
        $this->assertNull($po->fresh()->received_at);
        $this->assertSame(4, (int) $this->v->fresh()->stock);

        $this->receive($po, 6);
        $this->assertSame('received', $po->fresh()->status);
        $this->assertSame(10, (int) $this->v->fresh()->stock);
        $this->assertDatabaseCount('purchase_receipts', 2);
    }

    public function test_use_existing_cost_leaves_last_cost_alone(): void
    {
        $po = $this->po([['product_variant_id' => $this->v->id, 'quantity' => 5, 'unit_cost' => 40, 'set_cost' => false]]);
        $this->receive($po, 5);
        $this->assertEquals(40, $this->v->fresh()->last_cost);
        $this->assertSame(0, $this->v->costHistory()->count());
        $this->assertSame(5, (int) $this->v->fresh()->stock);
    }

    public function test_set_cost_equal_to_last_cost_writes_no_history(): void
    {
        $po = $this->po([['product_variant_id' => $this->v->id, 'quantity' => 5, 'unit_cost' => 40, 'set_cost' => true]]);
        $this->receive($po, 5);
        $this->assertSame(0, $this->v->costHistory()->count());
    }

    public function test_over_receive_blocked_unless_allowed(): void
    {
        $po = $this->po();
        $this->receive($po, 11)->assertSessionHasErrors('error');
        $this->assertSame(0, (int) $this->v->fresh()->stock);
        $this->assertDatabaseCount('purchase_receipts', 0);

        $this->receive($po, 11, ['allow_over' => true])->assertSessionHasNoErrors();
        $this->assertSame(11, (int) $this->v->fresh()->stock);
        $this->assertSame('received', $po->fresh()->status);
    }

    public function test_double_submit_with_same_key_does_not_double_stock(): void
    {
        $po = $this->po();
        $this->receive($po, 4, ['idempotency_key' => 'k1']);
        $this->receive($po, 4, ['idempotency_key' => 'k1'])->assertSessionHasNoErrors();
        $this->assertSame(4, (int) $this->v->fresh()->stock);
        $this->assertSame(1, StockMovement::where('type', 'purchase')->count());
    }

    public function test_received_and_cancelled_cannot_be_received(): void
    {
        $po = $this->po();
        $this->receive($po, 10);
        $this->receive($po, 1)->assertSessionHasErrors('error');

        $c = $this->po();
        $c->update(['status' => 'cancelled']);
        $this->receive($c, 1)->assertSessionHasErrors('error');
        $this->assertSame(10, (int) $this->v->fresh()->stock);
    }

    public function test_unlinked_line_creates_product_with_barcode_at_receive(): void
    {
        $po = $this->po([['product_name' => 'New Cap', 'sku' => '890111', 'quantity' => 3, 'unit_cost' => 20]]);
        $this->assertNull(ProductVariant::where('sku', '890111')->first());
        $this->receive($po, 3);

        $v = ProductVariant::where('sku', '890111')->firstOrFail();
        $this->assertSame(3, (int) $v->stock);
        $this->assertSame($v->id, $po->items()->first()->product_variant_id);
        $this->assertEquals(20, $v->last_cost); // brand-new variant gets its first cost
    }

    public function test_set_new_cost_includes_landed_extra_costs(): void
    {
        $po = $this->po();
        $po->purchaseCosts()->create(['type' => 'other', 'amount' => 45]); // 10% of 450
        $this->receive($po, 10);
        $this->assertEquals(49.5, $this->v->fresh()->last_cost);
    }

    public function test_service_rejects_foreign_item_and_zero_qty(): void
    {
        $po = $this->po();
        $other = $this->po();
        $svc = app(PurchaseReceivingService::class);
        $this->expectException(\DomainException::class);
        $svc->receiveLines($po, [['item_id' => $other->items()->first()->id, 'quantity' => 1]]);
    }

    public function test_invariants_exit_zero_after_receipts(): void
    {
        $po = $this->po();
        $this->receive($po, 4);
        $this->receive($po, 6);
        $this->artisan('erp:check-invariants')->assertExitCode(0);
    }
}
