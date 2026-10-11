<?php

namespace App\Services\Reports\Customer;

use App\Models\Invoice;
use App\Services\Reports\ReportQuery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Customer dues aged by order date (same rules as the Receivables page). Point-in-time. */
class CustomerReceivables extends ReportQuery
{
    public static function key(): string
    {
        return 'customer.receivables';
    }

    public function title(): string
    {
        return 'Customer receivables';
    }

    public function group(): string
    {
        return 'customer';
    }

    public function usesDates(): bool
    {
        return false;
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Customer', 'type' => 'text'],
            ['key' => 'phone', 'label' => 'Phone', 'type' => 'text'],
            ['key' => 'invoices', 'label' => 'Open invoices', 'type' => 'number', 'sum' => true],
            ['key' => 'd30', 'label' => '0-30 days', 'type' => 'money', 'sum' => true],
            ['key' => 'd60', 'label' => '31-60 days', 'type' => 'money', 'sum' => true],
            ['key' => 'd90', 'label' => '61-90 days', 'type' => 'money', 'sum' => true],
            ['key' => 'd90p', 'label' => 'Over 90 days', 'type' => 'money', 'sum' => true],
            ['key' => 'due', 'label' => 'Total due', 'type' => 'money', 'sum' => true],
        ];
    }

    protected function rows(array $f): Collection
    {
        $today = CarbonImmutable::today();
        $rows = [];
        Invoice::with('customer:id,name,phone')->whereNotNull('customer_id')->where('due_amount', '>', 0)->where('stock_state', '!=', 'legacy')
            ->whereNotIn('fulfillment_status', ['cancelled', 'returned'])
            ->when($f['q'], fn ($q, $s) => $q->whereHas('customer', fn ($c) => $c->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")))
            ->orderBy('id')->get()->each(function (Invoice $i) use (&$rows, $today) {
                $age = (int) $i->created_at->startOfDay()->diffInDays($today, true);
                $b = $age <= 30 ? 'd30' : ($age <= 60 ? 'd60' : ($age <= 90 ? 'd90' : 'd90p'));
                $rows[$i->customer_id] ??= ['name' => $i->customer->name, 'phone' => $i->customer->phone, 'invoices' => 0, 'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0, 'd90p' => 0.0, 'due' => 0.0];
                $rows[$i->customer_id]['invoices']++;
                $rows[$i->customer_id][$b] = round($rows[$i->customer_id][$b] + (float) $i->due_amount, 2);
                $rows[$i->customer_id]['due'] = round($rows[$i->customer_id]['due'] + (float) $i->due_amount, 2);
            });

        return collect($rows)->sortByDesc('due')->values();
    }
}
