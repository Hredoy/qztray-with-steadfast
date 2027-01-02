<?php

namespace Tests\Feature\Notifications;

use App\Models\CashAccount;
use App\Models\Courier;
use App\Models\Invoice;
use App\Models\PushToken;
use App\Models\Shipment;
use App\Models\User;
use App\Models\WebOrder;
use App\Services\Sales\InvoiceFulfillment;
use App\Services\Shop\WebOrderApproval;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Shop\ApiTestCase;

class OrderNotificationsTest extends ApiTestCase
{
    use FakesFirebase;

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boss = $this->superAdmin();
        $this->staffDevice($this->boss);
        $this->firebase();
    }

    /** A guest places an order and then turns notifications on for it. */
    private function guestOrder(array $over = []): WebOrder
    {
        $token = $this->api('POST', 'orders', $this->payload($over))->assertCreated()->json('token');
        $this->api('POST', 'devices', ['token' => $this->fcmToken('guest'), 'platform' => 'android', 'locale' => 'en', 'order_tokens' => [$token]])->assertOk();

        return WebOrder::latest('id')->first();
    }

    public function test_an_order_tells_staff_and_the_shopper_without_personal_data(): void
    {
        $account = $this->account();
        $this->api('POST', 'devices', ['token' => $this->fcmToken('mine'), 'platform' => 'android', 'locale' => 'bn'], $this->token($account))->assertOk();

        $this->api('POST', 'orders', $this->payload(['payment_method' => 'bkash', 'screenshot' => UploadedFile::fake()->image('p.jpg')]), $this->token($account))->assertCreated();

        $this->assertSame(['New web order', 'Payment to check'], $this->told('staff'));
        $this->assertSame(['অর্ডার পেয়েছি'], $this->told('mine'));
        $this->assertSame(1, $account->notifications()->count());
        $this->assertSame(2, $this->boss->notifications()->count());
        foreach ($this->pushes() as $push) {
            $this->assertStringNotContainsString('Rahim', json_encode($push));
            $this->assertStringNotContainsString('01712345678', json_encode($push));
            $this->assertStringNotContainsString('Road 1', json_encode($push));
        }
        $this->assertStringStartsWith('/o/', $this->pushes()[0]['data']['url']);
    }

    public function test_a_guest_device_hears_about_its_order_once(): void
    {
        $order = $this->guestOrder();
        $this->assertSame(['Order received'], $this->told('guest'));
        app(WebOrderApproval::class)->reject($order, 'Wrong number 01712345678, call us');
        $this->assertSame(['Order received', 'Order not accepted'], $this->told('guest'));
        $this->assertStringNotContainsString('01712345678', json_encode($this->pushes()));
        $this->assertSame(0, \DB::table('notifications')->where('notifiable_type', PushToken::class)->count());
    }

    public function test_approval_balance_and_courier_stages_reach_the_shopper(): void
    {
        // No delivery charge, so no advance proof: these check notices, not the COD advance.
        \App\Support\Erp\CheckoutSettings::save(['bkash' => '01700000001', 'delivery_inside' => 0, 'delivery_outside' => 0, 'cod_enabled' => true]);
        $this->actingAs($this->boss);
        $cash = CashAccount::firstOrCreate(['name' => 'Till'], ['type' => 'cash_in_hand']);
        $order = $this->guestOrder(['payment_method' => 'bkash', 'screenshot' => UploadedFile::fake()->image('p.jpg')]);

        $invoice = app(WebOrderApproval::class)->approve($order, 60, $cash->id);
        $this->assertSame(['Order received', 'Order confirmed', 'Balance due'], $this->told('guest'));

        $courier = Courier::firstOrCreate(['name' => 'Pathao'], ['driver' => 'pathao']);
        Shipment::create(['invoice_id' => $invoice->id, 'courier_id' => $courier->id, 'status' => 'booked']);
        Invoice::find($invoice->id)->update(['pathao_consignment_id' => 'P1']);
        $this->assertSame(1, count(array_keys($this->told('guest'), 'Parcel booked')));

        $flow = app(InvoiceFulfillment::class);
        $flow->deliver($flow->ship($flow->startFulfilling($invoice->fresh())));
        // Goods sent back after delivery are a sale return, not a courier one.
        $flow->return($invoice->fresh(), 'changed mind');
        $this->assertSame('Delivered', last($this->told('guest')));
        $this->assertNotContains('Courier return', $this->told('staff'));

        $second = app(WebOrderApproval::class)->approve($this->guestOrder(), 0, null);
        $flow->return($flow->ship($flow->startFulfilling($second)), 'refused');
        $this->assertSame('Parcel returned', last($this->told('guest')));
        $this->assertContains('Courier return', $this->told('staff'));
    }

    public function test_a_balance_payment_is_accepted_or_rejected(): void
    {
        // No delivery charge, so no advance proof: these check notices, not the COD advance.
        \App\Support\Erp\CheckoutSettings::save(['bkash' => '01700000001', 'delivery_inside' => 0, 'delivery_outside' => 0, 'cod_enabled' => true]);
        $this->actingAs($this->boss);
        $cash = CashAccount::firstOrCreate(['name' => 'Till'], ['type' => 'cash_in_hand']);
        $order = $this->guestOrder();
        app(WebOrderApproval::class)->approve($order, 0, null);
        // Cash on delivery: nothing to ask for.
        $this->assertNotContains('Balance due', $this->told('guest'));

        $proof = $order->proofs()->create(['path' => 'x', 'file_hash' => 'h', 'method' => 'bkash', 'claimed_amount' => 10]);
        app(WebOrderApproval::class)->rejectBalance($order->fresh(), $proof, 'Not found');
        $proof = $order->proofs()->create(['path' => 'y', 'file_hash' => 'i', 'method' => 'bkash', 'claimed_amount' => 10]);
        app(WebOrderApproval::class)->approveBalance($order->fresh(), $proof, 10, $cash->id);

        $this->assertSame(['Payment not accepted', 'Payment accepted'], array_slice($this->told('guest'), -2));
    }

    public function test_a_later_screenshot_tells_staff(): void
    {
        $token = $this->api('POST', 'orders', $this->payload(['payment_method' => 'bkash']))->json('token');
        $this->api('POST', "orders/$token/payments", ['payment_method' => 'bkash', 'screenshot' => UploadedFile::fake()->image('p.jpg')])->assertOk();
        $this->assertSame(['New web order', 'Payment to check'], $this->told('staff'));
    }

    public function test_expiring_orders_are_reminded_once(): void
    {
        $unpaid = $this->guestOrder(['payment_method' => 'bkash']);
        $cod = $this->guestOrder(['phone' => '01812345678']);
        $this->artisan('notifications:reminders')->assertSuccessful();
        $this->assertNotContains('Payment time is ending', $this->told('guest'));

        $this->travel(WebOrder::HOLD_HOURS - 2)->hours();
        $this->artisan('notifications:reminders')->assertSuccessful();
        $this->artisan('notifications:reminders')->assertSuccessful();

        $this->assertSame(1, count(array_keys($this->told('guest'), 'Payment time is ending')));
        $this->assertSame(1, count(array_keys($this->told('staff'), 'Order expiring soon')));
        $this->assertNotNull($unpaid->fresh()->shopper_reminded_at);
        $this->assertNotNull($cod->fresh()->staff_reminded_at);
    }

    public function test_without_a_firebase_key_everything_still_works_and_nothing_is_sent(): void
    {
        config(['fcm.credentials' => null]);
        $order = $this->guestOrder();
        app(WebOrderApproval::class)->reject($order, 'x');
        $this->assertSame('rejected', $order->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_a_firebase_error_never_breaks_an_order(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->firebase(fn () => throw new \Illuminate\Http\Client\ConnectionException('down'));
        $this->guestOrder();
        $this->assertSame(1, WebOrder::count());
        $this->assertSame(2, PushToken::count());
    }

    public function test_a_dead_token_is_removed(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->firebase(Http::response(['error' => ['details' => [['errorCode' => 'UNREGISTERED']]]], 404));
        $this->api('POST', 'orders', $this->payload())->assertCreated();
        $this->assertSame(0, PushToken::count());
    }

    public function test_a_switched_off_channel_is_not_pushed_but_is_still_listed(): void
    {
        $account = $this->account();
        $token = $this->token($account);
        $this->api('POST', 'devices', ['token' => $this->fcmToken('mine'), 'platform' => 'android', 'locale' => 'en'], $token)->assertOk();
        $this->api('POST', 'devices/settings', ['channels' => ['orders' => false]], $token)->assertOk();
        $this->api('POST', 'orders', $this->payload(), $token)->assertCreated();

        $this->assertSame([], $this->told('mine'));
        $this->api('GET', 'me/notifications', [], $token)->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('items.0.title', 'Order received');
        $this->api('POST', 'me/notifications/read', [], $token)->assertOk();
        $this->api('GET', 'me/notifications', [], $token)->assertJsonPath('unread', 0);
    }
}
