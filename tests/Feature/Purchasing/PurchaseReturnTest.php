<?php

namespace Tests\Feature\Purchasing;

use App\Models\Product;
use App\Models\PurchaseImport;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Purchasing\SupplierStatementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseReturnTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    private PurchaseImport $purchase;

    private $variant;

    private $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->supplier = Supplier::create(['name' => 'Acme']);
        $this->variant = Product::create(['name' => 'Tee'])->variants()->create(['sku' => 'T1', 'sale_price' => 0, 'stock' => 0, 'cost_price' => 10]);
        $this->purchase = PurchaseImport::create(['original_filename' => 'x', 'supplier_id' => $this->supplier->id, 'invoice_date' => '2026-01-01',
            'total_amount' => 100, 'amount_paid' => 0, 'due' => 100, 'status' => 'received', 'received_at' => now()]);
        $this->item = $this->purchase->items()->create(['product_name' => 'Tee', 'product_id' => $this->variant->product_id, 'product_variant_id' => $this->variant->id,
            'quantity' => 10, 'unit_cost' => 10, 'total_cost' => 100]);
        app(InventoryService::class)->move($this->variant, 'purchase', 10, ['purchase', $this->purchase->id], 10);
    }

    private function postReturn(int $qty)
    {
        return $this->post(route('purchase-returns.store'), ['purchase_import_id' => $this->purchase->id, 'returned_at' => '2026-02-01', 'items' => [$this->item->id => $qty]]);
    }

    public function test_return_moves_stock_credits_supplier_and_keeps_invariants(): void
    {
        $this->postReturn(4)->assertRedirect();

        $this->assertSame(6, StockLevel::totalOnHand($this->variant->id));
        $this->assertDatabaseHas('stock_movements', ['type' => 'purchase_return', 'qty' => -4, 'product_variant_id' => $this->variant->id]);
        $this->assertDatabaseHas('purchase_returns', ['supplier_id' => $this->supplier->id, 'total' => 40, 'credit_applied' => 40]);
        $this->assertSame(60.0, (float) $this->purchase->fresh()->due);
        $this->assertSame(60.0, app(SupplierStatementService::class)->build($this->supplier)['closing']);
        $this->artisan('erp:check-invariants')->assertExitCode(0);
    }

    public function test_insufficient_stock_blocks_whole_return(): void
    {
        $other = Product::create(['name' => 'Cap'])->variants()->create(['sku' => 'C1', 'sale_price' => 0, 'stock' => 0, 'cost_price' => 5]);
        $item2 = $this->purchase->items()->create(['product_name' => 'Cap', 'product_id' => $other->product_id, 'product_variant_id' => $other->id, 'quantity' => 5, 'unit_cost' => 5, 'total_cost' => 25]);
        app(InventoryService::class)->move($other, 'purchase', 5, ['purchase', $this->purchase->id], 5);
        app(InventoryService::class)->move($other, 'sale', -4, ['sale', 1]); // only 1 cap left

        $this->post(route('purchase-returns.store'), ['purchase_import_id' => $this->purchase->id, 'returned_at' => '2026-02-01',
            'items' => [$this->item->id => 3, $item2->id => 5]])->assertSessionHasErrors("items.{$item2->id}");

        $this->assertSame(10, StockLevel::totalOnHand($this->variant->id)); // first line rolled back too
        $this->assertSame(0, \App\Models\PurchaseReturn::count());
        $this->assertSame(100.0, (float) $this->purchase->fresh()->due);
        $this->artisan('erp:check-invariants')->assertExitCode(0);
    }

    public function test_cannot_over_return_and_excess_credit_goes_negative_on_statement(): void
    {
        $this->postReturn(11)->assertSessionHasErrors();
        $this->purchase->update(['amount_paid' => 100, 'due' => 0]);
        $this->postReturn(10)->assertRedirect();
        $this->postReturn(1)->assertSessionHasErrors();

        $this->assertDatabaseHas('purchase_returns', ['total' => 100, 'credit_applied' => 0]);
        // paid in full at purchase, then returned: supplier owes us 100
        $this->assertSame(-100.0, app(SupplierStatementService::class)->build($this->supplier)['closing']);
    }

    public function test_pages_render(): void
    {
        $this->postReturn(1);
        $this->get(route('purchase-returns.index'))->assertOk()->assertInertia(fn ($p) => $p->component('purchase-returns/Index'));
        $this->get(route('purchase-returns.create', ['purchase' => $this->purchase->id]))->assertOk()
            ->assertInertia(fn ($p) => $p->component('purchase-returns/Create')->where('purchase.items.0.returnable', 9));
        $this->get(route('purchase-returns.show', \App\Models\PurchaseReturn::first()))->assertOk()->assertInertia(fn ($p) => $p->component('purchase-returns/Show'));
    }

    public function test_migrations_roll_back_and_reapply(): void
    {
        $paths = ['database/migrations/2026_10_24_100002_create_purchase_returns_tables.php', 'database/migrations/2026_10_24_100001_add_reference_to_purchase_payments.php'];
        $this->artisan('migrate:rollback', ['--path' => $paths])->assertSuccessful();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('purchase_returns'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('purchase_payments', 'reference'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('purchase_return_items'));
    }
}
