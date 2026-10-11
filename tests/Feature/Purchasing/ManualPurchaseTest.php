<?php

namespace Tests\Feature\Purchasing;

use App\Models\Product;
use App\Models\PurchaseImport;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualPurchaseTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $over = []): array
    {
        $v = Product::create(['name' => 'Tee'])->variants()->create(['sku' => 'T'.uniqid(), 'sale_price' => 100, 'stock' => 0, 'cost_price' => 40, 'last_cost' => 40]);

        return array_replace([
            'supplier_id' => Supplier::create(['name' => 'Acme'])->id, 'invoice_date' => '2026-10-20', 'invoice_number' => 'REF-1',
            'status' => 'ordered', 'discount' => 10, 'tax' => 5, 'amount_paid' => 50,
            'items' => [
                ['product_variant_id' => $v->id, 'quantity' => 10, 'unit_cost' => 45, 'set_cost' => true],
                ['product_name' => 'New Cap', 'sku' => '890111', 'quantity' => 2, 'unit_cost' => 20],
            ],
            'costs' => [['type' => 'other', 'amount' => 30]],
        ], $over);
    }

    private function admin(): void
    {
        $u = User::factory()->create();
        $u->roles()->attach(Role::where('name', 'super_admin')->first());
        $this->actingAs($u);
    }

    public function test_store_saves_manual_purchase_without_touching_stock_or_cost(): void
    {
        $this->admin();
        $this->post(route('purchases.store'), $this->payload())->assertRedirect();

        $po = PurchaseImport::with('items', 'purchaseCosts')->firstOrFail();
        $this->assertSame('manual', $po->source);
        $this->assertSame('ordered', $po->status);
        $this->assertSame('Acme', $po->supplier);
        $this->assertCount(2, $po->items);
        $this->assertEqualsWithDelta(485.0, (float) $po->total_amount, 0.001); // 450+40-10+5
        $this->assertEqualsWithDelta(435.0, (float) $po->due, 0.001);
        $this->assertCount(1, $po->purchaseCosts);
        $this->assertEquals(40, $po->items[0]->variant->last_cost); // cost applies only at receive
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertNull(Product::where('name', 'New Cap')->first());
    }

    public function test_draft_can_be_edited_but_cancelled_cannot(): void
    {
        $this->admin();
        $this->post(route('purchases.store'), $this->payload(['status' => 'draft']));
        $po = PurchaseImport::firstOrFail();
        $p = $this->payload(['supplier_id' => $po->supplier_id, 'items' => [['product_name' => 'Only', 'quantity' => 1, 'unit_cost' => 5]], 'costs' => []]);
        $this->put(route('purchases.update', $po), $p)->assertRedirect();
        $this->assertSame(1, $po->fresh()->items()->count());

        $po->update(['status' => 'cancelled']);
        $this->put(route('purchases.update', $po), $p)->assertForbidden();
    }

    public function test_validation_requires_product_or_name(): void
    {
        $this->admin();
        $p = $this->payload(['items' => [['quantity' => 1, 'unit_cost' => 5]]]);
        $this->post(route('purchases.store'), $p)->assertSessionHasErrors('items.0.product_variant_id');
    }

    public function test_old_routes_still_work(): void
    {
        $this->admin();
        $this->get(route('purchase-imports.index'))->assertOk();
        $this->get('/purchases')->assertRedirect(route('purchase-imports.index'));
        $this->get(route('purchases.create'))->assertOk();
    }
}
