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

    public function test_an_unpaid_cash_order_stops_holding_after_a_day_but_a_paid_one_does_not(): void
    {
        $this->coupon();
        $this->place(['coupon' => 'ONCE'], 10)->assertSessionHasNoErrors();
        $this->place(['payment_method' => 'bkash', 'screenshot' => UploadedFile::fake()->image('p.jpg'), 'phone' => '01812345678'], 10)->assertSessionHasNoErrors();
        $this->place(['phone' => '01912345678'])->assertSessionHasErrors('items.0.qty');

        $this->travel(25)->hours();
        $this->place(['phone' => '01912345678', 'coupon' => 'ONCE'], 10)->assertSessionHasNoErrors();
        $this->place(['phone' => '01612345678'])->assertSessionHasErrors('items.0.qty');
    }
}
