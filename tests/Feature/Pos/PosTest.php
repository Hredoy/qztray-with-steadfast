<?php

namespace Tests\Feature\Pos;

use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\HeldSale;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RegisterSession;
use App\Models\Role;
use App\Models\StockLevel;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Pos\RegisterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PosTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private CashAccount $drawer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cashier = User::factory()->create();
        $this->cashier->roles()->attach(Role::where('name', 'cashier')->firstOrFail());
        $this->drawer = CashAccount::create(['name' => 'Till', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
        $this->actingAs($this->cashier);
    }

    private function variant(int $stock, float $price = 100): ProductVariant
    {
        $v = ProductVariant::create(['product_id' => Product::create(['name' => 'Tee'.uniqid()])->id, 'variant_name' => 'M', 'sku' => 'T'.uniqid(), 'sale_price' => $price, 'last_cost' => 60, 'stock' => 0]);
        $stock && app(InventoryService::class)->move($v, 'adjust', $stock);

        return $v;
    }

    private function open(float $float = 500): RegisterSession
    {
        $this->post(route('pos.register.open'), ['cash_account_id' => $this->drawer->id, 'opening_float' => $float])->assertSessionHasNoErrors();

        return RegisterSession::latest('id')->firstOrFail();
    }

    private function sell(array $items, array $payments, array $extra = [])
    {
        return $this->postJson(route('pos.checkout'), array_merge(['items' => $items, 'payments' => $payments], $extra));
    }

    public function test_the_screen_needs_the_pos_permission(): void
    {
        $this->get(route('pos.index'))->assertOk();
        $this->actingAs(User::factory()->create());
        $this->get(route('pos.index'))->assertForbidden();
        $this->postJson(route('pos.checkout'), [])->assertForbidden();
    }

    public function test_screen_props_with_and_without_an_open_register(): void
    {
        $this->get(route('pos.index'))->assertInertia(fn (Assert $p) => $p->component('pos/Index')->where('session', null)->has('accounts')->where('heldCount', 0)->has('sale.tax'));
        $s = $this->open();
        $this->get(route('pos.index'))->assertInertia(fn (Assert $p) => $p->where('session.id', $s->id)->where('session.opening_float', 500)->where('session.sales', 0));
    }

    public function test_one_open_register_per_cashier_and_validation(): void
    {
        $this->open();
        $this->post(route('pos.register.open'), ['cash_account_id' => $this->drawer->id, 'opening_float' => 10])->assertSessionHasErrors('register');
        $this->post(route('pos.register.open'), ['cash_account_id' => 999, 'opening_float' => -1])->assertSessionHasErrors(['cash_account_id', 'opening_float']);
        $this->assertSame(1, RegisterSession::count());

        $other = User::factory()->create();
        $other->roles()->attach(Role::where('name', 'cashier')->firstOrFail());
        $this->actingAs($other)->post(route('pos.register.open'), ['cash_account_id' => $this->drawer->id, 'opening_float' => 0])->assertSessionHasNoErrors();   // another cashier can have their own
        $this->assertSame(2, RegisterSession::count());
    }

    public function test_selling_needs_an_open_register(): void
    {
        $v = $this->variant(5);

        $this->sell([['product_variant_id' => $v->id, 'qty' => 1]], [['amount' => 100, 'method' => 'cash']])->assertStatus(422);
        $this->assertSame(0, Invoice::count());
    }

    public function test_checkout_creates_a_delivered_sale_with_split_payments_and_change(): void
    {
        $v = $this->variant(10);
        $session = $this->open();
        $bkash = CashAccount::create(['name' => 'bKash', 'type' => 'mobile_banking', 'opening_balance' => 0, 'current_balance' => 0]);

        $r = $this->sell([['product_variant_id' => $v->id, 'qty' => 3]], [['amount' => 200, 'method' => 'cash'], ['amount' => 100, 'method' => 'bkash', 'cash_account_id' => $bkash->id]], ['cash_tendered' => 500])
            ->assertCreated()->json();

        $inv = Invoice::findOrFail($r['invoice']['id']);
        $this->assertEquals([300.0, 300.0, 0.0], [$r['invoice']['total'], $r['invoice']['paid'], $r['invoice']['due']]);
        $this->assertEquals(300.0, $r['change']);                                                                         // 500 tendered - 200 cash applied
        $this->assertSame(['delivered', 'paid', 'normal', $session->id], [$inv->fulfillment_status, $inv->payment_status, $inv->sale_type, $inv->register_session_id]);
        $this->assertSame('Walk-in customer', $inv->name);
        $this->assertSame(2, $inv->payments()->count());
        $this->assertSame($this->drawer->id, $inv->payments()->where('method', 'cash')->first()->cash_account_id);     // cash always goes to the shift's drawer
        $this->assertEquals(200.0, $this->drawer->fresh()->current_balance);
        $this->assertEquals(100.0, $bkash->fresh()->current_balance);
        $l = StockLevel::where('product_variant_id', $v->id)->firstOrFail();
        $this->assertSame([7, 0], [$l->on_hand, $l->reserved]);                                                           // stock deducted
        $this->assertSame(['created', 'fulfillment.startFulfilling', 'fulfillment.ship', 'fulfillment.deliver'], $inv->events()->orderBy('id')->pluck('type')->all());
        $this->assertStringContainsString('/print/document/thermal', $r['receipt_url']);
    }
}
