<?php

namespace App\Services\Reports\Sales;

use App\Models\Invoice;
use App\Services\Reports\ReportQuery;
use Illuminate\Support\Collection;

/** Orders and money per calendar day. Recognised revenue only (a pre-order counts on delivery) and no cancelled / returned orders. */
class SalesByDay extends ReportQuery
{
    public static function key(): string
    {
        return 'sales.by_day';
    }

    public function title(): string
    {
        return 'Sales by day';
    }

    public function columns(): array
    {
        return [
            ['key' => 'day', 'label' => 'Day', 'type' => 'date'],
            ['key' => 'orders', 'label' => 'Orders', 'type' => 'number', 'sum' => true],
            ['key' => 'discount', 'label' => 'Discounts', 'type' => 'money', 'sum' => true],
            ['key' => 'tax', 'label' => 'Tax', 'type' => 'money', 'sum' => true],
            ['key' => 'delivery', 'label' => 'Delivery', 'type' => 'money', 'sum' => true],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'sum' => true],
            ['key' => 'average', 'label' => 'Average order', 'type' => 'money'],
        ];
    }

    protected function rows(array $f): Collection
    {
        $day = $this->dayExpr('created_at');

        return Invoice::query()->countsAsOrder()->revenueRecognised()->whereBetween('created_at', $this->bounds($f))
            ->selectRaw("{$day} as day, COUNT(*) as orders, SUM(discount_total) as discount, SUM(tax_total) as tax, SUM(delivery_charge) as delivery, SUM(grand_total) as total")
            ->groupBy('day')->orderBy('day')->get()
            ->map(fn ($r) => [
                'day' => $r->day, 'orders' => (int) $r->orders, 'discount' => round((float) $r->discount, 2), 'tax' => round((float) $r->tax, 2),
                'delivery' => round((float) $r->delivery, 2), 'total' => round((float) $r->total, 2), 'average' => $r->orders ? round((float) $r->total / $r->orders, 2) : 0,
            ]);
    }

    protected function totals(Collection $rows): ?array
    {
        $t = parent::totals($rows);

        return $t ? $t + ['average' => $t['orders'] ? round($t['total'] / $t['orders'], 2) : 0] : null;
    }
}
