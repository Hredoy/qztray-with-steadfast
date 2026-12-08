<?php

namespace Tests\Feature\Sales;

use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SaleReturn;
use App\Models\StockLevel;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Sales\InvoiceFulfillment;
use App\Services\Sales\SaleCreator;
use App\Services\Sales\SaleReturnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SaleReturnTest extends TestCase
{
    use RefreshDatabase;

    private CashAccount $acc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->acc = CashAccount::create(['name' => 'Box', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
    }

    private function variant(int $stock = 10): ProductVariant
    {
        $v = ProductVariant::create(['product_id' => Product::create(['name' => 'Tee'])->id, 'variant_name' => 'M', 'sku' => 'T'.uniqid(), 'sale_price' => 100, 'last_cost' => 60, 'stock' => 0]);
        app(InventoryService::class)->move($v, 'adjust', $stock);

        return $v;
    }

    /** Delivered invoice of $qty x 100, fully paid into the cash account unless $paid given. */
    private function delivered(ProductVariant $v, int $qty = 4, ?float $paid = null, ?Customer $c = null): Invoice
    {
        $paid ??= $qty * 100;
        $inv = app(SaleCreator::class)->create(
            ['name' => 'a', 'phone' => '017', 'address' => 'x', 'delivery_type' => 2, 'customer_id' => $c?->id],
            ['items' => [['product_variant_id' => $v->id, 'qty' => $qty]], 'payments' => $paid > 0 ? [['amount' => $paid, 'method' => 'cash', 'cash_account_id' => $this->acc->id]] : []],
        );
        $f = app(InvoiceFulfillment::class);
        $f->startFulfilling($inv);
        $f->ship($inv);
        $f->deliver($inv);

        return $inv->fresh();
    }

    private function svc(): SaleReturnService
    {
        return app(SaleReturnService::class);
    }

    private function lvl(ProductVariant $v): StockLevel
    {
        return StockLevel::where('product_variant_id', $v->id)->first();
    }

    public function test_partial_return_restocks_refunds_cash_and_updates_invoice(): void
    {
        $v = $this->variant();
        $inv = $this->delivered($v); // on_hand 6, paid 400
        $item = $inv->items()->first();
        $r = $this->svc()->create($inv, [$item->id => ['qty' => 1]], 'wrong size', 'cash_account', null, $this->acc->id);

        $this->assertEquals(100, $r->total);
        $this->assertEquals(100, $r->refund_amount);
        $this->assertSame(7, $this->lvl($v)->on_hand);
        $inv->refresh();
        $this->assertEquals(300, $inv->paid_amount);
        $this->assertEquals(0, $inv->due_amount);
        $this->assertSame('paid', $inv->payment_status);
        $this->assertSame('delivered', app(InvoiceFulfillment::class)->current($inv));
        $this->assertEquals(300, $this->acc->fresh()->current_balance); // +400 sale, -100 refund
        $this->assertDatabaseHas('cash_ledger_entries', ['source_type' => 'sale_return', 'source_id' => $r->id, 'amount' => -100]);
        $this->assertDatabaseHas('invoice_events', ['invoice_id' => $inv->id, 'type' => 'return']);
        $this->assertDatabaseHas('invoice_payments', ['invoice_id' => $inv->id, 'type' => 'refund', 'amount' => 100]);
        $this->assertSame(0, $this->artisan('erp:check-invariants')->run());
    }

    public function test_over_return_is_blocked_including_across_returns_and_nothing_is_written(): void
    {
        $v = $this->variant();
        $inv = $this->delivered($v, 4);
        $item = $inv->items()->first();
        $this->svc()->create($inv, [$item->id => ['qty' => 3]]);

        try {
            $this->svc()->create($inv, [$item->id => ['qty' => 2]]);
            $this->fail('expected over-return to be rejected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey("items.{$item->id}", $e->errors());
        }
        $this->assertSame(1, SaleReturn::count());
        $this->assertSame(9, $this->lvl($v)->on_hand);
    }

    public function test_damaged_only_increments_damaged_not_on_hand(): void
    {
        $v = $this->variant();
        $inv = $this->delivered($v, 2);
        $item = $inv->items()->first();
        $this->svc()->create($inv, [$item->id => ['qty' => 2, 'condition' => 'damaged']]);

        $l = $this->lvl($v);
        $this->assertSame(8, $l->on_hand);
        $this->assertSame(2, $l->damaged);
        $this->assertDatabaseHas('stock_movements', ['product_variant_id' => $v->id, 'type' => 'damage', 'qty' => 0]);
        $this->assertSame(0, $this->artisan('erp:check-invariants')->run());
    }

    public function test_customer_credit_refund_and_full_return_marks_invoice_returned(): void
    {
        $v = $this->variant();
        $c = Customer::create(['name' => 'Rahim', 'phone' => '01711111111']);
        $inv = $this->delivered($v, 2, null, $c);
        $r = $this->svc()->create($inv, [$inv->items()->first()->id => ['qty' => 2]], '', 'customer_credit');

        $this->assertEquals(200, $c->fresh()->credit_balance);
        $this->assertEquals(0, $this->acc->fresh()->current_balance - 200); // no cash outflow
        $this->assertSame('returned', $inv->fresh()->fulfillment_status);
        $this->assertEquals(0, $inv->fresh()->paid_amount);
    }

    public function test_unpaid_invoice_return_only_reduces_due_and_cannot_refund_cash(): void
    {
        $v = $this->variant();
        $inv = $this->delivered($v, 4, 0);
        // Delivery now settles the due, so put the invoice back to unpaid to exercise the unpaid-return path.
        $inv->payments()->delete();
        $inv->forceFill(['paid_amount' => 0, 'due_amount' => 400, 'payment_status' => 'unpaid'])->save();
        $item = $inv->items()->first();
        $this->svc()->create($inv, [$item->id => ['qty' => 1]]);
        $this->assertEquals(300, $inv->fresh()->due_amount);

        $this->expectException(ValidationException::class);
        $this->svc()->create($inv, [$item->id => ['qty' => 1]], '', 'cash_account', 50, $this->acc->id);
    }

    public function test_legacy_invoice_is_refund_only_without_stock_effects(): void
    {
        $v = $this->variant();
        $inv = Invoice::create(['invoice_id' => 'L1', 'name' => 'A', 'phone' => '017', 'address' => 'D', 'cod' => 0, 'total' => 500]);
        $inv->forceFill(['stock_state' => 'legacy', 'fulfillment_status' => 'delivered', 'grand_total' => 500, 'paid_amount' => 500, 'payment_status' => 'paid'])->save();

        $this->assertTrue($this->svc()->isRefundOnly($inv));
        $r = $this->svc()->create($inv, [], 'legacy', 'cash_account', null, $this->acc->id, 200);

        $this->assertEquals(200, $r->refund_amount);
        $this->assertSame(0, $r->items()->count());
        $this->assertSame(10, $this->lvl($v)->on_hand);
        $this->assertEquals(300, $inv->fresh()->paid_amount);
        $this->assertSame(0, \App\Models\StockMovement::where('type', 'sale_return')->count());
    }

    public function test_whole_invoice_return_after_partial_return_does_not_double_restock(): void
    {
        $v = $this->variant();
        $inv = $this->delivered($v, 4); // on_hand 6
        $this->svc()->create($inv, [$inv->items()->first()->id => ['qty' => 1]]); // 7
        // simulate the legacy whole-invoice path on a shipped-state clone
        $inv->forceFill(['fulfillment_status' => 'delivered', 'stock_state' => 'deducted'])->save();
        app(InvoiceFulfillment::class)->return($inv->fresh(), 'rest');

        $this->assertSame(10, $this->lvl($v)->on_hand);
    }

    public function test_exchange_nets_credit_against_new_sale(): void
    {
        $v = $this->variant();
        $w = $this->variant();
        $w->update(['sale_price' => 250]);
        $inv = $this->delivered($v, 2); // paid 200
        $item = $inv->items()->first();

        [$ret, $new] = $this->svc()->exchange(
            $inv, [$item->id => ['qty' => 2]],
            [], ['items' => [['product_variant_id' => $w->id, 'qty' => 1]], 'payments' => [['amount' => 50, 'method' => 'cash', 'cash_account_id' => $this->acc->id]]],
        );

        $this->assertEquals(200, $ret->refund_amount);
        $this->assertSame('exchange', $ret->refund_method);
        $new->refresh();
        $this->assertEquals(250, $new->grand_total);
        $this->assertEquals(250, $new->paid_amount); // 50 cash + 200 exchange credit
        $this->assertSame('paid', $new->payment_status);
        $this->assertEquals(0, $inv->fresh()->paid_amount);
        $this->assertEquals(250, $this->acc->fresh()->current_balance); // 200 earlier + 50 net difference
        $this->assertSame(0, $this->artisan('erp:check-invariants')->run());
    }

    public function test_exchange_for_cheaper_item_refunds_surplus(): void
    {
        $v = $this->variant();
        $w = $this->variant();
        $w->update(['sale_price' => 30]);
        $inv = $this->delivered($v, 2);

        [$ret, $new] = $this->svc()->exchange(
            $inv, [$inv->items()->first()->id => ['qty' => 2]],
            [], ['items' => [['product_variant_id' => $w->id, 'qty' => 1]]], '', ['method' => 'cash_account', 'cash_account_id' => $this->acc->id],
        );

        $this->assertEquals(30, $new->fresh()->paid_amount);
        $this->assertSame('paid', $new->fresh()->payment_status);
        $this->assertEquals(30, $this->acc->fresh()->current_balance); // 200 in, 170 surplus out
        $this->assertDatabaseHas('cash_ledger_entries', ['source_type' => 'sale_return', 'amount' => -170]);
    }

    public function test_http_create_store_and_pdf(): void
    {
        $v = $this->variant();
        $inv = $this->delivered($v, 2);
        $item = InvoiceItem::where('invoice_id', $inv->id)->first();

        $this->get(route('sale-returns.create', ['invoice' => $inv->id]))->assertOk();
        $this->post(route('sale-returns.store'), [
            'invoice_id' => $inv->id, 'refund_method' => 'cash_account', 'cash_account_id' => $this->acc->id,
            'items' => [$item->id => ['qty' => 1, 'condition' => 'restock']],
        ])->assertRedirect();

        $r = SaleReturn::firstOrFail();
        $this->get(route('sale-returns.index'))->assertOk();
        $this->get(route('sale-returns.show', $r))->assertOk();
        $this->get(route('sale-returns.pdf', $r))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_return_posts_to_customer_ledger_and_cash_refund_pays_out(): void
    {
        $c = Customer::create(['name' => 'Rina', 'phone' => '01700000001', 'address' => 'x']);
        $v = $this->variant();
        $inv = $this->delivered($v, 4, 400, $c); // owes 0 after paying 400
        $ledger = app(\App\Services\CustomerLedgerService::class);
        $this->assertEquals(0.0, $ledger->balance($c));

        $item = $inv->items()->first();
        $this->svc()->create($inv, [$item->id => ['qty' => 1]], 'wrong size', 'cash_account', null, $this->acc->id);

        // return credit -100, cash refund of 100 paid out (+100) => net 0 again
        $this->assertEquals(0.0, $ledger->balance($c->fresh()));
        $this->assertDatabaseHas('customer_ledger', ['customer_id' => $c->id, 'type' => 'return']);
    }

    public function test_customer_credit_refund_leaves_negative_ledger_balance(): void
    {
        $c = Customer::create(['name' => 'Rina', 'phone' => '01700000002', 'address' => 'x']);
        $v = $this->variant();
        $inv = $this->delivered($v, 4, 400, $c);
        $item = $inv->items()->first();
        $this->svc()->create($inv, [$item->id => ['qty' => 1]], 'wrong size', 'customer_credit');

        $this->assertEquals(-100.0, app(\App\Services\CustomerLedgerService::class)->balance($c->fresh()));
    }

    public function test_legacy_invoice_return_does_not_touch_customer_ledger(): void
    {
        $c = Customer::create(['name' => 'Old', 'phone' => '01700000003', 'address' => 'x']);
        $inv = Invoice::create(['invoice_id' => 'L2', 'name' => 'A', 'phone' => '017', 'address' => 'D', 'cod' => 0, 'total' => 500, 'customer_id' => $c->id]);
        $inv->forceFill(['stock_state' => 'legacy', 'fulfillment_status' => 'delivered', 'grand_total' => 500, 'paid_amount' => 500, 'payment_status' => 'paid'])->save();
        $this->svc()->create($inv, [], 'refund only', 'none', null, null, 100);

        $this->assertDatabaseMissing('customer_ledger', ['customer_id' => $c->id]);
    }
}
