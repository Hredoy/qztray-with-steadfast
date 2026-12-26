<?php

namespace Tests\Feature\Sales;

use App\Exceptions\IllegalFulfillmentTransition;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Services\InventoryService;
use App\Services\Sales\InvoiceFulfillment as F;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceFulfillmentTest extends TestCase
{
    use RefreshDatabase;

    private const ORDER = ['confirmed', 'fulfilling', 'shipped', 'delivered', 'returned', 'cancelled'];

    /** transition => states it is legal from */
    private const LEGAL = [
        'startFulfilling' => ['confirmed'],
        'ship' => ['fulfilling'],
        'deliver' => ['shipped'],
        'return' => ['shipped', 'delivered'],
        'cancel' => ['confirmed', 'fulfilling'],
    ];

    private function invoice(string $status, string $stock = 'none', int $qty = 2): array
    {
        static $n = 0;
        $v = ProductVariant::factory()->create();
        $inv = Invoice::create(['invoice_id' => 'F'.++$n, 'name' => 'A', 'phone' => '017', 'address' => 'D', 'cod' => 1, 'total' => 1]);
        $inv->forceFill(['fulfillment_status' => $status, 'stock_state' => $stock])->save();
        InvoiceItem::create(['invoice_id' => $inv->id, 'product_variant_id' => $v->id, 'name' => 'x', 'qty' => $qty]);
        if ($stock !== 'legacy' && $stock !== 'none') {
            $svc = app(InventoryService::class);
            $svc->move($v, 'purchase', 10, ['purchase', 1]);
            $stock === 'reserved' ? $svc->reserve($v, $qty) : null;
            if ($stock === 'deducted') {
                $svc->reserve($v, $qty);
                $svc->deduct($v, $qty);
            }
        }

        return [$inv, $v];
    }

    private function lvl(ProductVariant $v): array
    {
        $l = StockLevel::forVariant($v);

        return [$l->on_hand, $l->reserved];
    }

    public function test_every_legal_and_illegal_transition(): void
    {
        foreach (self::LEGAL as $transition => $froms) {
            foreach (self::ORDER as $state) {
                [$inv] = $this->invoice($state, 'legacy');
                $svc = app(F::class);
                if (in_array($state, $froms, true)) {
                    $svc->{$transition}($inv);
                    $this->assertDatabaseHas('invoice_events', ['invoice_id' => $inv->id, 'type' => 'fulfillment.'.$transition, 'from_state' => $state]);
                } else {
                    try {
                        $svc->{$transition}($inv);
                        $this->fail("$transition from $state should be illegal");
                    } catch (IllegalFulfillmentTransition $e) {
                        $this->assertStringContainsString($state, $e->getMessage());
                        $this->assertSame(0, $inv->events()->count());
                        $this->assertSame($state, $inv->fresh()->fulfillment_status);
                    }
                }
            }
        }
    }

    public function test_repeating_a_transition_is_rejected_and_does_not_double_move_stock(): void
    {
        [$inv, $v] = $this->invoice('fulfilling', 'reserved');
        app(F::class)->ship($inv);
        $this->assertSame([8, 0], $this->lvl($v));
        $this->expectException(IllegalFulfillmentTransition::class);
        try {
            app(F::class)->ship($inv);
        } finally {
            $this->assertSame([8, 0], $this->lvl($v));
        }
    }

    public function test_ship_deducts_reserved_stock(): void
    {
        [$inv, $v] = $this->invoice('fulfilling', 'reserved');
        $this->assertSame([10, 2], $this->lvl($v));
        $out = app(F::class)->ship($inv, ['courier' => 'x']);
        $this->assertSame([8, 0], $this->lvl($v));
        $this->assertSame('deducted', $out->stock_state);
        $this->assertSame(['courier' => 'x'], $inv->events()->first()->payload);
    }

    public function test_start_fulfilling_deducts_stock_and_ship_does_not_deduct_again(): void
    {
        [$inv, $v] = $this->invoice('confirmed', 'reserved');
        $this->assertSame([10, 2], $this->lvl($v));
        $out = app(F::class)->startFulfilling($inv);
        $this->assertSame([8, 0], $this->lvl($v));
        $this->assertSame('deducted', $out->stock_state);
        app(F::class)->ship($inv);
        $this->assertSame([8, 0], $this->lvl($v));
    }

    public function test_cancel_while_fulfilling_puts_deducted_stock_back(): void
    {
        [$inv, $v] = $this->invoice('confirmed', 'reserved');
        app(F::class)->startFulfilling($inv);
        app(F::class)->cancel($inv, 'oops');
        $this->assertSame([10, 0], $this->lvl($v));
        $this->assertSame('none', $inv->fresh()->stock_state);
    }

    private function owing(string $from, int $deliveryType): Invoice
    {
        [$inv] = $this->invoice($from, 'deducted');
        $inv->forceFill(['delivery_type' => $deliveryType, 'grand_total' => 240, 'paid_amount' => 40, 'due_amount' => 200, 'payment_status' => 'partial'])->save();

        return $inv;
    }

    public function test_courier_delivery_clears_the_due_as_collected(): void
    {
        $inv = $this->owing('shipped', 2);
        $out = app(F::class)->deliver($inv);
        $this->assertSame('paid', $out->payment_status);
        $this->assertEquals(0, $out->due_amount);
        $this->assertEquals(200, $inv->payments()->sum('amount'));
    }

    public function test_pickup_stays_due_until_payment_is_added(): void
    {
        $inv = app(F::class)->pickup($this->owing('fulfilling', 1));
        $this->assertEquals(200, $inv->due_amount);
        $this->assertSame('partial', $inv->payment_status);
        $this->assertSame(0, $inv->payments()->count());

        $account = \App\Models\CashAccount::create(['name' => 'Till', 'type' => 'cash_in_hand', 'current_balance' => 0]);
        $this->actingAs(\App\Models\User::factory()->create());
        $pay = fn ($amount) => $this->post(route('invoices.payments.store', $inv), ['amount' => $amount, 'method' => 'cash', 'cash_account_id' => $account->id]);

        $pay(201)->assertSessionHasErrors('amount');
        $pay(50)->assertSessionHasNoErrors();
        $this->assertEquals(150, $inv->fresh()->due_amount);
        $pay(150)->assertSessionHasNoErrors();
        $this->assertSame('paid', $inv->fresh()->payment_status);
        $this->assertEquals(200, $account->fresh()->current_balance);
        $pay(1)->assertSessionHasErrors('amount');

        $payment = $inv->payments()->orderBy('id')->first();
        $edit = fn ($amount) => $this->put(route('invoices.payments.update', [$inv, $payment]), ['amount' => $amount, 'method' => 'cash', 'cash_account_id' => $account->id]);
        $edit(51)->assertSessionHasErrors('amount');
        $edit(30)->assertSessionHasNoErrors();
        $this->assertEquals(20, $inv->fresh()->due_amount);
        $this->assertSame('partial', $inv->fresh()->payment_status);
        $this->assertEquals(180, $account->fresh()->current_balance);

        $payment->update(['method' => 'exchange']);
        $edit(10)->assertSessionHasErrors('amount');
    }

    public function test_payments_page_settles_dues_keeps_the_rest_as_advance_and_reverses(): void
    {
        $customer = \App\Models\Customer::create(['name' => 'A', 'phone' => '01700000009']);
        $account = \App\Models\CashAccount::create(['name' => 'Till', 'type' => 'cash_in_hand', 'current_balance' => 0]);
        $inv = $this->owing('delivered', 1);
        $inv->forceFill(['customer_id' => $customer->id])->save();
        $user = \App\Models\User::factory()->create();
        $this->actingAs($user);
        $balance = fn () => app(\App\Services\CustomerLedgerService::class)->balance($customer);

        $this->post(route('payments.store'), ['customer_id' => $customer->id, 'amount' => 300, 'method' => 'cash', 'cash_account_id' => $account->id])->assertSessionHasNoErrors();
        $this->assertEquals(0, $inv->fresh()->due_amount);
        $advance = \App\Models\InvoicePayment::where('type', 'advance')->firstOrFail();
        $this->assertEquals(100, $advance->amount);
        $this->get(route('payments.index', ['customer' => $customer->id]))->assertInertia(fn ($page) => $page->has('payments.data', 2));

        $this->put(route('payments.update', $advance), ['amount' => 60, 'method' => 'cash', 'cash_account_id' => $account->id])->assertSessionHasNoErrors();
        $this->assertEquals(260, $account->fresh()->current_balance);

        $this->delete(route('payments.destroy', $advance))->assertForbidden();
        \Illuminate\Support\Facades\Gate::before(fn () => true);
        $before = $balance();
        $this->delete(route('payments.destroy', $advance))->assertSessionHasNoErrors();
        $this->delete(route('payments.destroy', $inv->payments()->firstOrFail()))->assertSessionHasNoErrors();
        $this->assertEquals(200, $inv->fresh()->due_amount);
        $this->assertEquals(0, $account->fresh()->current_balance);
        $this->assertEquals($before + 260, $balance());
        $this->assertSame(0, \App\Models\InvoicePayment::count());
    }

    public function test_use_advance_moves_money_without_new_cash_and_delete_returns_it(): void
    {
        $customer = \App\Models\Customer::create(['name' => 'A', 'phone' => '01700000010']);
        $account = \App\Models\CashAccount::create(['name' => 'Till', 'type' => 'cash_in_hand', 'current_balance' => 0]);
        $this->actingAs(\App\Models\User::factory()->create());
        $ledger = app(\App\Services\CustomerLedgerService::class);
        $this->post(route('payments.store'), ['customer_id' => $customer->id, 'amount' => 250, 'method' => 'cash', 'cash_account_id' => $account->id]);
        $inv = $this->owing('delivered', 1);
        $inv->forceFill(['customer_id' => $customer->id])->save();
        $balance = $ledger->balance($customer);

        $this->post(route('payments.apply-advance'), ['customer_id' => $customer->id, 'invoice_id' => $inv->id])->assertSessionHasNoErrors();
        $this->assertEquals(0, $inv->fresh()->due_amount);
        $this->assertEquals(50, $ledger->availableAdvance($customer->id));
        $this->assertEquals(250, $account->fresh()->current_balance);
        $this->assertEquals($balance, $ledger->balance($customer));
        $this->artisan('erp:backfill-customer-ledger --apply')->assertSuccessful();
        $this->assertEquals($balance + 240, $ledger->balance($customer)); // adds the missing sale only, no second credit

        // Removal returns the money to whoever paid the advance, even if the invoice was moved since.
        $inv->forceFill(['customer_id' => \App\Models\Customer::create(['name' => 'B', 'phone' => '01700000011'])->id])->save();

        \Illuminate\Support\Facades\Gate::before(fn () => true);
        $this->delete(route('payments.destroy', $inv->payments()->firstOrFail()))->assertSessionHasNoErrors();
        $this->assertEquals(200, $inv->fresh()->due_amount);
        $this->assertEquals(250, $ledger->availableAdvance($customer->id));
        $this->assertEquals(250, $account->fresh()->current_balance);
    }

    public function test_mobile_app_collects_and_removes_payments(): void
    {
        $user = \App\Models\User::factory()->create();
        \App\Models\ApiToken::create(['user_id' => $user->id, 'name' => 't', 'token_hash' => hash('sha256', 'tok')]);
        $account = \App\Models\CashAccount::create(['name' => 'Till', 'type' => 'cash_in_hand', 'current_balance' => 0]);
        $inv = $this->owing('delivered', 1);
        $pay = ['amount' => 80, 'method' => 'cash', 'cash_account_id' => $account->id];

        $this->getJson('/api/mobile/payments')->assertUnauthorized();
        $this->withToken('tok')->postJson("/api/mobile/invoices/{$inv->id}/payments", ['amount' => 999] + $pay)->assertStatus(422);
        $this->withToken('tok')->postJson("/api/mobile/invoices/{$inv->id}/payments", $pay)->assertOk()->assertJsonPath('message', 'Payment recorded.');
        $data = $this->withToken('tok')->getJson("/api/mobile/payments?invoice_id={$inv->id}")->assertOk()
            ->assertJsonPath('dues.0.due', 120)->assertJsonPath('payments.0.can_delete', false)->json();
        $this->withToken('tok')->deleteJson('/api/mobile/payments/'.$data['payments'][0]['id'])->assertForbidden();
        $this->assertEquals(80, $account->fresh()->current_balance);
    }

    public function test_customer_list_shows_and_filters_dues(): void
    {
        $owes = \App\Models\Customer::create(['name' => 'Owes', 'phone' => '01700000001']);
        \App\Models\Customer::create(['name' => 'Clear', 'phone' => '01700000002']);
        $this->owing('delivered', 1)->forceFill(['customer_id' => $owes->id])->save();
        $this->actingAs(\App\Models\User::factory()->create());

        $this->get(route('customers.index', ['due' => 1]))->assertInertia(fn ($page) => $page
            ->has('customers.data', 1)->where('customers.data.0.name', 'Owes')->where('totalDue', 200));
    }

    public function test_cancel_releases_reservation(): void
    {
        [$inv, $v] = $this->invoice('confirmed', 'reserved');
        app(F::class)->cancel($inv, 'changed mind');
        $this->assertSame([10, 0], $this->lvl($v));
        $this->assertSame('none', $inv->fresh()->stock_state);
        $this->assertSame('changed mind', $inv->events()->first()->payload['reason']);
    }

    public function test_return_restocks_with_sale_return_movement(): void
    {
        [$inv, $v] = $this->invoice('delivered', 'deducted');
        $this->assertSame([8, 0], $this->lvl($v));
        app(F::class)->return($inv, 'damaged box');
        $this->assertSame([10, 0], $this->lvl($v));
        $this->assertDatabaseHas('stock_movements', ['product_variant_id' => $v->id, 'type' => 'sale_return', 'qty' => 2]);
    }

    public function test_legacy_invoice_changes_status_without_inventory_effects(): void
    {
        [$inv, $v] = $this->invoice('fulfilling', 'legacy');
        app(F::class)->ship($inv);
        app(F::class)->return($inv);
        $this->assertSame('returned', $inv->fresh()->fulfillment_status);
        $this->assertSame(0, \DB::table('stock_movements')->where('product_variant_id', $v->id)->count());
    }

    public function test_legacy_status_values_and_null_are_mapped(): void
    {
        $svc = app(F::class);
        [$a] = $this->invoice('processing', 'legacy');
        $this->assertSame('fulfilling', $svc->current($a));
        [$b] = $this->invoice('canceled', 'legacy');
        $this->assertSame('cancelled', $svc->current($b));
        [$c] = $this->invoice('confirmed', 'legacy');
        $c->forceFill(['fulfillment_status' => null, 'delivery_status' => 'delivered'])->save();
        $this->assertSame('delivered', $svc->current($c));
        $c->forceFill(['delivery_status' => null, 'stead_fast_id' => '9'])->save();
        $this->assertSame('shipped', $svc->current($c));
    }

    public function test_invariants_hold_after_full_flow(): void
    {
        [$inv] = $this->invoice('confirmed', 'reserved');
        $svc = app(F::class);
        $svc->startFulfilling($inv);
        $svc->ship($inv);
        $svc->deliver($inv);
        $svc->return($inv);
        $this->artisan('erp:check-invariants')->assertExitCode(0);
    }
}
