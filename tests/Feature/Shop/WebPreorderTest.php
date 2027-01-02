<?php

namespace Tests\Feature\Shop;

use App\Models\CashAccount;
use App\Models\Invoice;
use App\Models\PreorderDemand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Models\WebOrder;
use App\Support\Erp\CheckoutSettings;
use App\Support\Erp\PreorderSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebPreorderTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $pre;

    private ProductVariant $stocked;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.storefront' => true, 'features.storefront_checkout' => true, 'features.preorder_enabled' => true]);
        Storage::fake('local');
        CheckoutSettings::save(['bkash' => '01700000001', 'delivery_inside' => 60, 'delivery_outside' => 120]);
        PreorderSettings::save('refund', 30, false);
        $this->pre = Product::create(['name' => 'Coming', 'show_online' => true, 'online_preorder' => true])->variants()->create(['sale_price' => 1000, 'stock' => 0]);
        $this->stocked = Product::create(['name' => 'Here', 'show_online' => true])->variants()->create(['sale_price' => 100, 'stock' => 5]);
        StockLevel::lockFor($this->stocked->id, Warehouse::default()->id);
        StockLevel::where('product_variant_id', $this->stocked->id)->update(['on_hand' => 5]);
    }

    private function place(array $over = [], ?array $items = null)
    {
        return $this->post(route('shop.checkout.store'), $over + [
            'client_key' => (string) Str::uuid(), 'name' => 'Rahim', 'phone' => '01712345678', 'address' => 'Road 1', 'thana' => 'Kotwali', 'district' => 'Chattogram',
            'zone' => 'inside', 'payment_method' => 'bkash', 'screenshot' => UploadedFile::fake()->image('pay.jpg'),
            'items' => $items ?? [['variant_id' => $this->pre->id, 'qty' => 2]],
        ]);
    }

    public function test_quote_asks_for_the_deposit(): void
    {
        $this->postJson(route('shop.checkout.quote'), ['zone' => 'inside', 'items' => [['variant_id' => $this->pre->id, 'qty' => 2]]])
            ->assertOk()->assertJson(['type' => 'preorder', 'total' => 2060, 'deposit' => 618]);
        PreorderSettings::save('refund', 0, false);
        $this->postJson(route('shop.checkout.quote'), ['zone' => 'inside', 'items' => [['variant_id' => $this->pre->id, 'qty' => 2]]])->assertJson(['deposit' => 2060]);
    }

    public function test_no_cash_on_delivery_no_mixed_cart_and_no_preorder_when_switched_off(): void
    {
        $this->place(['payment_method' => 'cod', 'screenshot' => null])->assertSessionHasErrors('payment_method');
        $this->place(items: [['variant_id' => $this->pre->id, 'qty' => 1], ['variant_id' => $this->stocked->id, 'qty' => 1]])->assertSessionHasErrors('items.1.qty');
        config(['features.preorder_enabled' => false]);
        $this->place()->assertSessionHasErrors('items.0.qty');
        $this->assertSame(0, WebOrder::count());
    }

    public function test_the_shop_may_allow_a_preorder_with_nothing_paid_now(): void
    {
        PreorderSettings::save('refund', 30, false, true);
        $this->place(['payment_method' => 'cod', 'screenshot' => null])->assertSessionHasNoErrors();
        $order = WebOrder::first();
        $this->assertSame([0, 0], [(int) $order->pricing['deposit'], $order->proofs()->count()]);

        $this->actingAs($this->superAdmin())->post(route('web-orders.approve', $order), ['amount' => 0, 'cash_account_id' => ''])->assertSessionHasNoErrors();

        $inv = Invoice::first();
        $this->assertSame(['preorder', 0.0, 2060.0], [$inv->sale_type, (float) $inv->paid_amount, (float) $inv->due_amount]);
        // Nothing paid, so it queues behind customers who paid.
        $this->assertNull(PreorderDemand::first()->deposit_at);
    }

    public function test_a_waiting_preorder_holds_no_stock(): void
    {
        $this->place()->assertSessionHasNoErrors();
        $order = WebOrder::first();
        $this->assertSame(['preorder', '618.00'], [$order->type, number_format((float) $order->proofs()->first()->claimed_amount, 2, '.', '')]);
        // Goods arrive: the waiting pre-order must not take them out of the shop.
        StockLevel::lockFor($this->pre->id, Warehouse::default()->id);
        StockLevel::where('product_variant_id', $this->pre->id)->update(['on_hand' => 2]);
        $this->place(['payment_method' => 'cod', 'screenshot' => null, 'advance_method' => 'bkash', 'trx_id' => 'COD-ADVANCE'], [['variant_id' => $this->pre->id, 'qty' => 2]])->assertSessionHasNoErrors();
    }

    public function test_approval_creates_the_preorder_and_its_place_in_the_queue(): void
    {
        $this->place()->assertSessionHasNoErrors();
        $order = WebOrder::first();
        $box = CashAccount::create(['name' => 'bKash', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
        $this->travel(2)->days();
        $approve = fn (float $amount) => $this->actingAs($this->superAdmin())->post(route('web-orders.approve', $order), ['amount' => $amount, 'cash_account_id' => $box->id]);

        $approve(600)->assertSessionHasErrors('payments');
        $this->assertSame(0, Invoice::count());
        $approve(618)->assertSessionHasNoErrors();

        $inv = Invoice::with('payments')->first();
        $this->assertSame(['preorder', 'pre_ordered', 618.0, 1442.0], [$inv->sale_type, $inv->fulfillment_status, (float) $inv->paid_amount, (float) $inv->due_amount]);
        $this->assertSame('deposit', $inv->payments[0]->type);
        // Queue position comes from when the customer paid, not when staff got to it.
        $this->assertSame($order->created_at->toDateTimeString(), PreorderDemand::first()->deposit_at->toDateTimeString());
        $this->assertSame(0, (int) StockLevel::where('product_variant_id', $this->pre->id)->value('reserved'));
    }
}
