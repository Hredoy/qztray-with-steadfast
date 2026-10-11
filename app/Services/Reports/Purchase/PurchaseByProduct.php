<?php

namespace App\Services\Reports\Purchase;

use App\Models\PurchaseImportItem;
use Illuminate\Support\Collection;

class PurchaseByProduct extends PurchaseReport
{
    public static function key(): string
    {
        return 'purchase.by_product';
    }

    public function title(): string
    {
        return 'Purchases by product';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Product', 'type' => 'text'],
            ['key' => 'purchases', 'label' => 'Purchases', 'type' => 'number', 'sum' => true],
            ['key' => 'qty', 'label' => 'Units', 'type' => 'number', 'sum' => true],
            ['key' => 'total', 'label' => 'Cost', 'type' => 'money', 'sum' => true],
            ['key' => 'average', 'label' => 'Average unit cost', 'type' => 'money'],
        ];
    }

    protected function rows(array $f): Collection
    {
        $date = 'COALESCE(purchase_imports.invoice_date, '.$this->dayExpr('purchase_imports.created_at').')';

        return PurchaseImportItem::query()->join('purchase_imports', 'purchase_imports.id', '=', 'purchase_import_items.purchase_import_id')
            ->whereIn('purchase_imports.status', self::COUNTED)->whereRaw("{$date} BETWEEN ? AND ?", [$f['from'], $f['to']])
            ->when($f['q'], fn ($q, $s) => $q->where('purchase_import_items.product_name', 'like', "%{$s}%"))
            ->selectRaw("COALESCE(purchase_import_items.product_variant_id, 0) as variant, CASE WHEN purchase_import_items.product_variant_id IS NULL THEN purchase_import_items.product_name ELSE NULL END as nm, MAX(purchase_import_items.product_name) as pname, MAX(purchase_import_items.variant_name) as vname, COUNT(DISTINCT purchase_imports.id) as purchases, SUM(purchase_import_items.quantity) as qty, SUM(purchase_import_items.total_cost) as total")
            ->groupBy('variant', 'nm')->orderByDesc('total')->get()
            ->map(fn ($r) => [
                'name' => trim($r->pname.' '.$r->vname), 'purchases' => (int) $r->purchases, 'qty' => (int) $r->qty, 'total' => round((float) $r->total, 2),
                'average' => $r->qty ? round((float) $r->total / (int) $r->qty, 2) : 0,
            ]);
    }

    protected function totals(Collection $rows): ?array
    {
        $t = parent::totals($rows);

        return $t ? $t + ['average' => $t['qty'] ? round($t['total'] / $t['qty'], 2) : 0] : null;
    }
}
