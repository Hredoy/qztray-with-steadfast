<?php

namespace Tests\Feature\Sales;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Sales\InvoiceFulfillment;
use App\Services\Sales\SaleCreator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InvoiceEditLinesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function variant(int $stock = 10): ProductVariant
    {
        $v = ProductVariant::create(['product_id' => Product::create(['name' => 'Tee'])->id, 'variant_name' => 'M', 'sku' => 'T'.uniqid(), 'sale_price' => 100, 'last_cost' => 60, 'stock' => 0]);
        app(InventoryService::class)->move($v, 'adjust', $stock);

        return $v;
    }

    private function lvl(ProductVariant $v): StockLevel
    {
        return StockLevel::where('product_variant_id', $v->id)->first();
    }

    private function sale(array $items, ?Customer $c = null)
    {
        return app(SaleCreator::class)->create(
            ['name' => 'a', 'phone' => '017', 'address' => 'x', 'delivery_type' => 2, 'customer_id' => $c?->id],
            ['items' => $items],
        );
    }

    private function edit($inv, array $items)
    {
        return app(SaleCreator::class)->update($inv, ['name' => 'a', 'phone' => '017', 'address' => 'x', 'delivery_type' => 2], ['items' => $items]);
    }

    public function test_editing_lines_adds_removes_and_adjusts_reservations_and_totals(): void
    {
        $a = $this->variant();
        $b = $this->variant();
        $c = Customer::create(['name' => 'C', 'phone' => '018']);
        $inv = $this->sale([['product_variant_id' => $a->id, 'qty' => 3]], $c);
        $this->assertSame(3, $this->lvl($a)->reserved);

        $inv = $this->edit($inv, [['product_variant_id' => $a->id, 'qty' => 1], ['product_variant_id' => $b->id, 'qty' => 2]]);

        $this->assertSame(1, $this->lvl($a)->reserved);
        $this->assertSame(2, $this->lvl($b)->reserved);
        $this->assertCount(2, $inv->items);
        $this->assertEquals(300, $inv->grand_total);
        $this->assertEquals(300, $inv->due_amount);
        $this->assertEquals(300, app(\App\Services\CustomerLedgerService::class)->balance($c));

        $inv = $this->edit($inv, [['product_variant_id' => $b->id, 'qty' => 1]]); // product removed
        $this->assertSame(0, $this->lvl($a)->reserved);
        $this->assertSame(1, $this->lvl($b)->reserved);
        $this->assertEquals(100, app(\App\Services\CustomerLedgerService::class)->balance($c));
    }

    public function test_shipped_invoice_edit_restocks_and_rededucts(): void
    {
        $a = $this->variant();
        $b = $this->variant();
        $inv = $this->sale([['product_variant_id' => $a->id, 'qty' => 3]]);
        $f = app(InvoiceFulfillment::class);
        $f->startFulfilling($inv);
        $f->ship($inv->fresh());
        $this->assertSame(7, $this->lvl($a)->on_hand);

        $inv = $this->edit($inv->fresh(), [['product_variant_id' => $a->id, 'qty' => 1], ['product_variant_id' => $b->id, 'qty' => 2]]);

        $this->assertSame(9, $this->lvl($a)->on_hand);
        $this->assertSame(8, $this->lvl($b)->on_hand);
        $this->assertSame(0, $this->lvl($a)->reserved);
        $this->assertSame('deducted', $inv->stock_state);
        $this->assertEquals(300, $inv->grand_total);
    }

    public function test_delivered_invoice_cannot_have_lines_edited(): void
    {
        $a = $this->variant();
        $inv = $this->sale([['product_variant_id' => $a->id, 'qty' => 1]]);
        $f = app(InvoiceFulfillment::class);
        $f->startFulfilling($inv);
        $f->ship($inv->fresh());
        $f->deliver($inv->fresh());
        $this->expectException(ValidationException::class);
        $this->edit($inv->fresh(), [['product_variant_id' => $a->id, 'qty' => 2]]);
    }

    public function test_http_update_with_lines(): void
    {
        $a = $this->variant();
        $inv = $this->sale([['product_variant_id' => $a->id, 'qty' => 1]]);
        $this->put(route('invoices.update', $inv->id), [
            'name' => 'a', 'phone' => '017', 'address' => 'x', 'delivery_type' => 2,
            'items' => [['product_variant_id' => $a->id, 'qty' => 4]],
        ])->assertRedirect(route('invoices.show', $inv->id));
        $this->assertSame(4, $this->lvl($a)->reserved);
        $this->get(route('invoices.edit', $inv->id))->assertOk();
    }

    public function test_pickup_invoice_is_marked_picked_up_without_a_courier(): void
    {
        $a = $this->variant();
        $inv = app(SaleCreator::class)->create(
            ['name' => 'a', 'phone' => '017', 'address' => 'x', 'delivery_type' => 1, 'payment_method' => 'cash'],
            ['items' => [['product_variant_id' => $a->id, 'qty' => 2]]],
        );
        $f = app(InvoiceFulfillment::class);
        $f->startFulfilling($inv);
        $f->pickup($inv->fresh());

        $inv->refresh();
        $this->assertSame('delivered', $inv->fulfillment_status);
        $this->assertSame('deducted', $inv->stock_state);
        $this->assertSame(8, $this->lvl($a)->on_hand);
        $this->assertSame(0, $this->lvl($a)->reserved);
    }
}
