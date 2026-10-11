<?php

namespace Tests\Feature\Purchasing;

use App\Models\Invoice;
use App\Models\PreorderDemand;
use App\Models\Product;
use App\Models\PurchaseImport;
use App\Models\PurchaseQuotation;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PurchaseReceivingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcceptQuotationTest extends TestCase
{
    use RefreshDatabase;

    private PurchaseQuotation $q;

    private $variant;

    private int $demandId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $supplier = Supplier::create(['name' => 'Acme']);
        $this->variant = Product::create(['name' => 'Tee'])->variants()->create(['sku' => 'T1', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
        $this->demandId = PreorderDemand::create(['invoice_id' => Invoice::create(['name' => 'A', 'total' => '100'])->id, 'variant_id' => $this->variant->id, 'qty' => 5])->id;
        $this->q = PurchaseQuotation::create(['number' => 'PQ-1', 'supplier_id' => $supplier->id, 'status' => 'quoted']);
        $this->q->items()->createMany([
            ['variant_id' => $this->variant->id, 'qty' => 5, 'quoted_price' => 12.5, 'demand_id' => $this->demandId],
            ['draft_product_name' => 'New Cap', 'draft_options' => ['Color' => 'Red'], 'qty' => 3, 'quoted_price' => 4, 'is_free_stock' => true],
        ]);
    }

    public function test_accept_creates_ordered_purchase_and_locks_quotation(): void
    {
        $this->post(route('purchase-quotations.accept', $this->q))->assertRedirect();

        $po = PurchaseImport::with('items')->firstOrFail();
        $this->assertSame(['quotation', 'ordered', $this->q->id, Warehouse::default()->id], [$po->source, $po->status, $po->quotation_id, $po->warehouse_id]);
        $this->assertEquals(74.5, $po->total_amount);
        [$a, $b] = $po->items->all();
        $this->assertEquals([12.5, 5, true, $this->demandId, false], [$a->unit_cost, $a->quantity, $a->set_cost, $a->demand_id, $a->is_free_stock]);
        $this->assertNull($b->product_variant_id);
        $this->assertEquals(['New Cap', 'Red', true], [$b->product_name, $b->variant_name, $b->is_free_stock]);
        $this->assertSame('accepted', $this->q->fresh()->status);
    }

    public function test_accept_is_idempotent(): void
    {
        $this->post(route('purchase-quotations.accept', $this->q));
        $this->post(route('purchase-quotations.accept', $this->q))->assertRedirect();
        $this->assertSame(1, PurchaseImport::count());
    }

    public function test_only_quoted_can_be_accepted(): void
    {
        $this->q->update(['status' => 'sent']);
        $this->post(route('purchase-quotations.accept', $this->q))->assertSessionHasErrors('status');
        $this->assertSame(0, PurchaseImport::count());
    }

    public function test_receiving_creates_new_product_and_sets_cost(): void
    {
        $this->post(route('purchase-quotations.accept', $this->q));
        $po = PurchaseImport::with('items')->first();
        app(PurchaseReceivingService::class)->receiveLines($po, $po->items->map(fn ($i) => ['item_id' => $i->id, 'quantity' => $i->quantity])->all());

        $this->assertEquals(12.5, $this->variant->fresh()->last_cost);
        $this->assertSame('received', $po->fresh()->status);
        $this->assertSame(0, $po->items()->whereNull('product_variant_id')->count());
        $this->assertSame(1, Product::where('name', 'New Cap')->count());
    }
}
