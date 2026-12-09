<?php

namespace App\Services\Reports\Profit;

use App\Models\InvoiceItem;
use App\Services\Reports\ReportQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Day 74: shared rules of the profit reports.
 *  revenue = line total minus tax (what the shop keeps, after line and order discounts; delivery is excluded)
 *  cost    = quantity x the cost snapshot taken when the sale was made, so later cost changes do not rewrite history
 * Same order rules as every revenue figure (no cancelled / returned, pre-orders only once delivered). Orders from before
 * line items existed carry no cost and are not here. Lines whose snapshot is 0 are counted ("No cost") because their
 * profit is overstated until a cost is set.
 */
abstract class ProfitReport extends ReportQuery
{
    public function permission(): string
    {
        return 'reports.profit';
    }

    public function group(): string
    {
        return 'profit';
    }

    /** Lines in range with the order rules applied. @return Builder<InvoiceItem> */
    protected function lines(array $f): Builder
    {
        return self::eligible(InvoiceItem::query()->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id'))
            ->whereBetween('invoices.created_at', $this->bounds($f));
    }

    /**
     * The order rules every profit figure uses, on a query that already joins `invoices`: no cancelled / returned
     * orders, no cancelled deliveries, pre-orders only once delivered. Shared with the funder report.
     */
    public static function eligible(Builder $q): Builder
    {
        return $q
            ->where(fn ($w) => $w->whereNull('invoices.fulfillment_status')->orWhereNotIn('invoices.fulfillment_status', ['cancelled', 'returned']))
            ->where(fn ($w) => $w->whereNull('invoices.delivery_status')->orWhere('invoices.delivery_status', '!=', 'cancelled'))
            ->where(fn ($w) => $w->where('invoices.sale_type', '!=', 'preorder')->orWhere('invoices.fulfillment_status', 'delivered'));
    }

    /** Aggregate select shared by every grouping. */
    protected function sums(): string
    {
        return 'SUM(invoice_items.qty) as qty, SUM(invoice_items.line_total - invoice_items.tax_amount) as revenue, SUM(invoice_items.qty * invoice_items.cost_snapshot) as cost, '
            .'SUM(CASE WHEN invoice_items.cost_snapshot = 0 THEN 1 ELSE 0 END) as no_cost';
    }

    /** @return array<string, mixed> revenue / cost / profit / margin from an aggregate row */
    protected function money(object $r): array
    {
        $rev = round((float) $r->revenue, 2);
        $cost = round((float) $r->cost, 2);

        return ['qty' => (int) $r->qty, 'revenue' => $rev, 'cost' => $cost, 'profit' => round($rev - $cost, 2), 'margin' => $rev > 0 ? round(($rev - $cost) / $rev * 100, 1) : 0, 'no_cost' => (int) $r->no_cost];
    }

    /** @return list<array<string,mixed>> the four money columns every profit report ends with */
    protected function moneyColumns(): array
    {
        return [
            ['key' => 'qty', 'label' => 'Units', 'type' => 'number', 'sum' => true],
            ['key' => 'revenue', 'label' => 'Revenue (ex tax)', 'type' => 'money', 'sum' => true],
            ['key' => 'cost', 'label' => 'Cost', 'type' => 'money', 'sum' => true],
            ['key' => 'profit', 'label' => 'Profit', 'type' => 'money', 'sum' => true],
            ['key' => 'margin', 'label' => 'Margin', 'type' => 'percent'],
            ['key' => 'no_cost', 'label' => 'Lines without cost', 'type' => 'number', 'sum' => true],
        ];
    }

    protected function totals(Collection $rows): ?array
    {
        $t = parent::totals($rows);

        return $t ? $t + ['margin' => $t['revenue'] > 0 ? round(($t['revenue'] - $t['cost']) / $t['revenue'] * 100, 1) : 0] : null;
    }
}
