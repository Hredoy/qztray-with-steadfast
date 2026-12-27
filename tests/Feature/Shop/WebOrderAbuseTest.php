<?php

namespace Tests\Feature\Shop;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Models\WebOrder;
use App\Support\Erp\CheckoutSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebOrderAbuseTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $v;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.storefront' => true, 'features.storefront_checkout' => true]);
        Storage::fake('local');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        CheckoutSettings::save(['bkash' => '01700000001', 'delivery_inside' => 60, 'delivery_outside' => 120]);
        $this->v = Product::create(['name' => 'Drop', 'show_online' => true])->variants()->create(['sale_price' => 100, 'stock' => 20]);
        StockLevel::lockFor($this->v->id, Warehouse::default()->id);
        StockLevel::where('product_variant_id', $this->v->id)->update(['on_hand' => 20]);
    }

    private function place(array $over = [], int $qty = 1)
    {
        return $this->post(route('shop.checkout.store'), $over + [
            'client_key' => (string) Str::uuid(), 'name' => 'Rahim', 'phone' => '01712345678', 'address' => 'Road 1', 'thana' => 'Kotwali', 'district' => 'Chattogram',
            'zone' => 'inside', 'payment_method' => 'cod', 'items' => [['variant_id' => $this->v->id, 'qty' => $qty]],
        ]);
    }

    private function coupon(): Promotion
    {
        return Promotion::create(['name' => 'Once', 'code' => 'ONCE', 'kind' => 'order', 'value_type' => 'fixed', 'value' => 10, 'usage_limit' => 1]);
    }

    public function test_a_waiting_order_uses_up_a_limited_coupon(): void
    {
        $this->coupon();
        $this->place(['coupon' => 'ONCE'])->assertSessionHasNoErrors();
        $this->place(['coupon' => 'ONCE', 'phone' => '01812345678'])->assertSessionHasErrors('coupon');

        WebOrder::query()->update(['status' => 'rejected']);
        $this->place(['coupon' => 'ONCE', 'phone' => '01812345678'])->assertSessionHasNoErrors();
    }

    public function test_approval_refuses_a_coupon_that_has_since_been_used_up(): void
    {
        $promo = $this->coupon();
        $this->place(['coupon' => 'ONCE'])->assertSessionHasNoErrors();
        PromotionRedemption::create(['promotion_id' => $promo->id, 'amount' => 10]);

        $this->actingAs($this->superAdmin())->post(route('web-orders.approve', WebOrder::first()))->assertSessionHasErrors('order');
        $this->assertSame('pending', WebOrder::first()->status);
    }

    public function test_one_phone_number_can_have_three_waiting_orders(): void
    {
        foreach (range(1, 3) as $i) {
            $this->place()->assertSessionHasNoErrors();
        }
        foreach (['+880 1712-345678', '008801712345678', '1712345678'] as $sameNumber) {
            $this->place(['phone' => $sameNumber])->assertSessionHasErrors('phone');
        }
        $this->place(['phone' => '01812345678'])->assertSessionHasNoErrors();
    }

    public function test_an_order_nobody_decided_releases_its_stock_after_a_day(): void
    {
        $this->coupon();
        $this->place(['coupon' => 'ONCE'], 10)->assertSessionHasNoErrors();
        $this->place(['payment_method' => 'bkash', 'screenshot' => UploadedFile::fake()->image('p.jpg'), 'phone' => '01812345678'], 10)->assertSessionHasNoErrors();
        $this->place(['phone' => '01912345678'])->assertSessionHasErrors('items.0.qty');

        $this->travel(25)->hours();
        $this->place(['phone' => '01912345678', 'coupon' => 'ONCE'], 10)->assertSessionHasNoErrors();
        $this->place(['phone' => '01612345678'], 10)->assertSessionHasNoErrors();
        // The old order may not be approved over the stock the new ones now hold.
        $this->actingAs($this->superAdmin())->post(route('web-orders.approve', WebOrder::first()))->assertSessionHasErrors('order');
    }

    public function test_sending_payment_in_time_starts_the_approval_window(): void
    {
        $url = $this->place(['payment_method' => 'bkash'], 10)->headers->get('Location');
        $token = basename(parse_url($url, PHP_URL_PATH));
        $pay = fn () => $this->post("/o/{$token}/pay", ['payment_method' => 'bkash', 'screenshot' => UploadedFile::fake()->image('p.jpg')]);
        $this->get("/o/{$token}")->assertInertia(fn ($p) => $p->where('order.can_pay', true)->where('order.expired', false)->whereNot('order.pay_by', null));

        $this->travel(23)->hours();
        $pay()->assertSessionHasNoErrors();
        $this->assertSame((float) WebOrder::first()->total, (float) WebOrder::first()->proofs()->first()->claimed_amount);
        $pay()->assertSessionHasErrors('screenshot');

        $this->travel(23)->hours();
        $this->assertTrue(WebOrder::first()->isHolding());
        $this->travel(2)->hours();
        $this->assertFalse(WebOrder::first()->isHolding());
    }

    public function test_payment_after_the_hold_ran_out_is_refused(): void
    {
        $url = $this->place(['payment_method' => 'bkash'])->headers->get('Location');
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->travel(25)->hours();

        $this->post("/o/{$token}/pay", ['payment_method' => 'bkash', 'screenshot' => UploadedFile::fake()->image('p.jpg')])->assertSessionHasErrors('screenshot');
        $this->get("/o/{$token}")->assertInertia(fn ($p) => $p->where('order.expired', true)->where('order.can_pay', false));
    }
}
