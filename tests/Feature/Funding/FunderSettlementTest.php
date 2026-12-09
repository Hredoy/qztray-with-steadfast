<?php

namespace Tests\Feature\Funding;

use App\Models\CapitalTransaction;
use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\Funder;
use App\Models\FunderLedgerEntry;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\CashLedgerService;
use App\Services\Funding\FunderReport;
use App\Services\Funding\FunderSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FunderSettlementTest extends TestCase
{
    use RefreshDatabase;

    private function account(float $balance = 1000): CashAccount
    {
        return CashAccount::create(['name' => 'Box', 'type' => 'cash_in_hand', 'opening_balance' => $balance, 'current_balance' => $balance]);
    }

    /** A funder owed 60 capital + 40 profit = 100 from one sale. */
    private function owedFunder(): Funder
    {
        $f = Funder::create(['name' => 'F', 'is_owner' => false, 'return_capital' => true, 'profit_share_pct' => 100, 'is_active' => true]);
        $i = Invoice::create(['name' => 'C', 'phone' => '0170', 'total' => '0']);
        $i->forceFill(['grand_total' => 0, 'fulfillment_status' => 'confirmed', 'stock_state' => 'none', 'created_at' => '2026-11-10 09:00:00'])->save();
        InvoiceItem::create([
            'invoice_id' => $i->id, 'product_variant_id' => null, 'funder_id' => $f->id, 'name' => 'Line', 'sku' => 'X', 'qty' => 1,
            'unit_price' => 0, 'discount' => 0, 'tax_rate' => 0, 'tax_amount' => 0, 'line_total' => 100, 'cost_snapshot' => 60,
        ]);

        return $f;
    }

    private function owed(Funder $f): float
    {
        return (float) app(FunderReport::class)->outstanding()[$f->id];
    }

    public function test_pay_reduces_owed_and_cash_balance(): void
    {
        $f = $this->owedFunder();
        $acc = $this->account();

        $entry = app(FunderSettlementService::class)->pay($f, FunderLedgerEntry::TYPE_PROFIT_PAID, 30, $acc, '2026-11-20', 'part');

        $this->assertSame(70.0, $this->owed($f));
        $this->assertEquals(970, $acc->fresh()->current_balance);
        $this->assertSame(FunderLedgerEntry::TYPE_PROFIT_PAID, $entry->type);
        $this->assertDatabaseHas('cash_ledger_entries', [
            'cash_account_id' => $acc->id, 'source_type' => CashLedgerEntry::SOURCE_FUNDER_PAYMENT, 'source_id' => $entry->id, 'amount' => -30,
        ]);

        app(FunderSettlementService::class)->pay($f, FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 60, $acc, '2026-11-21');
        app(FunderSettlementService::class)->pay($f, FunderLedgerEntry::TYPE_PROFIT_PAID, 10, $acc, '2026-11-21');
        $this->assertSame(0.0, $this->owed($f));
    }

    public function test_overpay_rejected(): void
    {
        $f = $this->owedFunder();
        $acc = $this->account();
        $svc = app(FunderSettlementService::class);

        try {
            $svc->pay($f, FunderLedgerEntry::TYPE_PROFIT_PAID, 100.01, $acc, '2026-11-20');
            $this->fail('expected overpay to be rejected');
        } catch (\InvalidArgumentException) {
        }
        $this->assertSame(0, FunderLedgerEntry::count());
        $this->assertEquals(1000, $acc->fresh()->current_balance);

        $svc->pay($f, FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 60, $acc, '2026-11-20');
        $svc->pay($f, FunderLedgerEntry::TYPE_PROFIT_PAID, 40, $acc, '2026-11-20');
        $this->assertSame(0.0, $this->owed($f));
    }

    private function rejects(callable $fn): void
    {
        try {
            $fn();
            $this->fail('expected rejection');
        } catch (\InvalidArgumentException) {
        }
    }

    public function test_pay_is_limited_per_type(): void
    {
        $f = $this->owedFunder(); // capital due 60, profit due 40
        $acc = $this->account();
        $svc = app(FunderSettlementService::class);

        // within the total (100) but over the type's own due
        $this->rejects(fn () => $svc->pay($f, FunderLedgerEntry::TYPE_PROFIT_PAID, 40.01, $acc, '2026-11-20'));
        $this->rejects(fn () => $svc->pay($f, FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 60.01, $acc, '2026-11-20'));
        $this->assertSame(0, FunderLedgerEntry::count());

        // what was already paid of that type counts
        $svc->pay($f, FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 50, $acc, '2026-11-20');
        $this->rejects(fn () => $svc->pay($f, FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 10.01, $acc, '2026-11-20'));
        $svc->pay($f, FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 10, $acc, '2026-11-20');
        $svc->pay($f, FunderLedgerEntry::TYPE_PROFIT_PAID, 40, $acc, '2026-11-20');
        $this->assertSame(0.0, $this->owed($f));
        $this->assertEquals(900, $acc->fresh()->current_balance);
    }

    public function test_positive_adjustment_goes_to_capital_bucket_and_negative_reduces_total(): void
    {
        $f = $this->owedFunder(); // capital 60, profit 40
        $acc = $this->account();
        $svc = app(FunderSettlementService::class);

        $svc->recordAdjustment($f, 25, '2026-11-01', 'opening balance');
        $this->assertSame(125.0, $this->owed($f));
        $this->rejects(fn () => $svc->pay($f, FunderLedgerEntry::TYPE_PROFIT_PAID, 41, $acc, '2026-11-20'));
        $svc->pay($f, FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 85, $acc, '2026-11-20');
        $this->assertSame(40.0, $this->owed($f));

        // a past repayment recorded as a negative adjustment caps the total, whatever the type limit says
        $svc->recordAdjustment($f, -30, '2026-11-02', 'repaid before go-live');
        $this->assertSame(10.0, $this->owed($f));
        $this->rejects(fn () => $svc->pay($f, FunderLedgerEntry::TYPE_PROFIT_PAID, 10.01, $acc, '2026-11-20'));
        $svc->pay($f, FunderLedgerEntry::TYPE_PROFIT_PAID, 10, $acc, '2026-11-20');
        $this->assertSame(0.0, $this->owed($f));
    }

    public function test_record_adjustment_moves_no_cash(): void
    {
        $f = $this->owedFunder();
        $acc = $this->account();
        $cashRows = CashLedgerEntry::count();
        $svc = app(FunderSettlementService::class);

        $entry = $svc->recordAdjustment($f, -12.3456, '2026-11-05', 'repaid');

        $this->assertSame(FunderLedgerEntry::TYPE_ADJUSTMENT, $entry->type);
        $this->assertEquals(-12.35, $entry->fresh()->amount);
        $this->assertNull($entry->cash_account_id);
        $this->assertSame('repaid', $entry->notes);
        $this->assertSame($cashRows, CashLedgerEntry::count());
        $this->assertEquals(1000, $acc->fresh()->current_balance);
        $this->assertSame(87.65, $this->owed($f));

        $this->rejects(fn () => $svc->recordAdjustment($f, 0, '2026-11-05'));
        $this->rejects(fn () => $svc->recordAdjustment($f, 0.004, '2026-11-05'));
        $this->rejects(fn () => $svc->recordAdjustment(Funder::owner(), 10, '2026-11-05'));
        $this->assertSame(1, FunderLedgerEntry::count());
    }

    public function test_non_positive_amount_and_bad_type_rejected(): void
    {
        $f = $this->owedFunder();
        $acc = $this->account();
        $svc = app(FunderSettlementService::class);

        foreach ([[FunderLedgerEntry::TYPE_PROFIT_PAID, 0.0], [FunderLedgerEntry::TYPE_PROFIT_PAID, -5.0], [FunderLedgerEntry::TYPE_ADJUSTMENT, 10.0]] as [$type, $amt]) {
            try {
                $svc->pay($f, $type, $amt, $acc, '2026-11-20');
                $this->fail('expected rejection');
            } catch (\InvalidArgumentException) {
            }
        }
        $this->assertSame(0, FunderLedgerEntry::count());
    }

    public function test_owner_cannot_be_paid(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(FunderSettlementService::class)->pay(Funder::owner(), FunderLedgerEntry::TYPE_PROFIT_PAID, 10, $this->account(), '2026-11-20');
    }

    public function test_capital_in_increases_cash_and_contributed(): void
    {
        $f = Funder::where('name', 'Investor 1')->firstOrFail();
        $acc = $this->account(500);

        $entry = app(FunderSettlementService::class)->recordCapitalIn($f, 250, $acc, '2026-11-20', 'seed');

        $this->assertEquals(750, $acc->fresh()->current_balance);
        $this->assertSame(FunderLedgerEntry::TYPE_CAPITAL_IN, $entry->type);
        $capital = CapitalTransaction::where('funder_id', $f->id)->firstOrFail();
        $this->assertSame('deposit', $capital->type);
        $this->assertDatabaseHas('cash_ledger_entries', [
            'cash_account_id' => $acc->id, 'source_type' => CashLedgerEntry::SOURCE_CAPITAL, 'source_id' => $capital->id, 'amount' => 250,
        ]);
        $row = app(FunderReport::class)->summary()->firstWhere('funder_id', $f->id);
        $this->assertSame(250.0, $row['contributed']);
        // capital in is not a debt payment: it does not change what is owed
        $this->assertSame(0.0, (float) $row['owed']);
    }

    public function test_failed_cash_post_leaves_no_ledger_entry(): void
    {
        $f = $this->owedFunder();
        $acc = $this->account();
        $this->app->bind(CashLedgerService::class, fn () => new class extends CashLedgerService
        {
            public function post(CashAccount $account, string $sourceType, int $sourceId, float $amount): CashLedgerEntry
            {
                throw new \RuntimeException('boom');
            }
        });

        try {
            app(FunderSettlementService::class)->pay($f, FunderLedgerEntry::TYPE_PROFIT_PAID, 10, $acc, '2026-11-20');
            $this->fail('expected failure');
        } catch (\RuntimeException) {
        }
        try {
            app(FunderSettlementService::class)->recordCapitalIn($f, 10, $acc, '2026-11-20');
            $this->fail('expected failure');
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, FunderLedgerEntry::count());
        $this->assertSame(0, CapitalTransaction::count());
    }
}
