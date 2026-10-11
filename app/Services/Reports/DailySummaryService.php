<?php

namespace App\Services\Reports;

use App\Models\CashLedgerEntry;
use App\Models\Customer;
use App\Models\DailySummary;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\PurchaseImport;
use App\Models\SaleReturn;
use App\Services\Reports\Purchase\PurchaseReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Day 77: builds one daily_summaries row per day straight from the source tables, with the same rules the reports use
 * (recognised revenue, no cancelled / returned orders, cost from the line snapshots), so a sum over summaries equals the
 * matching report. A day is always rebuilt whole and upserted, so rebuilding is idempotent and safe to run at any time.
 */
class DailySummaryService
{
    public function rebuild(CarbonInterface|string $date): DailySummary
    {
        $day = CarbonImmutable::parse($date)->startOfDay();
        [$a, $b] = [$day->toDateTimeString(), $day->endOfDay()->toDateTimeString()];
        $d = $day->toDateString();

        $orders = fn () => Invoice::query()->countsAsOrder()->revenueRecognised()->whereBetween('created_at', [$a, $b]);
        $cogs = (float) InvoiceItem::query()->whereIn('invoice_id', $orders()->select('id'))->selectRaw('COALESCE(SUM(qty * cost_snapshot), 0) as c')->value('c');
        $agg = $orders()->selectRaw('COUNT(*) as n, COALESCE(SUM(grand_total), 0) as rev, COALESCE(SUM(discount_total), 0) as disc, COALESCE(SUM(tax_total), 0) as tax, COALESCE(SUM(delivery_charge), 0) as del')->first();
        $purchaseDate = 'COALESCE(DATE(invoice_date), DATE(created_at))';
        $purchases = PurchaseImport::query()->whereIn('status', PurchaseReport::COUNTED)->whereRaw("{$purchaseDate} = ?", [$d])
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(total_amount), 0) as total')->first();
        $cash = CashLedgerEntry::query()->whereBetween('created_at', [$a, $b])
            ->selectRaw('COALESCE(SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END), 0) as i, COALESCE(SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END), 0) as o')->first();

        return DailySummary::updateOrCreate(['date' => $d], [
            'orders' => (int) $agg->n, 'revenue' => round((float) $agg->rev, 2), 'discounts' => round((float) $agg->disc, 2), 'tax' => round((float) $agg->tax, 2),
            'delivery' => round((float) $agg->del, 2), 'cogs' => round($cogs, 2), 'purchases' => round((float) $purchases->total, 2), 'purchase_count' => (int) $purchases->n,
            'expenses' => round((float) Expense::whereDate('date', $d)->sum('amount'), 2), 'cash_in' => round((float) $cash->i, 2), 'cash_out' => round((float) $cash->o, 2),
            'new_customers' => Customer::whereBetween('created_at', [$a, $b])->count(), 'returns' => round((float) SaleReturn::whereBetween('created_at', [$a, $b])->sum('total'), 2),
            'preorder_deposits' => round((float) InvoicePayment::where('type', 'deposit')->whereBetween('paid_at', [$a, $b])->sum('amount'), 2), 'built_at' => now(),
        ]);
    }

    /** Rebuilds every day in the range (inclusive). Returns the number of days written. */
    public function rebuildRange(CarbonInterface|string $from, CarbonInterface|string $to): int
    {
        $n = 0;
        for ($d = CarbonImmutable::parse($from)->startOfDay(), $end = CarbonImmutable::parse($to)->startOfDay(); $d->lte($end); $d = $d->addDay()) {
            $this->rebuild($d);
            $n++;
        }

        return $n;
    }

    /**
     * Called from the places that change the numbers (an invoice saved or deleted, goods received). It must never break the
     * action that triggered it, so a failure is logged and the nightly job will repair the day.
     */
    public function touch(CarbonInterface|string|null $date): void
    {
        if (! $date) {
            return;
        }
        try {
            $this->rebuild($date);
        } catch (\Throwable $e) {
            Log::warning('daily summary refresh failed for '.CarbonImmutable::parse($date)->toDateString().': '.$e->getMessage());
        }
    }

    /** The first day with any data, to know how far back a full rebuild goes. */
    public function earliestDay(): ?CarbonImmutable
    {
        $dates = array_filter([Invoice::min('created_at'), PurchaseImport::min('created_at'), CashLedgerEntry::min('created_at'), Expense::min('date')]);

        return $dates ? CarbonImmutable::parse(min($dates))->startOfDay() : null;
    }
}
