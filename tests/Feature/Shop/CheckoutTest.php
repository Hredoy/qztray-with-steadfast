<?php

namespace Tests\Feature\Shop;

use App\Models\CashLedgerEntry;
use App\Models\CustomerLedgerEntry;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WebOrder;
use App\Models\WebPaymentProof;
use App\Support\Erp\CheckoutSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $v;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.storefront' => true, 'features.storefront_checkout' => true]);
        Storage::fake('local');
        CheckoutSettings::save(['bkash' => '01700000001', 'delivery_inside' => 60, 'delivery_outside' => 120, 'cod_enabled' => true]);
        $this->v = $this->variant(100, 3);
    }

    private function variant(int $price, int $onHand, array $product = []): ProductVariant
    {
        $p = Product::create($product + ['name' => 'Drop', 'show_online' => true]);
        $v = $p->variants()->create(['sale_price' => $price, 'stock' => $onHand]);
        StockLevel::lockFor($v->id, Warehouse::default()->id);
        StockLevel::where('product_variant_id', $v->id)->update(['on_hand' => $onHand]);

        return $v;
    }

    private function payload(array $over = []): array
    {
        return $over + [
            'client_key' => (string) Str::uuid(), 'name' => 'Rahim', 'phone' => '01712345678', 'address' => 'Road 1', 'thana' => 'Kotwali', 'district' => 'Chattogram',
            'zone' => 'outside', 'payment_method' => 'bkash', 'trx_id' => 'ABC123', 'screenshot' => UploadedFile::fake()->image('pay.jpg'),
            'items' => [['variant_id' => $this->v->id, 'qty' => 2]],
        ];
    }

    public function test_an_order_waits_for_verification_and_touches_no_ledger(): void
    {
        $response = $this->post(route('shop.checkout.store'), $this->payload(['total' => 1, 'items' => [['variant_id' => $this->v->id, 'qty' => 2, 'price' => 1]]]));

        $order = WebOrder::firstOrFail();
        $response->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('pending', $order->status);
        $this->assertSame(320.0, (float) $order->total); // 2 x 100 + 120, whatever the browser claimed
        $this->assertSame(100.0, (float) $order->items->first()->unit_price);
        $proof = WebPaymentProof::firstOrFail();
        Storage::disk('local')->assertExists($proof->path);
        $this->assertSame('ABC123', $proof->trx_id);
        $this->assertSame([0, 0, 0, 0], [Invoice::count(), CashLedgerEntry::count(), CustomerLedgerEntry::count(), StockMovement::count()]);
        $this->get($response->headers->get('Location'))->assertOk()->assertInertia(fn ($p) => $p->component('shop/Order')->where('order.number', $order->number)->missing('order.phone'));
    }

    public function test_the_screenshot_can_be_sent_later(): void
    {
        $this->post(route('shop.checkout.store'), $this->payload(['screenshot' => null, 'items' => [['variant_id' => $this->v->id, 'qty' => 1]]]))->assertSessionHasNoErrors();
        $this->post(route('shop.checkout.store'), $this->payload(['screenshot' => null, 'payment_method' => 'cod', 'items' => [['variant_id' => $this->v->id, 'qty' => 1]]]))->assertSessionHasNoErrors();
        $this->assertSame(0, WebPaymentProof::count());
    }

    public function test_only_configured_payment_methods_are_accepted(): void
    {
        $this->post(route('shop.checkout.store'), $this->payload(['payment_method' => 'nagad']))->assertSessionHasErrors('payment_method');
        CheckoutSettings::save(['cod_enabled' => false]);
        $this->post(route('shop.checkout.store'), $this->payload(['payment_method' => 'cod']))->assertSessionHasErrors('payment_method');
    }

    public function test_only_images_are_accepted(): void
    {
        foreach ([UploadedFile::fake()->create('x.php', 10, 'application/x-php'), UploadedFile::fake()->create('x.svg', 10, 'image/svg+xml'), UploadedFile::fake()->image('big.jpg')->size(6000)] as $file) {
            $this->post(route('shop.checkout.store'), $this->payload(['screenshot' => $file]))->assertSessionHasErrors('screenshot');
        }
        $this->assertSame(0, WebOrder::count());
    }

    public function test_pending_orders_hold_stock(): void
    {
        $this->post(route('shop.checkout.store'), $this->payload())->assertSessionHasNoErrors();
        $this->post(route('shop.checkout.store'), $this->payload())->assertSessionHasErrors('items.0.qty');

        WebOrder::query()->update(['status' => 'rejected']);
        $this->post(route('shop.checkout.store'), $this->payload())->assertSessionHasNoErrors();
    }

    public function test_hidden_and_sold_out_items_cannot_be_ordered(): void
    {
        config(['features.preorder_enabled' => true]);
        foreach ([$this->variant(50, 5, ['show_online' => false]), $this->variant(50, 0)] as $v) {
            $this->post(route('shop.checkout.store'), $this->payload(['items' => [['variant_id' => $v->id, 'qty' => 1]]]))->assertSessionHasErrors('items.0.qty');
        }
    }

    public function test_a_double_submit_creates_one_order(): void
    {
        $data = $this->payload(['payment_method' => 'cod', 'items' => [['variant_id' => $this->v->id, 'qty' => 1]]]);
        $first = $this->post(route('shop.checkout.store'), $data)->headers->get('Location');
        $second = $this->post(route('shop.checkout.store'), $data)->headers->get('Location');

        $this->assertSame(1, WebOrder::count());
        $this->assertSame($first, $second);
    }

    public function test_quote_is_priced_on_the_server(): void
    {
        $this->postJson(route('shop.checkout.quote'), ['zone' => 'inside', 'items' => [['variant_id' => $this->v->id, 'qty' => 2]]])
            ->assertOk()->assertJsonPath('total', 260)->assertJsonPath('lines.0.unit_price', 100);
        $this->postJson(route('shop.checkout.quote'), ['zone' => 'inside', 'items' => [['variant_id' => $this->v->id, 'qty' => 9]]])->assertJsonValidationErrors('items.0.qty');
    }

    public function test_bots_and_wrong_links_get_nothing(): void
    {
        $this->post(route('shop.checkout.store'), $this->payload(['website' => 'spam']))->assertRedirect('/');
        $this->assertSame(0, WebOrder::count());
        $this->get('/o/'.str_repeat('a', 40))->assertNotFound();
    }

    public function test_checkout_is_off_by_its_own_flag(): void
    {
        config(['features.storefront_checkout' => false]);
        $this->get(route('shop.checkout'))->assertNotFound();
        $this->post(route('shop.checkout.store'), $this->payload())->assertNotFound();
    }

    public function test_staff_save_payment_numbers(): void
    {
        $this->actingAs($this->superAdmin());
        $data = ['bkash' => '01800000000', 'nagad' => '', 'bank' => str_repeat('ব', 200), 'delivery_inside' => 70, 'delivery_outside' => 130, 'cod_enabled' => false];
        $this->put(route('settings.storefront.update'), $data)->assertSessionHasNoErrors();

        $this->assertSame(['bkash', 'bank'], CheckoutSettings::methods());
        $this->assertSame(200, mb_strlen(CheckoutSettings::get()['bank']));
    }
}
