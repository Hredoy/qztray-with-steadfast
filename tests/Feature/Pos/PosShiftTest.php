<?php

namespace Tests\Feature\Pos;

use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\HeldSale;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\RegisterSession;
use App\Models\Role;
use App\Models\User;
use App\Services\CustomerLedgerService;
use App\Services\InventoryService;
use App\Services\Pos\RegisterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PosShiftTest extends TestCase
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

    public function test_a_sale_without_a_customer_must_be_paid_in_full(): void
    {
        $v = $this->variant(5);
        $this->open();

        $this->sell([['product_variant_id' => $v->id, 'qty' => 2]], [['amount' => 150, 'method' => 'cash']])->assertStatus(422)->assertJsonValidationErrors('payments');
        $this->assertSame(0, Invoice::count());
        $this->sell([['product_variant_id' => $v->id, 'qty' => 2]], [['amount' => 200, 'method' => 'cash']])->assertCreated();
    }

    public function test_a_known_customer_can_take_goods_on_credit(): void
    {
        $v = $this->variant(5);
        $c = Customer::create(['name' => 'Rina', 'phone' => '01711111111']);
        $this->open();

        $r = $this->sell([['product_variant_id' => $v->id, 'qty' => 2]], [['amount' => 50, 'method' => 'cash']], ['customer_id' => $c->id])->assertCreated()->json();

        $this->assertEquals([200.0, 50.0, 150.0], [$r['invoice']['total'], $r['invoice']['paid'], $r['invoice']['due']]);
        $inv = Invoice::findOrFail($r['invoice']['id']);
        $this->assertSame(['Rina', $c->id, 'partial'], [$inv->name, $inv->customer_id, $inv->payment_status]);
        $this->assertEquals(150.0, app(CustomerLedgerService::class)->balance($c));
    }

    public function test_pos_uses_the_normal_pricing_rules(): void
    {
        $v = $this->variant(5);
        Promotion::create(['name' => 'Ten off', 'value' => 10]);
        $this->open();

        $this->sell([['product_variant_id' => $v->id, 'qty' => 3]], [['amount' => 270, 'method' => 'cash']])->assertCreated();
        $this->assertEquals(270.0, Invoice::firstOrFail()->grand_total);                                                          // 300 - 10% promotion
    }

    public function test_pos_never_sells_goods_that_are_not_on_the_shelf(): void
    {
        $v = $this->variant(2);
        $this->open();
        $this->assertFalse(config('features.inventory_enforce'));    // even with oversell allowed elsewhere

        $this->sell([['product_variant_id' => $v->id, 'qty' => 3]], [['amount' => 300, 'method' => 'cash']])->assertStatus(422)->assertJsonValidationErrors('items');
        $this->sell([['product_variant_id' => $v->id, 'qty' => 2], ['product_variant_id' => $v->id, 'qty' => 1]], [['amount' => 300, 'method' => 'cash']])->assertStatus(422);   // the same variant on two lines adds up
        $this->assertSame(0, Invoice::count());
        $this->sell([['product_variant_id' => $v->id, 'qty' => 2]], [['amount' => 200, 'method' => 'cash']])->assertCreated();
    }

    public function test_hold_list_resume_and_discard(): void
    {
        $cart = ['items' => [['product_variant_id' => 1, 'name' => 'Tee', 'qty' => 2]], 'customer' => ['id' => 5, 'name' => 'Rina'], 'coupons' => ['EID']];

        $id = $this->postJson(route('pos.hold'), ['cart' => $cart, 'label' => 'Back soon', 'total' => 240])->assertCreated()->json('id');
        $this->postJson(route('pos.hold'), ['cart' => ['items' => []]])->assertStatus(422);
        $list = $this->getJson(route('pos.held'))->assertOk()->json();
        $this->assertSame([[$id, 'Back soon', 240.0, 1, 'Rina']], array_map(fn ($h) => [$h['id'], $h['label'], (float) $h['total'], $h['lines'], $h['customer']], $list));

        $this->postJson(route('pos.held.resume', $id))->assertOk()->assertJsonPath('cart.coupons.0', 'EID')->assertJsonPath('cart.items.0.qty', 2);
        $this->assertSame(0, HeldSale::count());                                    // resuming consumes the hold: it cannot be sold twice
        $this->postJson(route('pos.held.resume', $id))->assertNotFound();

        $again = $this->postJson(route('pos.hold'), ['cart' => $cart])->json('id');
        $this->deleteJson(route('pos.held.discard', $again))->assertOk();
        $this->assertSame(0, HeldSale::count());
    }

    public function test_holds_belong_to_their_cashier(): void
    {
        $cart = ['items' => [['product_variant_id' => 1, 'qty' => 1]]];
        $id = $this->postJson(route('pos.hold'), ['cart' => $cart])->json('id');
        $other = User::factory()->create();
        $other->roles()->attach(Role::where('name', 'cashier')->firstOrFail());

        $this->actingAs($other);
        $this->getJson(route('pos.held'))->assertExactJson([]);
        $this->postJson(route('pos.held.resume', $id))->assertForbidden();
        $this->deleteJson(route('pos.held.discard', $id))->assertForbidden();
        $this->assertSame(1, HeldSale::count());
    }

    public function test_closing_the_register_records_expected_cash_and_the_variance(): void
    {
        $v = $this->variant(10);
        $s = $this->open(500);
        $this->sell([['product_variant_id' => $v->id, 'qty' => 2]], [['amount' => 200, 'method' => 'cash']])->assertCreated();
        $this->sell([['product_variant_id' => $v->id, 'qty' => 1]], [['amount' => 100, 'method' => 'bkash']])->assertCreated();

        $sum = $this->getJson(route('pos.register.summary'))->assertOk()->json();
        $this->assertEquals([2, 300.0, 200.0, 700.0], [$sum['sales'], $sum['total'], $sum['cash_in'], $sum['expected_cash']]);   // 500 float + 200 cash (the bKash sale is not in the drawer)
        $this->assertEquals(['bkash' => 100.0, 'cash' => 200.0], $sum['by_method']);

        $this->post(route('pos.register.close'), ['counted_cash' => 690, 'notes' => 'short a tenner'])->assertSessionHas('success');

        $s->refresh();
        $this->assertFalse($s->isOpen());
        $this->assertEquals([700.0, 690.0, -10.0], [$s->expected_cash, $s->counted_cash, $s->variance]);
        $this->post(route('pos.register.close'), ['counted_cash' => 1])->assertStatus(422);        // nothing left to close
        $this->get(route('pos.index'))->assertInertia(fn (Assert $p) => $p->where('session', null));
        $this->sell([['product_variant_id' => $v->id, 'qty' => 1]], [['amount' => 100, 'method' => 'cash']])->assertStatus(422);   // sales need a new shift
    }

    public function test_cash_refunds_reduce_the_expected_drawer(): void
    {
        $v = $this->variant(10);
        $s = $this->open(100);
        $r = $this->sell([['product_variant_id' => $v->id, 'qty' => 2]], [['amount' => 200, 'method' => 'cash']])->json();
        Invoice::findOrFail($r['invoice']['id'])->payments()->create(['type' => 'refund', 'amount' => 60, 'method' => 'cash', 'paid_at' => now()]);

        $this->assertEquals(240.0, app(RegisterService::class)->summary($s)['expected_cash']);   // 100 + 200 - 60
    }

    public function test_customer_search(): void
    {
        Customer::create(['name' => 'Rina Akter', 'phone' => '01711111111']);
        Customer::create(['name' => 'Bela', 'phone' => '01722222222']);

        $this->getJson(route('pos.customers', ['q' => 'rin']))->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Rina Akter');
        $this->getJson(route('pos.customers', ['q' => '0172']))->assertJsonPath('0.name', 'Bela');
        $this->getJson(route('pos.customers', ['q' => 'r']))->assertExactJson([]);   // too short to search
    }
}
