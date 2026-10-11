<?php

namespace App\Services\Reports\Inventory;

use App\Models\StockMovement;
use App\Services\Reports\ReportQuery;
use Illuminate\Support\Collection;

/** The stock ledger for a period: every change to on-hand or reserved stock, newest first (capped at 3000 rows; narrow the range for more). */
class StockMovements extends ReportQuery
{
    public const TYPES = ['purchase', 'purchase_return', 'sale', 'sale_return', 'reserve', 'release', 'adjust', 'adjustment', 'opening', 'damage', 'transfer_in', 'transfer_out'];

    public static function key(): string
    {
        return 'inventory.movements';
    }

    public function title(): string
    {
        return 'Stock movements';
    }

    public function group(): string
    {
        return 'inventory';
    }

    public function filters(): array
    {
        return [['name' => 'type', 'type' => 'select', 'options' => self::TYPES]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'at', 'label' => 'When', 'type' => 'text'],
            ['key' => 'name', 'label' => 'Product', 'type' => 'text'],
            ['key' => 'type', 'label' => 'Type', 'type' => 'text'],
            ['key' => 'qty', 'label' => 'Change', 'type' => 'number', 'sum' => true],
            ['key' => 'reserved_delta', 'label' => 'Reserved change', 'type' => 'number'],
            ['key' => 'on_hand_after', 'label' => 'On hand after', 'type' => 'number'],
            ['key' => 'ref', 'label' => 'Reference', 'type' => 'text'],
            ['key' => 'reason', 'label' => 'Reason', 'type' => 'text'],
            ['key' => 'user', 'label' => 'By', 'type' => 'text'],
        ];
    }

    protected function rows(array $f): Collection
    {
        return StockMovement::query()
            ->join('product_variants', 'product_variants.id', '=', 'stock_movements.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('users', 'users.id', '=', 'stock_movements.user_id')
            ->whereBetween('stock_movements.created_at', $this->bounds($f))
            ->when($f['type'] ?? null, fn ($q, $t) => $q->where('stock_movements.type', $t))
            ->when($f['q'], fn ($q, $s) => $q->where(fn ($w) => $w->where('products.name', 'like', "%{$s}%")->orWhere('product_variants.sku', 'like', "%{$s}%")))
            ->orderByDesc('stock_movements.id')->limit(3000)
            ->get(['stock_movements.*', 'products.name as pname', 'product_variants.variant_name as vname', 'users.name as uname'])
            ->map(fn ($m) => [
                'at' => substr((string) $m->created_at, 0, 16), 'name' => trim($m->pname.' '.$m->vname), 'type' => $m->type, 'qty' => (int) $m->qty, 'reserved_delta' => (int) $m->reserved_delta,
                'on_hand_after' => (int) $m->on_hand_after, 'ref' => $m->ref_type ? $m->ref_type.' #'.$m->ref_id : '', 'reason' => $m->reason, 'user' => $m->uname,
            ]);
    }
}
