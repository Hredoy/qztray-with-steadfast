<?php

namespace Tests\Feature\Preorder;

use App\Models\CashAccount;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PreorderWebDepositTest extends TestCase
{
    use RefreshDatabase;

    private Invoice $inv;

    private CashAccount $box;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.preorder_enabled' => true]);
        $this->actingAs($this->superAdmin());
        $this->box = CashAccount::create(['name' => 'Box', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
        $v = ProductVariant::create(['product_id' => Product::create(['name' => 'Drop', 'status' => 'preorder_only'])->id, 'variant_name' => 'M', 'sku' => 'D1', 'sale_price' => 100, 'stock' => 0]);
        $this->post(route('invoices.store'), ['name' => 'a', 'phone' => '01700000000', 'address' => 'x', 'delivery_type' => 2, 'sale_type' => 'preorder', 'items' => [['product_variant_id' => $v->id, 'qty' => 2]], 'payments' => [['amount' => 50, 'method' => 'cash', 'cash_account_id' => $this->box->id]]])->assertSessionHasNoErrors();
        $this->inv = Invoice::firstOrFail();
    }

    public function test_a_deposit_can_be_added_from_the_invoice_page(): void
    {
        $this->post(route('invoices.preorder-deposit', $this->inv), ['amount' => 100, 'method' => 'bkash', 'cash_account_id' => $this->box->id])->assertSessionHas('success');

        $this->inv->refresh();
        $this->assertEquals([150.0, 50.0, 'partial'], [(float) $this->inv->paid_amount, (float) $this->inv->due_amount, $this->inv->payment_status]);
        $this->assertSame('deposit', $this->inv->payments()->latest('id')->first()->type);
        $this->assertEquals(150.0, $this->box->fresh()->current_balance);
        $this->get(route('invoices.show', $this->inv))->assertInertia(fn (Assert $p) => $p->has('preorder.cashAccounts')->where('invoice.paid_amount', fn ($v) => (float) $v === 150.0));
    }

    public function test_deposit_validation_and_limits(): void
    {
        $this->post(route('invoices.preorder-deposit', $this->inv), ['amount' => 0, 'method' => 'cash'])->assertSessionHasErrors('amount');
        $this->post(route('invoices.preorder-deposit', $this->inv), ['amount' => 151, 'method' => 'cash'])->assertSessionHasErrors('amount');   // balance is 150
        $this->post(route('invoices.preorder-deposit', $this->inv), ['amount' => 10, 'method' => 'cheque'])->assertSessionHasErrors('method');
        $this->assertEquals(50.0, (float) $this->inv->fresh()->paid_amount);
    }

    public function test_only_open_preorders_take_deposits(): void
    {
        $this->inv->forceFill(['fulfillment_status' => 'fulfilling'])->save();

        $this->post(route('invoices.preorder-deposit', $this->inv), ['amount' => 10, 'method' => 'cash'])->assertSessionHas('error');
        $this->assertEquals(50.0, (float) $this->inv->fresh()->paid_amount);
    }
}
