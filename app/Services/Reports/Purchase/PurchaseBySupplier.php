<?php

namespace App\Services\Reports\Purchase;

use Illuminate\Support\Collection;

class PurchaseBySupplier extends PurchaseReport
{
    public static function key(): string
    {
        return 'purchase.by_supplier';
    }

    public function title(): string
    {
        return 'Purchases by supplier';
    }

    public function columns(): array
    {
        return [
            ['key' => 'supplier', 'label' => 'Supplier', 'type' => 'text'],
            ['key' => 'purchases', 'label' => 'Purchases', 'type' => 'number', 'sum' => true],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'sum' => true],
            ['key' => 'paid', 'label' => 'Paid', 'type' => 'money', 'sum' => true],
            ['key' => 'due', 'label' => 'Due', 'type' => 'money', 'sum' => true],
        ];
    }

    protected function rows(array $f): Collection
    {
        return $this->purchases($f)
            ->when($f['q'], fn ($q, $s) => $q->where('purchase_imports.supplier', 'like', "%{$s}%"))
            ->selectRaw("COALESCE(purchase_imports.supplier_id, 0) as sid, CASE WHEN purchase_imports.supplier_id IS NULL THEN purchase_imports.supplier ELSE NULL END as nm, MAX(COALESCE(purchase_imports.supplier, '')) as name, COUNT(*) as purchases, SUM(purchase_imports.total_amount) as total, SUM(purchase_imports.amount_paid) as paid, SUM(purchase_imports.due) as due")
            ->groupBy('sid', 'nm')->orderByDesc('total')->get()
            ->map(fn ($r) => ['supplier' => $r->name ?: '(no supplier)', 'purchases' => (int) $r->purchases, 'total' => round((float) $r->total, 2), 'paid' => round((float) $r->paid, 2), 'due' => round((float) $r->due, 2)]);
    }
}
