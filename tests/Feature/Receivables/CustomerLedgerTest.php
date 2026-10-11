<?php

namespace Tests\Feature\Receivables;

use App\Models\BusinessSetting;
use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CustomerLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerLedgerTest extends TestCase
{
    use RefreshDatabase;

    private function variant(): ProductVariant
    {
        return ProductVariant::create(['product_id' => Product::create(['name' => 'Tee'])->id, 'variant_name' => 'M', 'sku' => 'T'.uniqid(), 'sale_price' => 100, 'last_cost' => 60, 'stock' => 0]);
    }

    private function customer(float $limit = 0): Customer
    {
        $g = CustomerGroup::create(['name' => 'G'.uniqid(), 'credit_limit' => $limit, 'terms_days' => 30]);

        return Customer::create(['name' => 'C', 'phone' => '017'.random_int(1000000, 9999999), 'customer_group_id' => $g->id]);
    }

    private function cash(): CashAccount
    {
        return CashAccount::create(['name' => 'Cash', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
    }

    private function sell(Customer $c, int $qty, array $extra = [])
    {
        $v = $this->variant();

        return $this->actingAs(User::factory()->create())->post(route('invoices.store'), [
            'name' => 'a', 'phone' => '01700000000', 'address' => 'x', 'delivery_type' => 2, 'customer_id' => $c->id,
            'items' => [['product_variant_id' => $v->id, 'qty' => $qty]],
        ] + $extra);
    }

    public function test_sale_posts_debit_and_payments_post_credit(): void
    {
        $c = $this->customer();
        $acc = $this->cash();
        $this->sell($c, 2, ['payments' => [['amount' => 50, 'method' => 'cash', 'cash_account_id' => $acc->id]]])->assertRedirect();

        $this->assertEquals(150, app(CustomerLedgerService::class)->balance($c));
        $this->assertSame(['sale', 'payment'], $c->ledger()->orderBy('id')->pluck('type')->all());
    }

    public function test_collect_allocates_oldest_first_and_keeps_overpayment_as_credit(): void
    {
        $c = $this->customer();
        $acc = $this->cash();
        $this->sell($c, 1); // 100
        $this->sell($c, 2); // 200
        [$a, $b] = Invoice::orderBy('id')->get()->all();

        $this->post(route('receivables.collect', $c), ['amount' => 150, 'cash_account_id' => $acc->id, 'method' => 'cash'])->assertRedirect();

        $this->assertEquals(0, $a->fresh()->due_amount);
        $this->assertSame('paid', $a->fresh()->payment_status);
        $this->assertEquals(150, $b->fresh()->due_amount);
        $this->assertSame('partial', $b->fresh()->payment_status);
        $this->assertEquals(150, app(CustomerLedgerService::class)->balance($c));
        $this->assertEquals(150, $acc->fresh()->current_balance);

        $this->post(route('receivables.collect', $c), ['amount' => 200, 'cash_account_id' => $acc->id, 'method' => 'cash'])->assertRedirect();
        $this->assertEquals(0, $b->fresh()->due_amount);
        $this->assertEquals(-50, app(CustomerLedgerService::class)->balance($c)); // 50 kept as customer credit
        $this->assertEquals(350, $acc->fresh()->current_balance);
    }

    public function test_credit_limit_warn_and_block(): void
    {
        $c = $this->customer(150);

        $this->sell($c, 2)->assertRedirect(); // mode off: no check
        $this->assertSame(1, Invoice::count());

        BusinessSetting::create(['key' => 'customer.credit_limit_mode', 'value' => 'warn']);
        $this->sell($c, 1)->assertRedirect()->assertSessionHas('warning');
        $this->assertSame(2, Invoice::count());

        BusinessSetting::where('key', 'customer.credit_limit_mode')->first()->update(['value' => 'block']);
        $this->sell($c, 1)->assertSessionHasErrors('customer_id');
        $this->assertSame(2, Invoice::count());
    }

    public function test_statement_running_balance_and_return_hook(): void
    {
        $c = $this->customer();
        $acc = $this->cash();
        $this->sell($c, 3);
        $this->post(route('receivables.collect', $c), ['amount' => 100, 'cash_account_id' => $acc->id]);
        app(CustomerLedgerService::class)->postReturn($c, 40, 'sale_return', 9, 'RET-9');

        $s = app(CustomerLedgerService::class)->statement($c);
        $this->assertSame([300.0, 200.0, 160.0], array_column($s['rows'], 'balance'));
        $this->assertEquals(160, $s['closing']);

        $this->get(route('receivables.statement', $c))->assertOk();
        $this->get(route('receivables.statement.pdf', $c))->assertOk();
        $this->get(route('receivables.index'))->assertOk();
    }

    public function test_backfill_new_schema_only_idempotent_and_legacy_option(): void
    {
        $c = $this->customer();
        $new = Invoice::create(['invoice_id' => 'N1', 'name' => 'a', 'phone' => '1', 'address' => 'x', 'total' => 300, 'customer_id' => $c->id]);
        $new->forceFill(['grand_total' => 300, 'paid_amount' => 100, 'due_amount' => 200, 'stock_state' => 'reserved'])->save();
        $new->payments()->create(['type' => 'payment', 'amount' => 100, 'paid_at' => now()]);
        $old = Invoice::create(['invoice_id' => 'L1', 'name' => 'a', 'phone' => '1', 'address' => 'x', 'total' => 500, 'customer_id' => $c->id, 'delivery_status' => 'delivered']);
        $old->forceFill(['grand_total' => 500, 'due_amount' => 500, 'stock_state' => 'legacy'])->save();

        $this->artisan('erp:backfill-customer-ledger --dry-run')->assertExitCode(0);
        $this->assertSame(0, $c->ledger()->count());

        $this->artisan('erp:backfill-customer-ledger --apply')->assertExitCode(0);
        $this->artisan('erp:backfill-customer-ledger --apply')->assertExitCode(0);
        $this->assertEquals(200, app(CustomerLedgerService::class)->balance($c));
        $this->assertSame(2, $c->ledger()->count());

        $this->artisan('erp:backfill-customer-ledger --apply --assume-delivered-cod-paid')->assertExitCode(0);
        $this->assertEquals(200, app(CustomerLedgerService::class)->balance($c)); // legacy: sale + assumed COD collected = 0
        $this->assertSame(4, $c->ledger()->count());
        $this->assertEquals(500, $old->fresh()->due_amount); // invoices never edited
    }
}
