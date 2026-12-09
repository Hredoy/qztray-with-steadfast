<?php

namespace Tests\Feature\Funding;

use App\Models\CashAccount;
use App\Models\Funder;
use App\Models\FunderLedgerEntry;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FunderPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $u = User::factory()->create();
        $u->roles()->attach(Role::where('name', 'super_admin')->first());
        $this->actingAs($u);
    }

    private function account(float $balance = 1000): CashAccount
    {
        return CashAccount::create(['name' => 'Box', 'type' => 'cash_in_hand', 'opening_balance' => $balance, 'current_balance' => $balance]);
    }

    /** A funder owed $capital + $profit from one sale (capital returned, 100% profit share). */
    private function owedFunder(float $capital = 60, float $profit = 40, string $name = 'F'): Funder
    {
        $f = Funder::create(['name' => $name, 'is_owner' => false, 'return_capital' => true, 'profit_share_pct' => 100, 'is_active' => true]);
        $i = Invoice::create(['name' => 'C', 'phone' => '0170', 'total' => '0']);
        $i->forceFill(['grand_total' => 0, 'fulfillment_status' => 'confirmed', 'stock_state' => 'none', 'created_at' => now()->subDay()])->save();
        InvoiceItem::create([
            'invoice_id' => $i->id, 'product_variant_id' => null, 'funder_id' => $f->id, 'name' => 'Line', 'sku' => 'X', 'qty' => 1,
            'unit_price' => 0, 'discount' => 0, 'tax_rate' => 0, 'tax_amount' => 0, 'line_total' => $capital + $profit, 'cost_snapshot' => $capital,
        ]);

        return $f;
    }

    public function test_requires_finance_manage(): void
    {
        $this->actingAs(User::factory()->create());
        $f = Funder::oldInvestor();

        $this->get(route('funders.index'))->assertForbidden();
        $this->get(route('funders.create'))->assertForbidden();
        $this->post(route('funders.store'), ['name' => 'X'])->assertForbidden();
        $this->get(route('funders.show', $f))->assertForbidden();
        $this->get(route('funders.edit', $f))->assertForbidden();
        $this->put(route('funders.update', $f), ['name' => 'X'])->assertForbidden();
        $this->post(route('funders.pay', $f), [])->assertForbidden();
        $this->post(route('funders.capital-in', $f), [])->assertForbidden();
        $this->get(route('funders.assign'))->assertForbidden();
        $this->post(route('funders.assign.store'), [])->assertForbidden();
    }

    public function test_index_lists_funders_with_totals(): void
    {
        $f = $this->owedFunder(60, 40, 'Zed');

        $this->get(route('funders.index'))->assertOk()->assertInertia(fn ($page) => $page
            ->component('funders/Index')
            ->has('rows', 3)
            ->where('rows.0.is_owner', true)
            ->where('outstanding.'.$f->id, 100)
            ->where('filters.from', null));

        $row = collect($this->get(route('funders.index'))->viewData('page')['props']['rows'])->firstWhere('funder_id', $f->id);
        $this->assertEquals(100, $row['revenue']);
        $this->assertEquals(40, $row['profit']);
        $this->assertEquals(100, $row['owed']);

        // a range that excludes the sale: period figures drop, owed-now does not
        $this->get(route('funders.index', ['from' => now()->toDateString(), 'to' => now()->toDateString()]))
            ->assertInertia(fn ($page) => $page->where('filters.from', now()->toDateString())->where('outstanding.'.$f->id, 100));
    }

    public function test_create_and_update_terms(): void
    {
        $this->get(route('funders.create'))->assertOk()->assertInertia(fn ($page) => $page->component('funders/Form'));

        $this->post(route('funders.store'), [
            'name' => 'Rahim', 'return_capital' => true, 'profit_share_pct' => 40, 'is_active' => true, 'notes' => 'cousin',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $f = Funder::where('name', 'Rahim')->firstOrFail();
        $this->assertFalse($f->is_owner);
        $this->assertTrue($f->return_capital);
        $this->assertEquals(40, $f->profit_share_pct);

        $this->get(route('funders.edit', $f))->assertOk()->assertInertia(fn ($page) => $page->component('funders/Form')->where('funder.id', $f->id));

        $this->put(route('funders.update', $f), [
            'name' => 'Rahim B', 'return_capital' => false, 'profit_share_pct' => 25, 'is_active' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $f->refresh();
        $this->assertSame('Rahim B', $f->name);
        $this->assertFalse($f->return_capital);
        $this->assertEquals(25, $f->profit_share_pct);
        $this->assertFalse($f->is_active);

        $this->post(route('funders.store'), ['name' => '', 'profit_share_pct' => 150])->assertSessionHasErrors(['name', 'profit_share_pct']);
    }

    public function test_owner_terms_locked(): void
    {
        $owner = Funder::owner();

        $this->put(route('funders.update', $owner), [
            'name' => 'Me', 'return_capital' => true, 'profit_share_pct' => 10, 'is_active' => false, 'notes' => 'n',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $owner->refresh();
        $this->assertSame('Me', $owner->name);
        $this->assertTrue($owner->is_owner);
        $this->assertFalse($owner->return_capital);
        $this->assertEquals(100, $owner->profit_share_pct);
        $this->assertTrue($owner->is_active);

        // no delete route at all, and the owner cannot be paid
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('funders.destroy'));
        $acc = $this->account();
        $this->post(route('funders.pay', $owner), [
            'type' => FunderLedgerEntry::TYPE_PROFIT_PAID, 'amount' => 10, 'cash_account_id' => $acc->id, 'date' => now()->toDateString(),
        ])->assertSessionHasErrors('amount');
        $this->assertSame(0, FunderLedgerEntry::count());

        $this->get(route('funders.show', $owner))->assertOk()->assertInertia(fn ($page) => $page
            ->component('funders/Show')->where('funder.is_owner', true)->where('canPay', false));
    }

    public function test_pay_and_capital_in_endpoints(): void
    {
        $f = $this->owedFunder();
        $acc = $this->account();

        $this->get(route('funders.show', $f))->assertOk()->assertInertia(fn ($page) => $page
            ->component('funders/Show')
            ->where('owedNow', 100)
            ->where('canPay', true)
            ->has('products', 1)
            ->has('cashAccounts', 1)
            ->has('report'));

        $this->post(route('funders.pay', $f), [
            'type' => FunderLedgerEntry::TYPE_PROFIT_PAID, 'amount' => 30, 'cash_account_id' => $acc->id, 'date' => now()->toDateString(), 'notes' => 'part',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals(970, $acc->fresh()->current_balance);

        // over-paying is a validation error, not a 500
        $this->post(route('funders.pay', $f), [
            'type' => FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 'amount' => 500, 'cash_account_id' => $acc->id, 'date' => now()->toDateString(),
        ])->assertSessionHasErrors('amount');
        $this->post(route('funders.pay', $f), ['type' => 'capital_in', 'amount' => 5, 'cash_account_id' => $acc->id, 'date' => now()->toDateString()])
            ->assertSessionHasErrors('type');

        $this->post(route('funders.capital-in', $f), [
            'amount' => 200, 'cash_account_id' => $acc->id, 'date' => now()->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals(1170, $acc->fresh()->current_balance);
        $this->assertDatabaseHas('funder_ledger_entries', ['funder_id' => $f->id, 'type' => FunderLedgerEntry::TYPE_CAPITAL_IN, 'amount' => 200]);
        $this->post(route('funders.capital-in', $f), ['amount' => 0, 'cash_account_id' => $acc->id, 'date' => now()->toDateString()])
            ->assertSessionHasErrors('amount');

        $this->get(route('funders.show', $f))->assertInertia(fn ($page) => $page->where('owedNow', 70)->has('ledger', 2));
    }

    public function test_assign_products_with_and_without_past_sales(): void
    {
        $inv = Funder::create(['name' => 'New', 'is_owner' => false, 'return_capital' => true, 'profit_share_pct' => 50, 'is_active' => true]);
        $mk = function (string $name, string $sku) {
            $p = Product::create(['name' => $name]);
            $v = $p->variants()->create(['sku' => $sku, 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
            $i = Invoice::create(['name' => 'C', 'phone' => '0170', 'total' => '0']);
            $item = InvoiceItem::create([
                'invoice_id' => $i->id, 'product_variant_id' => $v->id, 'name' => $name, 'sku' => $sku, 'qty' => 1,
                'unit_price' => 100, 'discount' => 0, 'tax_rate' => 0, 'tax_amount' => 0, 'line_total' => 100, 'cost_snapshot' => 50,
            ]);

            return [$p, $item];
        };
        [$a, $aItem] = $mk('Alpha', 'A1');
        [$b, $bItem] = $mk('Beta', 'B1');
        $before = $bItem->fresh()->funder_id;
        $bFunderBefore = $b->fresh()->funder_id;
        $this->assertNotSame($inv->id, $bFunderBefore);

        $this->get(route('funders.assign'))->assertOk()->assertInertia(fn ($page) => $page
            ->component('funders/AssignProducts')->has('products')->has('funders'));

        $this->post(route('funders.assign.store'), ['product_ids' => [$a->id], 'funder_id' => $inv->id, 'update_past_sales' => true])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($inv->id, $a->fresh()->funder_id);
        $this->assertSame($inv->id, $aItem->fresh()->funder_id);
        $this->assertSame($bFunderBefore, $b->fresh()->funder_id);
        $this->assertSame($before, $bItem->fresh()->funder_id);

        $this->post(route('funders.assign.store'), ['product_ids' => [$b->id], 'funder_id' => $inv->id, 'update_past_sales' => false])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($inv->id, $b->fresh()->funder_id);
        $this->assertSame($before, $bItem->fresh()->funder_id);

        $this->post(route('funders.assign.store'), ['product_ids' => [], 'funder_id' => 99999])
            ->assertSessionHasErrors(['product_ids', 'funder_id']);
    }

    public function test_adjustment_endpoint_records_without_cash(): void
    {
        $f = $this->owedFunder();
        $acc = $this->account();

        $this->post(route('funders.adjust', $f), ['amount' => -40, 'date' => now()->toDateString(), 'notes' => 'repaid before go-live'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('funder_ledger_entries', ['funder_id' => $f->id, 'type' => FunderLedgerEntry::TYPE_ADJUSTMENT, 'amount' => -40, 'cash_account_id' => null]);
        $this->assertEquals(1000, $acc->fresh()->current_balance);
        $this->get(route('funders.show', $f))->assertInertia(fn ($page) => $page->where('owedNow', 60));

        $this->post(route('funders.adjust', $f), ['amount' => 0, 'date' => now()->toDateString()])->assertSessionHasErrors('amount');
        $this->post(route('funders.adjust', $f), ['amount' => '', 'date' => ''])->assertSessionHasErrors(['amount', 'date']);
        $this->post(route('funders.adjust', Funder::owner()), ['amount' => 5, 'date' => now()->toDateString()])->assertSessionHasErrors('amount');
        $this->assertSame(1, FunderLedgerEntry::count());

        $this->actingAs(User::factory()->create());
        $this->post(route('funders.adjust', $f), ['amount' => 5, 'date' => now()->toDateString()])->assertForbidden();
    }

    public function test_show_passes_all_time_overall_and_position_even_when_ranged(): void
    {
        $f = $this->owedFunder(60, 40);
        FunderLedgerEntry::create(['funder_id' => $f->id, 'type' => FunderLedgerEntry::TYPE_CAPITAL_IN, 'amount' => 500, 'date' => now()->subDays(2)->toDateString()]);

        $this->get(route('funders.show', $f))->assertOk()->assertInertia(fn ($page) => $page
            ->component('funders/Show')
            ->where('overall.revenue', 100)
            ->where('position.recovered', 60)
            ->where('position.money_back', 100)
            ->where('position.profit', 40)
            ->where('position.not_yet_spent', 500)
            ->where('position.recovered_pct', null)
            ->has('position.bar', 3));

        // a range excluding the sale: period report drops, the all-time overview does not
        $today = now()->toDateString();
        $this->get(route('funders.show', [$f, 'from' => $today, 'to' => $today]))->assertOk()->assertInertia(fn ($page) => $page
            ->where('report.revenue', 0)
            ->where('overall.revenue', 100)
            ->where('position.money_back', 100));
    }

    public function test_show_renders_for_owner_without_pay_framing(): void
    {
        $this->get(route('funders.show', Funder::owner()))->assertOk()->assertInertia(fn ($page) => $page
            ->component('funders/Show')->where('canPay', false)->has('position.bar', 3)->has('overall'));
    }

    public function test_show_passes_server_today(): void
    {
        $this->get(route('funders.show', Funder::oldInvestor()))->assertInertia(fn ($page) => $page
            ->where('today', \Illuminate\Support\Carbon::today()->toDateString()));
    }

    public function test_profit_share_required_for_investors_but_not_owner(): void
    {
        $this->post(route('funders.store'), ['name' => 'Blank', 'return_capital' => true, 'profit_share_pct' => ''])
            ->assertSessionHasErrors('profit_share_pct');
        $this->post(route('funders.store'), ['name' => 'Missing', 'return_capital' => true])
            ->assertSessionHasErrors('profit_share_pct');
        $this->assertSame(0, Funder::whereIn('name', ['Blank', 'Missing'])->count());

        $inv = Funder::oldInvestor();
        $this->put(route('funders.update', $inv), ['name' => 'Investor 1', 'profit_share_pct' => null])
            ->assertSessionHasErrors('profit_share_pct');

        $this->put(route('funders.update', Funder::owner()), ['name' => 'Me'])->assertSessionHasNoErrors();
        $this->assertEquals(100, Funder::owner()->profit_share_pct);
    }

    public function test_dashboard_shows_free_cash(): void
    {
        CashAccount::query()->delete();
        $this->account(1000);
        $this->owedFunder(180, 120);                      // owed 300
        $over = $this->owedFunder(10, 0, 'Overpaid');     // owed 10, then overpaid via adjustment -> negative, ignored
        FunderLedgerEntry::create(['funder_id' => $over->id, 'type' => FunderLedgerEntry::TYPE_ADJUSTMENT, 'amount' => -50, 'date' => now()->toDateString()]);

        $this->get(route('dashboard'))->assertOk()->assertInertia(fn ($page) => $page
            ->where('money.free_cash', 700)
            ->where('money.owed_to_investors', 300));
    }
}
