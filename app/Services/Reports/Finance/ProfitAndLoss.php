<?php

namespace App\Services\Reports\Finance;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\Reports\ReportQuery;
use Illuminate\Support\Collection;

/**
 * P&L-lite for the period. Cash-basis for expenses (their date), accrual for sales (recognised revenue, so a pre-order
 * counts on delivery). Cost of goods uses the cost snapshot on the invoice lines, so orders from before line items existed
 * contribute sales but no cost: their profit is overstated and the note says so.
 */
class ProfitAndLoss extends ReportQuery
{
    public static function key(): string
    {
        return 'finance.pnl';
    }

    public function title(): string
    {
        return 'Profit and loss';
    }

    public function group(): string
    {
        return 'finance';
    }

    public function permission(): string
    {
        return 'reports.profit';
    }

    public function columns(): array
    {
        return [
            ['key' => 'line', 'label' => 'Line', 'type' => 'text'],
            ['key' => 'amount', 'label' => 'Amount', 'type' => 'money'],
            ['key' => 'note', 'label' => 'Note', 'type' => 'text'],
        ];
    }

    protected function totals(Collection $rows): ?array
    {
        return null;
    }

    protected function rows(array $f): Collection
    {
        [$a, $b] = $this->bounds($f);
        $orders = fn () => Invoice::query()->countsAsOrder()->revenueRecognised()->whereBetween('created_at', [$a, $b]);
        $sales = round((float) $orders()->sum('grand_total') - (float) $orders()->sum('tax_total') - (float) $orders()->sum('delivery_charge'), 2);
        $delivery = round((float) $orders()->sum('delivery_charge'), 2);
        $cogs = round((float) InvoiceItem::query()->whereIn('invoice_id', $orders()->select('id'))->selectRaw('COALESCE(SUM(qty * cost_snapshot), 0) as c')->value('c'), 2);
        $gross = round($sales + $delivery - $cogs, 2);
        $byCategory = Expense::query()->whereBetween('date', [$f['from'], $f['to']])->selectRaw('category, SUM(amount) as total')->groupBy('category')->orderByDesc('total')->get();
        $expenses = round((float) $byCategory->sum('total'), 2);

        $rows = collect([
            ['line' => 'Sales (ex tax, ex delivery)', 'amount' => $sales, 'note' => $orders()->count().' orders'],
            ['line' => 'Delivery charges', 'amount' => $delivery, 'note' => ''],
            ['line' => 'Cost of goods sold', 'amount' => -$cogs, 'note' => 'From the cost recorded on each sale line'],
            ['line' => 'Gross profit', 'amount' => $gross, 'note' => $sales + $delivery > 0 ? round($gross / ($sales + $delivery) * 100, 1).'% of sales' : ''],
        ]);
        foreach ($byCategory as $c) {
            $rows->push(['line' => 'Expense: '.str_replace('_', ' ', $c->category), 'amount' => -round((float) $c->total, 2), 'note' => '']);
        }
        $rows->push(['line' => 'Total expenses', 'amount' => -$expenses, 'note' => '']);
        $rows->push(['line' => 'Net profit', 'amount' => round($gross - $expenses, 2), 'note' => 'Before tax collected from customers; supplier dues and stock changes are not included']);

        return $rows;
    }
}
