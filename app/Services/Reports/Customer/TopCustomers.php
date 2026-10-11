<?php

namespace App\Services\Reports\Customer;

use App\Models\Customer;
use App\Services\Customers\CustomerSegments;
use App\Services\Reports\ReportQuery;
use Illuminate\Support\Collection;

/** Lifetime ranking from the cached customer stats (see CustomerStats). The date range does not apply. */
class TopCustomers extends ReportQuery
{
    public static function key(): string
    {
        return 'customer.top';
    }

    public function title(): string
    {
        return 'Top customers';
    }

    public function group(): string
    {
        return 'customer';
    }

    public function usesDates(): bool
    {
        return false;
    }

    public function filters(): array
    {
        return [['name' => 'segment', 'type' => 'select', 'options' => CustomerSegments::ALL]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Customer', 'type' => 'text'],
            ['key' => 'code', 'label' => 'Code', 'type' => 'text'],
            ['key' => 'phone', 'label' => 'Phone', 'type' => 'text'],
            ['key' => 'segment', 'label' => 'Segment', 'type' => 'text'],
            ['key' => 'orders', 'label' => 'Orders', 'type' => 'number', 'sum' => true],
            ['key' => 'spent', 'label' => 'Total spent', 'type' => 'money', 'sum' => true],
            ['key' => 'average', 'label' => 'Average order', 'type' => 'money'],
            ['key' => 'last_order', 'label' => 'Last order', 'type' => 'date'],
            ['key' => 'points', 'label' => 'Loyalty points', 'type' => 'number'],
        ];
    }

    protected function rows(array $f): Collection
    {
        $segments = new CustomerSegments;
        $q = Customer::query()->where('orders_count', '>', 0)
            ->when($f['q'], fn ($b, $s) => $b->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%")))
            ->when($f['segment'] ?? null, fn ($b, $s) => $segments->scope($b, $s));

        return $q->orderByDesc('total_spent')->limit(500)->get()->map(fn (Customer $c) => [
            'name' => $c->name, 'code' => $c->code, 'phone' => $c->phone, 'segment' => $segments->for($c), 'orders' => (int) $c->orders_count, 'spent' => round((float) $c->total_spent, 2),
            'average' => $c->orders_count ? round((float) $c->total_spent / $c->orders_count, 2) : 0, 'last_order' => $c->last_order_at?->toDateString(), 'points' => (int) $c->loyalty_points,
        ]);
    }

    protected function totals(Collection $rows): ?array
    {
        $t = parent::totals($rows);

        return $t ? $t + ['average' => $t['orders'] ? round($t['spent'] / $t['orders'], 2) : 0] : null;
    }
}
