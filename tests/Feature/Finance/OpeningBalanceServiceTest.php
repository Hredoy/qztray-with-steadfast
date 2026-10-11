<?php

namespace Tests\Feature\Finance;

use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\PurchaseImport;
use App\Models\Supplier;
use App\Services\Finance\OpeningBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpeningBalanceServiceTest extends TestCase
{
    use RefreshDatabase;

    /** 20 purchases summing to 20,281.60 from "moveon", all unpaid. */
    private function fixture(): Supplier
    {
        $s = Supplier::create(['name' => 'moveon']);
        foreach (range(1, 20) as $i) {
            $amt = $i === 20 ? 20281.60 - 19 * 1000 : 1000;
            PurchaseImport::create(['original_filename' => "p{$i}.pdf", 'supplier_id' => $s->id, 'invoice_date' => '2026-01-'.sprintf('%02d', $i), 'total_amount' => $amt, 'due' => $amt, 'status' => 'confirmed']);
        }

        return $s;
    }

    private function payload(): array
    {
        return [
            'accounts' => [['name' => 'Bank', 'type' => 'bank', 'opening_balance' => 0], ['name' => 'Cash', 'type' => 'cash_in_hand', 'opening_balance' => 5000]],
            'capital' => [['account' => 'Bank', 'type' => 'deposit', 'amount' => 30000, 'date' => '2026-10-01', 'investor' => 'Rahim']],
            'supplier_payments' => [['supplier' => 'MoveOn', 'account' => 'Bank', 'amount' => 20281.60, 'paid_at' => '2026-10-02']],
        ];
    }

    public function test_apply_clears_supplier_due_and_posts_ledger(): void
    {
        $s = $this->fixture();
        app(OpeningBalanceService::class)->apply('b1', $this->payload());

        $this->assertEqualsWithDelta(0, $s->totalDue(), 0.001);
        $this->assertEquals(20281.60, (float) PurchaseImport::where('supplier_id', $s->id)->sum('amount_paid'));
        $bank = CashAccount::where('name', 'Bank')->first();
        $this->assertEqualsWithDelta(30000 - 20281.60, (float) $bank->current_balance, 0.001);
        $this->assertEqualsWithDelta((float) $bank->current_balance, (float) CashLedgerEntry::where('cash_account_id', $bank->id)->sum('amount'), 0.001);
        $this->assertEquals(5000, (float) CashAccount::where('name', 'Cash')->value('current_balance'));
        $this->assertDatabaseHas('cash_ledger_entries', ['source_type' => 'opening', 'amount' => 5000]);
    }

    public function test_apply_is_idempotent_per_batch(): void
    {
        $this->fixture();
        $svc = app(OpeningBalanceService::class);
        $svc->apply('b1', $this->payload());
        $svc->apply('b1', $this->payload());

        $this->assertSame(1, \App\Models\CapitalTransaction::count());
        $this->assertSame(1, \App\Models\PurchasePayment::count());
        $this->assertSame(3, CashLedgerEntry::count());
    }

    public function test_bad_row_throws_and_writes_nothing(): void
    {
        $this->fixture();
        $p = $this->payload();
        $p['supplier_payments'][0]['amount'] = 99999; // exceeds due

        $this->assertNotEmpty(app(OpeningBalanceService::class)->validate($p));
        $this->expectException(\InvalidArgumentException::class);
        try {
            app(OpeningBalanceService::class)->apply('b2', $p);
        } finally {
            $this->assertSame(0, CashAccount::count());
            $this->assertSame(0, CashLedgerEntry::count());
        }
    }
}
