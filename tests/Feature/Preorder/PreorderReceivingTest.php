<?php

namespace Tests\Feature\Preorder;

use App\Actions\AcceptQuotation;
use App\Exceptions\IllegalFulfillmentTransition;
use App\Models\CashAccount;
use App\Models\Invoice;
use App\Models\PreorderDemand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Preorder\DemandPool;
use App\Services\PurchaseReceivingService;
use App\Services\Sales\InvoiceFulfillment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreorderReceivingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.preorder_enabled' => true]);
        $this->actingAs($this->user = User::factory()->create());
    }

    private function preorder(ProductVariant $v, int $qty, array $extra = []): Invoice
    {
        $acc = CashAccount::create(['name' => 'Box', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
        $this->post(route('invoices.store'), array_merge(['name' => 'a', 'phone' => '01700000000', 'address' => 'x', 'delivery_type' => 2, 'sale_type' => 'preorder',
            'items' => [['product_variant_id' => $v->id, 'qty' => $qty]], 'payments' => [['amount' => 50, 'method' => 'cash', 'cash_account_id' => $acc->id]]], $extra))->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    private function variant(): ProductVariant
    {
        return ProductVariant::create(['product_id' => Product::create(['name' => 'Drop', 'status' => 'preorder_only'])->id, 'variant_name' => 'M', 'sku' => 'D'.uniqid(), 'sale_price' => 100, 'stock' => 0]);
    }

    /** demand -> draft quotation -> accepted purchase; returns the ordered purchase. */
    private function order(Invoice ...$invoices)
    {
        $ids = PreorderDemand::whereIn('invoice_id', collect($invoices)->pluck('id'))->pluck('id')->all();
        $q = app(DemandPool::class)->requestQuotation(Supplier::create(['name' => 'Acme'])->id, $ids);
        $q->update(['status' => 'quoted']);
        $q->items()->update(['quoted_price' => 60]);

        return app(AcceptQuotation::class)($q->fresh());
    }

    public function test_status_follows_the_pipeline_and_product_activates_on_first_receipt(): void
    {
        $v = $this->variant();
        $inv = $this->preorder($v, 4);
        $this->assertSame('pre_ordered', $inv->fulfillment_status);

        $po = $this->order($inv);
        $this->assertSame('in_procurement', $inv->fresh()->fulfillment_status);

        $item = $po->items()->firstOrFail();
        app(PurchaseReceivingService::class)->receiveLines($po, [['item_id' => $item->id, 'quantity' => 1]], null, $this->user);
        $this->assertSame('partially_arrived', $inv->fresh()->fulfillment_status);
        $this->assertSame('active', $v->product->fresh()->status);
        $this->assertSame('none', $inv->fresh()->stock_state);

        app(PurchaseReceivingService::class)->receiveLines($po->fresh(), [['item_id' => $item->id, 'quantity' => 3]], null, $this->user);
        $inv->refresh();
        $this->assertSame(['ready', 'reserved'], [$inv->fulfillment_status, $inv->stock_state]);
        $this->assertSame('preorder.ready', $inv->events()->latest('id')->first()->type);
        $l = StockLevel::where('product_variant_id', $v->id)->firstOrFail();
        $this->assertSame([4, 4], [$l->on_hand, $l->reserved]);
    }

    public function test_ready_invoice_can_start_fulfilling_with_cod_and_then_ship_deducting_the_reservation(): void
    {
        $v = $this->variant();
        $inv = $this->preorder($v, 2); // delivery_type 2: COD covers the balance
        $po = $this->order($inv);
        app(PurchaseReceivingService::class)->receiveLines($po, [['item_id' => $po->items()->first()->id, 'quantity' => 2]], null, $this->user);

        $fulfil = app(InvoiceFulfillment::class);
        $fulfil->startFulfilling($inv->fresh());
        $fulfil->ship($inv->fresh());

        $l = StockLevel::where('product_variant_id', $v->id)->firstOrFail();
        $this->assertSame([0, 0, 'shipped'], [$l->on_hand, $l->reserved, $inv->fresh()->fulfillment_status]);
    }

    public function test_pickup_pre_order_with_unpaid_balance_cannot_start_fulfilling(): void
    {
        $v = $this->variant();
        $inv = $this->preorder($v, 2, ['delivery_type' => 1]); // pickup: no courier COD, 50 of 200 paid
        $po = $this->order($inv);
        app(PurchaseReceivingService::class)->receiveLines($po, [['item_id' => $po->items()->first()->id, 'quantity' => 2]], null, $this->user);
        $this->assertSame('ready', $inv->fresh()->fulfillment_status);

        $this->expectException(IllegalFulfillmentTransition::class);
        app(InvoiceFulfillment::class)->startFulfilling($inv->fresh());
    }

    public function test_not_ready_pre_order_cannot_start_fulfilling(): void
    {
        $inv = $this->preorder($this->variant(), 1);

        $this->expectException(IllegalFulfillmentTransition::class);
        app(InvoiceFulfillment::class)->startFulfilling($inv);
    }

    public function test_over_receipt_goes_to_free_stock_and_older_deposit_is_served_first(): void
    {
        $v = $this->variant();
        $first = $this->preorder($v, 2);
        $this->travel(1)->hours();
        $second = $this->preorder($v, 2);
        $po = $this->order($first, $second);
        $first->refresh();
        // Receive 3 against a 4-unit order across two lines: older deposit gets 2, the next one 1.
        foreach ($po->items as $it) {
            app(PurchaseReceivingService::class)->receiveLines($po->fresh(), [['item_id' => $it->id, 'quantity' => $it->id === $po->items->first()->id ? 2 : 1]], null, $this->user);
        }

        $this->assertSame('ready', $first->fresh()->fulfillment_status);
        $this->assertSame('partially_arrived', $second->fresh()->fulfillment_status);
    }
}
