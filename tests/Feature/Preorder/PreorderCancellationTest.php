<?php

namespace Tests\Feature\Preorder;

use App\Actions\AcceptQuotation;
use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PreorderDemand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CustomerLedgerService;
use App\Services\InventoryService;
use App\Services\Preorder\DemandPool;
use App\Services\Preorder\PreorderAllocator;
use App\Services\Preorder\PreorderCancellation;
use App\Services\PurchaseReceivingService;
use App\Support\Erp\PreorderSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PreorderCancellationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private CashAccount $box;

    private ProductVariant $v;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.preorder_enabled' => true]);
        $this->actingAs($this->user = User::factory()->create());
        $this->box = CashAccount::create(['name' => 'Box', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
        $this->v = ProductVariant::create(['product_id' => Product::create(['name' => 'Drop', 'status' => 'preorder_only'])->id, 'variant_name' => 'M', 'sku' => 'D1', 'sale_price' => 100, 'stock' => 0]);
    }

    private function customer(string $phone = '01711111111'): Customer
    {
        return Customer::create(['name' => 'Cus '.$phone, 'phone' => $phone]);
    }

    private function preorder(?Customer $c, int $qty = 2, float $deposit = 50): Invoice
    {
        $this->post(route('invoices.store'), ['name' => 'a', 'phone' => '01700000000', 'address' => 'x', 'delivery_type' => 2, 'sale_type' => 'preorder', 'customer_id' => $c?->id,
            'items' => [['product_variant_id' => $this->v->id, 'qty' => $qty]], 'payments' => [['amount' => $deposit, 'method' => 'cash', 'cash_account_id' => $this->box->id]]])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    private function cancel(Invoice $i, string $choice, string $reason = '', array $more = []): Invoice
    {
        return app(PreorderCancellation::class)->cancel($i, $choice, $reason, $more['cash_account_id'] ?? null, $more['target_invoice_id'] ?? null);
    }

    private function balance(Customer $c): float
    {
        return app(CustomerLedgerService::class)->balance($c);
    }

    public function test_refund_pays_the_deposit_back_from_a_cash_account(): void
    {
        $c = $this->customer();
        $inv = $this->preorder($c);
        $this->assertEquals(50, $this->box->fresh()->current_balance);
        $this->assertEquals(150, $this->balance($c));

        $this->cancel($inv, 'refund', '', ['cash_account_id' => $this->box->id]);

        $inv->refresh();
        $this->assertSame(['cancelled', 'none'], [$inv->fulfillment_status, $inv->stock_state]);
        $this->assertEquals(0, $this->box->fresh()->current_balance);
        $this->assertEquals(0, $this->balance($c));
        $this->assertSame('cancelled', PreorderDemand::firstOrFail()->status);
        $this->assertSame('refund', $inv->payments()->where('type', 'refund')->firstOrFail()->method === 'cash' ? 'refund' : 'x');
        $this->assertEquals(50, $inv->events()->where('type', 'preorder.cancel')->first()->payload['amount']);
    }

    public function test_refund_needs_an_account(): void
    {
        $inv = $this->preorder($this->customer());

        $this->expectException(ValidationException::class);
        $this->cancel($inv, 'refund');
    }

    public function test_credit_keeps_the_deposit_as_customer_credit(): void
    {
        PreorderSettings::save('credit', 0, false);
        $c = $this->customer();
        $inv = $this->preorder($c);

        $this->cancel($inv, 'credit');

        $this->assertEquals(50, $c->fresh()->credit_balance);
        $this->assertEquals(-50, $this->balance($c));
        $this->assertEquals(50, $this->box->fresh()->current_balance); // cash stays in the business
    }

    public function test_transfer_moves_the_deposit_to_another_preorder_of_the_same_customer(): void
    {
        PreorderSettings::save('transfer', 0, false);
        $c = $this->customer();
        $from = $this->preorder($c, 2, 50);
        $to = $this->preorder($c, 1, 0);
        $this->assertNull(PreorderDemand::where('invoice_id', $to->id)->first()->deposit_at);

        $this->cancel($from, 'transfer', '', ['target_invoice_id' => $to->id]);

        $to->refresh();
        $this->assertEquals([50, 50], [$to->paid_amount, $to->due_amount]);
        $this->assertSame('partial', $to->payment_status);
        $this->assertSame('deposit', $to->payments()->firstOrFail()->type);
        $this->assertNotNull(PreorderDemand::where('invoice_id', $to->id)->first()->deposit_at);
        $this->assertEquals(50, $this->balance($c)); // only the target's remaining due
    }

    public function test_transfer_target_must_be_an_open_preorder_of_the_same_customer(): void
    {
        PreorderSettings::save('transfer', 0, false);
        $a = $this->preorder($this->customer('01711111111'));
        $b = $this->preorder($this->customer('01722222222'));

        try {
            $this->cancel($a, 'transfer', '', ['target_invoice_id' => $b->id]);
            $this->fail('expected a validation error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('target_invoice_id', $e->errors());
        }
        $this->assertSame('pre_ordered', $a->fresh()->fulfillment_status); // nothing happened
    }

    public function test_choosing_something_other_than_the_policy_default_requires_a_reason(): void
    {
        PreorderSettings::save('refund', 0, false);
        $inv = $this->preorder($this->customer());

        try {
            $this->cancel($inv, 'credit');
            $this->fail('expected a validation error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $this->cancel($inv, 'credit', 'Customer asked to keep credit');
        $p = $inv->events()->where('type', 'preorder.cancel')->firstOrFail()->payload;
        $this->assertSame([true, 'refund', 'Customer asked to keep credit'], [$p['overridden'], $p['default'], $p['reason']]);
    }

    public function test_non_refundable_after_quotation_turns_the_default_into_credit(): void
    {
        PreorderSettings::save('refund', 0, true);
        $inv = $this->preorder($this->customer());
        $this->assertSame('refund', app(PreorderCancellation::class)->defaultChoice($inv));

        $q = app(DemandPool::class)->requestQuotation(Supplier::create(['name' => 'Acme'])->id, PreorderDemand::pluck('id')->all());
        $q->update(['status' => 'quoted']);
        $q->items()->update(['quoted_price' => 60]);
        app(AcceptQuotation::class)($q->fresh());

        $this->assertSame('credit', app(PreorderCancellation::class)->defaultChoice($inv->fresh()));
        $this->expectException(ValidationException::class); // refund now needs a reason
        $this->cancel($inv->fresh(), 'refund', '', ['cash_account_id' => $this->box->id]);
    }

    public function test_cancelling_after_stock_arrived_releases_it_to_the_next_customer(): void
    {
        $first = $this->preorder($this->customer('01711111111'), 2);
        $this->travel(1)->hours();
        $second = $this->preorder($this->customer('01722222222'), 2);
        $ids = PreorderDemand::pluck('id')->all();
        $q = app(DemandPool::class)->requestQuotation(Supplier::create(['name' => 'Acme'])->id, $ids);
        $q->update(['status' => 'quoted']);
        $q->items()->update(['quoted_price' => 60]);
        $po = app(AcceptQuotation::class)($q->fresh());
        $item = $po->items->first();
        app(PurchaseReceivingService::class)->receiveLines($po, [['item_id' => $item->id, 'quantity' => 2]], null, $this->user);
        $this->assertSame(['ready', 'in_procurement'], [$first->fresh()->fulfillment_status, $second->fresh()->fulfillment_status]);

        $this->cancel($first->fresh(), 'credit', 'customer changed mind');
        app(\App\Services\Preorder\PreorderReceipts::class)->refreshInvoices([$second->id]);

        $this->assertSame('ready', $second->fresh()->fulfillment_status);
        $l = StockLevel::where('product_variant_id', $this->v->id)->firstOrFail();
        $this->assertSame([2, 2], [$l->on_hand, $l->reserved]);
    }

    public function test_supplier_failed_cancels_demand_and_lists_invoices_needing_a_decision(): void
    {
        $a = $this->preorder($this->customer('01711111111'));
        $b = $this->preorder($this->customer('01722222222'));
        $ids = PreorderDemand::pluck('id')->all();

        $this->post(route('demand-pool.supplier-failed'), ['demand_ids' => $ids])->assertSessionHas('success');

        $this->assertSame(0, PreorderDemand::where('status', '!=', 'cancelled')->count());
        $this->assertSame('pre_ordered', $a->fresh()->fulfillment_status); // still open: waiting for the deposit decision
        $this->assertTrue($a->events()->where('type', 'preorder.supplier_failed')->exists());

        $this->post(route('invoices.preorder-cancel', $a), ['choice' => 'refund', 'cash_account_id' => $this->box->id])->assertSessionHas('success');
        $this->assertSame('cancelled', $a->fresh()->fulfillment_status);
        $this->assertSame('pre_ordered', $b->fresh()->fulfillment_status);
    }

    public function test_only_open_preorders_can_be_cancelled_this_way(): void
    {
        $inv = $this->preorder($this->customer());
        $inv->forceFill(['fulfillment_status' => 'fulfilling'])->save();

        $this->post(route('invoices.preorder-cancel', $inv), ['choice' => 'credit', 'reason' => 'x'])->assertSessionHas('error');
        $this->assertSame('fulfilling', $inv->fresh()->fulfillment_status);
    }
}
