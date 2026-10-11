<?php

namespace App\Services\Reports\Customer;

use App\Models\Customer;
use App\Services\Reports\ReportQuery;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** New customers per month, and how many of them have ordered. Months with no sign-ups are omitted. */
class CustomerAcquisition extends ReportQuery
{
    public static function key(): string
    {
        return 'customer.acquisition';
    }

    public function title(): string
    {
        return 'New customers';
    }

    public function group(): string
    {
        return 'customer';
    }

    public function columns(): array
    {
        return [
            ['key' => 'month', 'label' => 'Month', 'type' => 'text'],
            ['key' => 'new', 'label' => 'New customers', 'type' => 'number', 'sum' => true],
            ['key' => 'ordered', 'label' => 'Who have ordered', 'type' => 'number', 'sum' => true],
            ['key' => 'rate', 'label' => 'Conversion', 'type' => 'percent'],
            ['key' => 'spent', 'label' => 'Their total spend', 'type' => 'money', 'sum' => true],
        ];
    }

    protected function rows(array $f): Collection
    {
        $month = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', created_at)" : "DATE_FORMAT(created_at, '%Y-%m')";

        return Customer::query()->whereBetween('created_at', $this->bounds($f))
            ->selectRaw("{$month} as month, COUNT(*) as new, SUM(CASE WHEN orders_count > 0 THEN 1 ELSE 0 END) as ordered, SUM(total_spent) as spent")
            ->groupBy('month')->orderBy('month')->get()
            ->map(fn ($r) => ['month' => $r->month, 'new' => (int) $r->new, 'ordered' => (int) $r->ordered, 'rate' => $r->new ? round($r->ordered / $r->new * 100, 1) : 0, 'spent' => round((float) $r->spent, 2)]);
    }

    protected function totals(Collection $rows): ?array
    {
        $t = parent::totals($rows);

        return $t ? $t + ['rate' => $t['new'] ? round($t['ordered'] / $t['new'] * 100, 1) : 0] : null;
    }
}
