<?php

namespace Tests\Feature\Shop;

use App\Models\CashAccount;
use App\Models\Courier;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Models\WebOrder;
use App\Models\WebPaymentProof;
use App\Support\Erp\CheckoutSettings;
use App\Support\Erp\PreorderSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebBalanceTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $pre;

    private CashAccount $box;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.storefront' => true, 'features.storefront_checkout' => true, 'features.preorder_enabled' => true]);
        Storage::fake('local');
        CheckoutSettings::save(['bkash' => '01700000001', 'delivery_inside' => 60, 'delivery_outside' => 120]);
        PreorderSettings::save('refund', 30, false);
        $this->pre = Product::create(['name' => 'Coming', 'show_online' => true, 'online_preorder' => true, 'arrival_note' => 'Mid January'])->variants()->create(['sale_price' => 1000, 'stock' => 0]);
        $this->box = CashAccount::create(['name' => 'bKash', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);

        $key = (string) Str::uuid();
        $this->post(route('shop.checkout.store'), [
            'client_key' => $key, 'name' => 'Rahim', 'phone' => '01712345678', 'address' => 'Road 1', 'thana' => 'Kotwali', 'district' => 'Chattogram',
            'zone' => 'inside', 'payment_method' => 'bkash', 'trx_id' => 'DEP1', 'screenshot' => UploadedFile::fake()->image('pay.jpg'),
            'items' => [['variant_id' => $this->pre->id, 'qty' => 1]],
        ])->assertSessionHasNoErrors();
        $this->token = \App\Services\Shop\Checkout::token($key);
    }

    private function approveOrder(): Invoice
    {
        $this->actingAs($this->superAdmin())->post(route('web-orders.approve', WebOrder::first()), ['amount' => 318, 'cash_account_id' => $this->box->id])->assertSessionHasNoErrors();
        auth()->logout();

        return Invoice::first();
    }

    private function pay(array $over = [])
    {
        return $this->post(route('shop.order.pay', $this->token), $over + [
            'payment_method' => 'bkash', 'trx_id' => 'BAL1', 'screenshot' => UploadedFile::fake()->image('balance.png', 20, 30),
        ]);
    }

    private function tracking(): array
    {
        return $this->get(route('shop.order', $this->token))->viewData('page')['props']['order'];
    }

    public function test_balance_cannot_be_sent_before_approval_or_twice(): void
    {
        $this->assertFalse($this->tracking()['can_pay']);
        $this->pay()->assertSessionHasErrors('screenshot');
        $this->approveOrder();
        $this->assertTrue($this->tracking()['can_pay']);
        $this->pay(['payment_method' => 'cod'])->assertSessionHasErrors('payment_method');
        $this->pay()->assertSessionHasNoErrors();
        $this->pay()->assertSessionHasErrors('screenshot');
        $this->assertSame(2, WebPaymentProof::count());
        $this->assertSame('742.00', number_format((float) WebPaymentProof::latest('id')->first()->claimed_amount, 2, '.', ''));
        $order = $this->tracking();
        $this->assertSame([false, true, 'pre_ordered', 318.0, 742.0, 'Mid January'], [$order['can_pay'], $order['proof_pending'], $order['stage'], $order['paid'], $order['due'], $order['arrival']]);
        $this->assertStringNotContainsString('Rahim', json_encode($order));
    }

    public function test_approved_balance_is_recorded_and_the_courier_will_not_collect_it_again(): void
    {
        $inv = $this->approveOrder();
        $this->assertSame(742.0, (float) $inv->cod);
        $this->pay()->assertSessionHasNoErrors();
        $order = WebOrder::first();
        $proof = $order->proofs()->latest('id')->first();
        $this->actingAs($this->superAdmin());
        $this->get(route('web-orders.index', ['status' => 'balance']))->assertInertia(fn ($p) => $p->has('orders.data', 1)->where('webOrdersPending', 1));
        $send = fn (float $amount) => $this->post(route('web-orders.proofs.approve', [$order, $proof]), ['amount' => $amount, 'cash_account_id' => $this->box->id]);

        $send(800)->assertSessionHasErrors('amount');
        $send(742)->assertSessionHasNoErrors();
        $send(742)->assertSessionHasErrors('order');

        $inv->refresh();
        $this->assertSame([1060.0, 0.0, 0.0, 'paid'], [(float) $inv->paid_amount, (float) $inv->due_amount, (float) $inv->cod, $inv->payment_status]);
        $this->assertSame(['deposit', 'BAL1'], [$inv->payments()->latest('id')->first()->type, $inv->payments()->latest('id')->first()->ref]);
        $this->assertSame(['approved', 742.0], [$proof->fresh()->status, (float) $proof->fresh()->verified_amount]);
    }

    public function test_an_in_stock_order_takes_its_balance_as_an_ordinary_payment(): void
    {
        $inv = $this->approveOrder();
        $inv->forceFill(['sale_type' => 'normal', 'fulfillment_status' => 'confirmed'])->save();
        $this->pay()->assertSessionHasNoErrors();
        $proof = WebPaymentProof::latest('id')->first();
        $this->actingAs($this->superAdmin())->post(route('web-orders.proofs.approve', [WebOrder::first(), $proof]), ['amount' => 742, 'cash_account_id' => $this->box->id])->assertSessionHasNoErrors();
        $this->assertSame(['payment', 'BAL1'], [$inv->payments()->latest('id')->first()->type, $inv->payments()->latest('id')->first()->ref]);
    }

    public function test_a_rejected_balance_shows_the_reason_and_can_be_sent_again(): void
    {
        $this->approveOrder();
        $this->pay(['trx_id' => 'DEP1'])->assertSessionHasNoErrors();
        $order = WebOrder::first();
        $proof = WebPaymentProof::latest('id')->first();
        $this->actingAs($this->superAdmin());
        // The deposit's transaction id sent again is exactly what staff must be warned about.
        $this->get(route('web-orders.show', $order))->assertInertia(fn ($p) => $p->where('order.proofs.1.duplicates', [$order->number]));
        $this->post(route('web-orders.proofs.reject', [$order, $proof]), ['reason' => 'Not received'])->assertSessionHasNoErrors();
        auth()->logout();

        $this->assertSame([true, 'Not received', 'approved'], [$this->tracking()['can_pay'], $this->tracking()['balance_reject_reason'], $order->fresh()->status]);
        $this->assertSame(1, Invoice::first()->payments()->count());
        $this->pay()->assertSessionHasNoErrors();
    }

    public function test_tracking_shows_the_parcel_and_stops_taking_money_once_booked(): void
    {
        $inv = $this->approveOrder();
        $inv->forceFill(['fulfillment_status' => 'shipped', 'delivery_status' => 'in_transit'])->save();
        Shipment::create(['invoice_id' => $inv->id, 'courier_id' => Courier::firstOrCreate(['code' => 'steadfast'], ['name' => 'Steadfast', 'driver' => 'steadfast'])->id, 'tracking_code' => 'SF123', 'status' => 'in_transit']);

        $order = $this->tracking();
        $this->assertSame(['shipped', [['courier' => 'Steadfast', 'code' => 'SF123']], false], [$order['stage'], $order['parcels'], $order['can_pay']]);
        $this->pay()->assertSessionHasErrors('screenshot');
    }
}
