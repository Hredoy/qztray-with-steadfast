<?php

namespace Tests\Feature\Shop;

use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\Role;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WebOrder;
use App\Support\Erp\CheckoutSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebOrderApprovalTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $v;

    private CashAccount $box;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.storefront' => true, 'features.storefront_checkout' => true]);
        Storage::fake('local');
        CheckoutSettings::save(['bkash' => '01700000001', 'delivery_inside' => 60, 'delivery_outside' => 120]);
        $p = Product::create(['name' => 'Drop', 'show_online' => true]);
        $this->v = $p->variants()->create(['sale_price' => 100, 'stock' => 5]);
        StockLevel::lockFor($this->v->id, Warehouse::default()->id);
        StockLevel::where('product_variant_id', $this->v->id)->update(['on_hand' => 5]);
        $this->box = CashAccount::create(['name' => 'bKash', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
        $this->staff = $this->superAdmin();
    }

    private function order(array $over = []): WebOrder
    {
        $this->post(route('shop.checkout.store'), $over + [
            'client_key' => (string) Str::uuid(), 'name' => 'Rahim', 'phone' => '01712345678', 'address' => 'Road 1', 'thana' => 'Kotwali', 'district' => 'Chattogram',
            'zone' => 'inside', 'payment_method' => 'bkash', 'trx_id' => 'TRX1', 'screenshot' => UploadedFile::fake()->image('pay.jpg'),
            'items' => [['variant_id' => $this->v->id, 'qty' => 2]],
        ])->assertSessionHasNoErrors();

        return WebOrder::latest('id')->firstOrFail();
    }

    private function approve(WebOrder $o, float $amount = 260, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->staff)->post(route('web-orders.approve', $o), ['amount' => $amount, 'cash_account_id' => $this->box->id]);
    }

    private function level(): StockLevel
    {
        return StockLevel::where('product_variant_id', $this->v->id)->firstOrFail();
    }

    public function test_approval_creates_one_paid_invoice(): void
    {
        $o = $this->order();
        $this->approve($o)->assertSessionHasNoErrors();
        $this->approve($o->fresh())->assertSessionHasErrors('order');

        $this->assertSame(1, Invoice::count());
        $inv = Invoice::with('payments')->first();
        $this->assertSame([260.0, 260.0, 0.0], [(float) $inv->grand_total, (float) $inv->paid_amount, (float) $inv->due_amount]);
        $this->assertSame('TRX1', $inv->payments[0]->ref);
        $this->assertSame(1, CashLedgerEntry::count());
        $this->assertSame(2, $this->level()->reserved);
        $this->assertSame(Customer::matchingPhone('01712345678')->id, $inv->customer_id);
        $this->assertSame(['approved', $inv->id], [$o->fresh()->status, $o->fresh()->invoice_id]);
        $this->assertSame('approved', $o->proofs()->first()->status);
    }

    public function test_thana_and_district_are_optional(): void
    {
        $o = $this->order(['thana' => '', 'district' => '']);
        $this->assertSame(['', ''], [$o->thana, $o->district]);

        $this->approve($o)->assertSessionHasNoErrors();
        $this->assertSame('Road 1', Invoice::firstOrFail()->address);
    }

    public function test_locked_prices_survive_price_and_promotion_changes(): void
    {
        $promo = Promotion::create(['name' => 'Ten off', 'kind' => 'order', 'value_type' => 'fixed', 'value' => 10]);
        $o = $this->order();
        $this->assertSame(250.0, (float) $o->total);
        $promo->update(['active' => false]);
        $this->v->update(['sale_price' => 500]);

        $clerk = User::factory()->create(); // no prices.edit
        $role = Role::create(['name' => 'clerk']);
        $role->permissions()->sync(\App\Models\Permission::where('name', 'web_orders.manage')->pluck('id'));
        $clerk->roles()->attach($role);
        $this->approve($o, 250, $clerk)->assertSessionHasNoErrors();

        $this->assertSame(250.0, (float) Invoice::first()->grand_total);
        $this->assertSame(1, PromotionRedemption::where('promotion_id', $promo->id)->count());
    }

    public function test_less_money_leaves_a_due_and_more_is_refused(): void
    {
        $o = $this->order();
        $this->approve($o, 500)->assertSessionHasErrors('payments');
        $this->assertSame([0, 'pending'], [Invoice::count(), $o->fresh()->status]);
        $this->approve($o, 0)->assertSessionHasErrors('amount');
        $this->approve($o, 60)->assertSessionHasNoErrors();
        $this->assertSame(200.0, (float) Invoice::first()->due_amount);
    }

    public function test_cash_on_delivery_with_nothing_to_prepay_is_approved_without_money(): void
    {
        CheckoutSettings::save(['delivery_inside' => 0, 'delivery_outside' => 0]);
        $o = $this->order(['payment_method' => 'cod', 'screenshot' => null]);
        $this->actingAs($this->staff)->post(route('web-orders.approve', $o))->assertSessionHasNoErrors();
        $this->assertSame([200.0, 0], [(float) Invoice::first()->due_amount, CashLedgerEntry::count()]);
    }

    public function test_approval_fails_when_the_stock_is_gone(): void
    {
        $o = $this->order();
        StockLevel::where('product_variant_id', $this->v->id)->update(['reserved' => 4]);
        $this->approve($o)->assertSessionHasErrors('order');
        $this->assertSame([0, 'pending'], [Invoice::count(), $o->fresh()->status]);
    }

    public function test_reject_needs_a_reason_and_frees_the_stock(): void
    {
        $o = $this->order();
        $this->actingAs($this->staff)->post(route('web-orders.reject', $o))->assertSessionHasErrors('reason');
        $this->post(route('web-orders.reject', $o), ['reason' => 'No money received'])->assertSessionHasNoErrors();

        $this->assertSame(['rejected', 'No money received'], [$o->fresh()->status, $o->fresh()->reject_reason]);
        $this->assertSame([0, 0, 0], [Invoice::count(), CashLedgerEntry::count(), $this->level()->reserved]);
        $this->approve($o->fresh())->assertSessionHasErrors('order');
        $this->order(['items' => [['variant_id' => $this->v->id, 'qty' => 5]]]);
    }

    public function test_only_permitted_staff_see_orders_and_screenshots(): void
    {
        $o = $this->order();
        $proof = route('web-orders.proof', [$o, $o->proofs()->first()]);
        $this->get($proof)->assertRedirect(route('login'));
        $plain = User::factory()->create();
        $plain->roles()->detach();
        $this->actingAs($plain)->get($proof)->assertForbidden();
        $this->get(route('web-orders.index'))->assertForbidden();
        $this->actingAs($this->staff)->get($proof)->assertOk();
        $this->get(route('web-orders.proof', [$this->order(), $o->proofs()->first()]))->assertNotFound();
    }

    public function test_a_reused_transaction_id_is_flagged(): void
    {
        $first = $this->order();
        $second = $this->order(['items' => [['variant_id' => $this->v->id, 'qty' => 1]]]);

        $this->actingAs($this->staff)->get(route('web-orders.show', $second))->assertInertia(fn ($p) => $p
            ->component('web-orders/Show')->where('order.proofs.0.duplicates', [$first->number]));
        $this->get(route('web-orders.index'))->assertInertia(fn ($p) => $p->component('web-orders/Index')->has('orders.data', 2)->where('webOrdersPending', 2));
    }

    public function test_the_app_can_read_approve_and_reject_orders(): void
    {
        $o = $this->order();
        $second = $this->order(['phone' => '01812345678', 'items' => [['variant_id' => $this->v->id, 'qty' => 1]]]);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/mobile/web-orders')->assertUnauthorized();

        $this->staff->apiTokens()->create(['name' => 't', 'token_hash' => hash('sha256', 'tok')]);
        $app = $this->withToken('tok');
        $app->getJson('/api/mobile/web-orders')->assertOk()->assertJsonCount(2, 'data');
        $app->getJson("/api/mobile/web-orders/{$o->id}")->assertOk()->assertJsonPath('order.number', $o->number)->assertJsonPath('order.proofs.0.url', "/api/mobile/web-orders/{$o->id}/proofs/{$o->proofs()->first()->id}");
        $app->get("/api/mobile/web-orders/{$o->id}/proofs/{$o->proofs()->first()->id}")->assertOk();
        $app->postJson("/api/mobile/web-orders/{$o->id}/approve", ['amount' => 260, 'cash_account_id' => $this->box->id])->assertOk()->assertJsonStructure(['invoice_id']);
        $app->postJson("/api/mobile/web-orders/{$second->id}/reject", ['reason' => 'No money'])->assertOk();
        $this->assertSame(['approved', 'rejected'], [$o->fresh()->status, $second->fresh()->status]);
    }

    public function test_a_phone_left_unused_for_two_months_must_sign_in_again(): void
    {
        $this->staff->apiTokens()->create(['name' => 't', 'token_hash' => hash('sha256', 'tok')]);
        $this->travel(61)->days();
        $this->withToken('tok')->getJson('/api/mobile/web-orders')->assertUnauthorized();
    }
}
