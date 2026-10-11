<?php

namespace App\Services\Reports\Sales;

use App\Models\Invoice;
use App\Services\Reports\ReportQuery;
use Illuminate\Support\Collection;

/** Who bought most in the period. Walk-in sales without a customer are grouped on one line. */
class SalesByCustomer extends ReportQuery
{
    public static function key(): string
    {
        return 'sales.by_customer';
    }

    public function title(): string
    {
        return 'Sales by customer';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Customer', 'type' => 'text'],
            ['key' => 'phone', 'label' => 'Phone', 'type' => 'text'],
            ['key' => 'orders', 'label' => 'Orders', 'type' => 'number', 'sum' => true],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'sum' => true],
            ['key' => 'average', 'label' => 'Average order', 'type' => 'money'],
            ['key' => 'last_order', 'label' => 'Last order', 'type' => 'date'],
        ];
    }

    protected function rows(array $f): Collection
    {
        return Invoice::query()->leftJoin('customers', 'customers.id', '=', 'invoices.customer_id')
            ->countsAsOrder()->revenueRecognised()->whereBetween('invoices.created_at', $this->bounds($f))
            ->when($f['q'], fn ($q, $s) => $q->where(fn ($w) => $w->where('customers.name', 'like', "%{$s}%")->orWhere('customers.phone', 'like', "%{$s}%")->orWhere('invoices.name', 'like', "%{$s}%")))
            ->selectRaw('COALESCE(invoices.customer_id, 0) as cid, MAX(COALESCE(customers.name, invoices.name)) as name, MAX(COALESCE(customers.phone, invoices.phone)) as phone, COUNT(*) as orders, SUM(invoices.grand_total) as total, MAX(invoices.created_at) as last_order')
            ->groupBy('cid')->orderByDesc('total')->get()
            ->map(fn ($r) => [
                'name' => $r->cid ? $r->name : '(walk-in / no customer)', 'phone' => $r->cid ? $r->phone : '', 'orders' => (int) $r->orders, 'total' => round((float) $r->total, 2),
                'average' => $r->orders ? round((float) $r->total / $r->orders, 2) : 0, 'last_order' => substr((string) $r->last_order, 0, 10),
            ]);
    }

    protected function totals(Collection $rows): ?array
    {
        $t = parent::totals($rows);

        return $t ? $t + ['average' => $t['orders'] ? round($t['total'] / $t['orders'], 2) : 0] : null;
    }
}
