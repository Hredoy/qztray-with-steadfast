<?php

namespace Tests\Feature\Funding;

use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\Expense;
use App\Models\Funder;
use App\Models\FunderLedgerEntry;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Role;
use App\Models\User;
use App\Services\Funding\FunderReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseFunderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $u = User::factory()->create();
        $u->roles()->attach(Role::where('name', 'super_admin')->first());
        $this->actingAs($u);
    }

    private function investor(): Funder
    {
        return Funder::create(['name' => 'A', 'is_owner' => false, 'return_capital' => true, 'profit_share_pct' => 50, 'is_active' => true]);
    }

    private function account(): CashAccount
    {
        return CashAccount::create(['name' => 'Box', 'type' => 'cash_in_hand', 'opening_balance' => 5000, 'current_balance' => 5000]);
    }

    private function data(array $over = []): array
    {
        return array_merge(['category' => 'packaging', 'amount' => 1730, 'date' => '2026-11-10'], $over);
    }

    private function sale(Funder $f, float $revenue, float $cost): void
    {
        $i = Invoice::create(['name' => 'C', 'phone' => '0170', 'total' => '0']);
        $i->forceFill(['grand_total' => 0, 'fulfillment_status' => 'confirmed', 'stock_state' => 'none', 'created_at' => '2026-11-10 09:00:00'])->save();
        InvoiceItem::create([
            'invoice_id' => $i->id, 'product_variant_id' => null, 'funder_id' => $f->id, 'name' => 'Line', 'sku' => 'X', 'qty' => 1,
            'unit_price' => 0, 'discount' => 0, 'tax_rate' => 0, 'tax_amount' => 0, 'line_total' => $revenue, 'cost_snapshot' => $cost,
        ]);
    }

    private function row(Funder $f, ?string $from = null, ?string $to = null): array
    {
        return app(FunderReport::class)
            ->summary($from ? CarbonImmutable::parse($from) : null, $to ? CarbonImmutable::parse($to) : null)
            ->firstWhere('funder_id', $f->id);
    }

    public function test_expense_stores_optional_investor(): void
    {
        $f = $this->investor();

        $this->post(route('expenses.store'), $this->data(['funder_id' => $f->id]))->assertSessionHasNoErrors();
        $this->post(route('expenses.store'), $this->data())->assertSessionHasNoErrors();

        $this->assertSame([$f->id, null], Expense::orderBy('id')->pluck('funder_id')->all());
    }

    public function test_deactivated_investor_stays_on_edit(): void
    {
        $f = $this->investor();
        $e = Expense::create($this->data(['funder_id' => $f->id]));
        $f->update(['is_active' => false]);

        $this->put(route('expenses.update', $e), $this->data(['funder_id' => $f->id]))->assertSessionHasNoErrors();
    }

    public function test_cash_follows_edit_and_delete(): void
    {
        $a = $this->account();
        $this->post(route('expenses.store'), $this->data(['cash_account_id' => $a->id]));
        $e = Expense::firstOrFail();
        $this->assertEquals(3270, $a->fresh()->current_balance);

        $this->put(route('expenses.update', $e), $this->data(['amount' => 1000]));
        $this->assertEquals(4000, $a->fresh()->current_balance);

        $rows = CashLedgerEntry::count();
        $this->put(route('expenses.update', $e), $this->data(['amount' => 1000]));
        $this->assertSame($rows, CashLedgerEntry::count());

        $this->delete(route('expenses.destroy', $e));
        $this->assertEquals(5000, $a->fresh()->current_balance);
    }

    /** Before this fix an edit changed the amount without posting, so cash must be corrected from the ledger. */
    public function test_cash_is_right_for_an_expense_edited_before_the_fix(): void
    {
        $a = $this->account();
        $this->post(route('expenses.store'), $this->data(['cash_account_id' => $a->id]));
        $e = Expense::firstOrFail();
        $e->update(['amount' => 1000]);

        $this->put(route('expenses.update', $e), $this->data(['amount' => 1200]));
        $this->assertEquals(3800, $a->fresh()->current_balance);

        $e->update(['amount' => 500]);
        $this->delete(route('expenses.destroy', $e));
        $this->assertEquals(5000, $a->fresh()->current_balance);
    }

    public function test_untracked_expense_posts_nothing(): void
    {
        $this->post(route('expenses.store'), $this->data());
        $e = Expense::firstOrFail();
        $this->put(route('expenses.update', $e), $this->data(['amount' => 10]));
        $this->delete(route('expenses.destroy', $e));

        $this->assertSame(0, CashLedgerEntry::count());
    }

    public function test_cost_is_shared_by_profit_share(): void
    {
        $f = $this->investor();
        $this->sale($f, 8000, 3000);
        Expense::create($this->data(['funder_id' => $f->id]));

        $r = $this->row($f);

        $this->assertEquals([1730, 5000, 1635, 3000], [$r['expenses'], $r['profit'], $r['profit_due'], $r['capital_due']]);
    }

    public function test_expense_over_profit_never_goes_negative(): void
    {
        $f = $this->investor();
        $this->sale($f, 1500, 500);
        Expense::create($this->data(['funder_id' => $f->id]));

        $this->assertEquals(0, $this->row($f)['profit_due']);
    }

    public function test_period_filter_and_untagged(): void
    {
        $f = $this->investor();
        Expense::create($this->data(['funder_id' => $f->id, 'date' => '2026-10-01']));
        Expense::create($this->data());

        $this->assertEquals(0, $this->row($f, '2026-11-01', '2026-11-30')['expenses']);
        $this->assertEquals(1730, $this->row($f, '2026-10-01', '2026-10-01')['expenses']);
    }

    public function test_position_and_statement(): void
    {
        $f = $this->investor();
        FunderLedgerEntry::create(['funder_id' => $f->id, 'type' => FunderLedgerEntry::TYPE_CAPITAL_IN, 'amount' => 3000, 'date' => '2026-11-01']);
        Expense::create($this->data(['funder_id' => $f->id, 'description' => 'Boxes']));

        $p = FunderReport::position($this->row($f));
        $rows = app(FunderReport::class)->statement($f)->where('kind', 'expense')->values();

        $this->assertEquals(1270, $p['not_yet_spent']);
        $this->assertCount(1, $rows);
        $this->assertSame('packaging: Boxes', $rows[0]['description']);
        $this->assertEquals([1730, 0, 0], [$rows[0]['amount'], $rows[0]['money_out'], $rows[0]['running_stock_bought']]);
    }
}
