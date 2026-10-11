<?php

namespace App\Services\Reports\Purchase;

use App\Models\PurchaseImport;
use App\Services\Reports\ReportQuery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** What we owe each supplier, aged from the supplier's invoice date. A point-in-time report: the date range does not apply. */
class SupplierAging extends ReportQuery
{
    public static function key(): string
    {
        return 'purchase.supplier_aging';
    }

    public function title(): string
    {
        return 'Supplier aging';
    }

    public function group(): string
    {
        return 'purchase';
    }

    public function usesDates(): bool
    {
        return false;
    }

    public function columns(): array
    {
        return [
            ['key' => 'supplier', 'label' => 'Supplier', 'type' => 'text'],
            ['key' => 'invoices', 'label' => 'Open purchases', 'type' => 'number', 'sum' => true],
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
        PurchaseImport::query()->whereIn('status', PurchaseReport::COUNTED)->where('due', '>', 0)
            ->when($f['q'], fn ($q, $s) => $q->where('supplier', 'like', "%{$s}%"))
            ->orderBy('id')->get(['id', 'supplier_id', 'supplier', 'due', 'invoice_date', 'created_at'])
            ->each(function ($p) use (&$rows, $today) {
                $age = (int) ($p->invoice_date ?? $p->created_at)->startOfDay()->diffInDays($today, true);
                $b = $age <= 30 ? 'd30' : ($age <= 60 ? 'd60' : ($age <= 90 ? 'd90' : 'd90p'));
                $k = $p->supplier_id ?? 'n:'.$p->supplier;
                $rows[$k] ??= ['supplier' => $p->supplier ?: '(no supplier)', 'invoices' => 0, 'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0, 'd90p' => 0.0, 'due' => 0.0];
                $rows[$k]['invoices']++;
                $rows[$k][$b] = round($rows[$k][$b] + (float) $p->due, 2);
                $rows[$k]['due'] = round($rows[$k]['due'] + (float) $p->due, 2);
            });

        return collect($rows)->sortByDesc('due')->values();
    }
}
