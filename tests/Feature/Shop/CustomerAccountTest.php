<?php

namespace Tests\Feature\Shop;

use App\Models\CustomerAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Models\WebOrder;
use App\Support\Erp\CheckoutSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $v;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.storefront' => true, 'features.storefront_checkout' => true]);
        CheckoutSettings::save(['bkash' => '01700000001', 'delivery_inside' => 60, 'delivery_outside' => 120, 'cod_enabled' => true]);
        $this->v = Product::create(['name' => 'Drop', 'show_online' => true])->variants()->create(['sale_price' => 100, 'stock' => 50]);
        StockLevel::lockFor($this->v->id, Warehouse::default()->id);
        StockLevel::where('product_variant_id', $this->v->id)->update(['on_hand' => 50]);
    }

    private function order(string $phone = '01712345678'): string
    {
        $url = $this->post(route('shop.checkout.store'), [
            'client_key' => (string) Str::uuid(), 'name' => 'Rahim', 'phone' => $phone, 'address' => 'Road 1', 'thana' => 'Kotwali', 'district' => 'Chattogram',
            'zone' => 'inside', 'payment_method' => 'cod', 'items' => [['variant_id' => $this->v->id, 'qty' => 1]],
        ])->assertSessionHasNoErrors()->headers->get('Location');

        return (string) strtok($url, '?');
    }

    private function register(string $phone = '01712345678')
    {
        return $this->post('/account/register', ['name' => 'Rahim', 'phone' => $phone, 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1']);
    }

    public function test_an_order_link_adds_that_order_and_nothing_else(): void
    {
        $victim = $this->order();
        $second = $this->order('+8801712345678');
        // Someone else registers the number and places their own order under it.
        $this->register()->assertRedirect('/account');
        $this->get('/account')->assertOk()->assertInertia(fn ($p) => $p->where('orders.data', []));
        $mine = $this->order();

        $this->post('/account/claim', ['link' => $mine])->assertSessionHasNoErrors();
        $this->get('/account')->assertInertia(fn ($p) => $p->has('orders.data', 1));
        $this->post('/account/claim', ['link' => $this->order('01812345678')])->assertSessionHasErrors('link');

        $this->post('/account/claim', ['link' => $victim])->assertSessionHasNoErrors();
        $this->get('/account')->assertInertia(fn ($p) => $p->has('orders.data', 3)); // + the 018 one placed while signed in
        $this->assertNull(WebOrder::where('token_hash', hash('sha256', basename($second)))->value('account_id'));
    }

    public function test_a_disabled_or_reset_login_is_signed_out_on_public_pages_too(): void
    {
        $this->register();
        CustomerAccount::firstOrFail()->forceFill(['password' => 'something-else-9'])->save();
        $this->app['auth']->forgetGuards();

        $this->get('/checkout')->assertInertia(fn ($p) => $p->where('customer', null));
        $this->assertGuest('customer');
    }

    public function test_a_signed_in_shopper_sees_and_cancels_their_own_orders_only(): void
    {
        $this->order('01812345678');
        $other = WebOrder::first();
        $this->register();
        $this->order('01912345678');
        $mine = WebOrder::latest('id')->first();

        $this->get('/account')->assertInertia(fn ($p) => $p->has('orders.data', 1)->where('orders.data.0.can_cancel', true));
        $this->post("/account/orders/{$other->id}/cancel")->assertNotFound();
        $this->post("/account/orders/{$mine->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame(['pending', 'cancelled'], [$other->fresh()->status, $mine->fresh()->status]);
        $this->get('/account/payments')->assertOk();
        $this->get('/account/profile')->assertOk();
    }

    public function test_favourites(): void
    {
        $this->post("/account/favourites/{$this->v->product_id}")->assertRedirect(route('shop.account.login'));
        $this->register();
        $this->get('/account/favourites')->assertInertia(fn ($p) => $p->has('favourites', 1));
        $this->post("/account/favourites/{$this->v->product_id}");
        $this->get('/account/favourites')->assertInertia(fn ($p) => $p->has('favourites', 0));
    }

    public function test_a_shopper_is_not_staff_and_staff_are_not_shoppers(): void
    {
        $this->register();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/web-orders')->assertRedirect('/login');
        Auth::guard('customer')->logout();
        $this->actingAs($this->superAdmin())->get('/account')->assertRedirect(route('shop.account.login'));
    }

    public function test_guessing_a_password_is_slowed_down(): void
    {
        $this->register();
        $this->post('/account/logout');
        foreach (range(1, 5) as $i) {
            $this->post('/account/login', ['phone' => '01712345678', 'password' => 'wrong-'.$i])->assertSessionHasErrors('phone');
        }
        $this->post('/account/login', ['phone' => '01712345678', 'password' => 'secret-pass-1'])->assertSessionHasErrors('phone');
        $this->assertGuest('customer');
    }

    public function test_staff_can_reset_a_password_and_switch_a_login_off(): void
    {
        $this->register();
        $account = CustomerAccount::firstOrFail();
        $old = $account->password;
        $this->actingAs($this->superAdmin(), 'web')->post("/web-orders/accounts/{$account->id}/reset")->assertSessionHas('success');
        $this->assertNotSame($old, $account->fresh()->password);
        Auth::shouldUse('web');
        // The shopper's old session no longer works.
        $this->app['auth']->forgetGuards();
        $this->get('/account')->assertRedirect(route('shop.account.login'));

        $this->actingAs($this->superAdmin(), 'web')->post("/web-orders/accounts/{$account->id}/toggle");
        $this->assertFalse($account->fresh()->active);
        $this->get('/web-orders/accounts')->assertOk();
    }

    public function test_switching_a_login_off_and_on_does_not_revive_an_app_token(): void
    {
        $this->register();
        $account = CustomerAccount::firstOrFail();
        $plain = \App\Models\CustomerToken::issue($account);
        $staff = $this->superAdmin();
        $this->actingAs($staff, 'web')->post("/web-orders/accounts/{$account->id}/toggle");
        $this->actingAs($staff, 'web')->post("/web-orders/accounts/{$account->id}/toggle");

        $this->assertTrue($account->fresh()->active);
        $this->assertNull(\App\Models\CustomerToken::findValid($plain));
    }
}
