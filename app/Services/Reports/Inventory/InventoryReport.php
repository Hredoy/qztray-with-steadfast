<?php

namespace App\Services\Reports\Inventory;

use App\Models\ProductVariant;
use App\Services\Reports\ReportQuery;
use Illuminate\Database\Eloquent\Builder;

/**
 * Day 75: stock figures come from stock_levels (the ledger-backed numbers), never from the legacy product_variants.stock.
 * on_hand and reserved are summed over warehouses; available = on_hand - reserved. Cost per unit prefers the average cost,
 * then the last purchase cost, then the cost typed on the variant.
 */
abstract class InventoryReport extends ReportQuery
{
    public function group(): string
    {
        return 'inventory';
    }

    protected const COST = 'COALESCE(NULLIF(product_variants.avg_cost, 0), NULLIF(product_variants.last_cost, 0), product_variants.cost_price, 0)';

    /** One row per variant with on_hand / reserved. @return Builder<ProductVariant> */
    protected function variants(?string $q = null): Builder
    {
        return ProductVariant::query()
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('stock_levels', 'stock_levels.product_variant_id', '=', 'product_variants.id')
            ->when($q, fn ($b, $s) => $b->where(fn ($w) => $w->where('products.name', 'like', "%{$s}%")->orWhere('product_variants.sku', 'like', "%{$s}%")->orWhere('product_variants.variant_name', 'like', "%{$s}%")))
            ->groupBy('product_variants.id');
    }

    protected function select(string $extra = ''): string
    {
        return 'product_variants.id as vid, MAX(products.name) as pname, MAX(product_variants.variant_name) as vname, MAX(product_variants.sku) as sku, '
            .'COALESCE(SUM(stock_levels.on_hand), 0) as on_hand, COALESCE(SUM(stock_levels.reserved), 0) as reserved, '
            .'MAX('.self::COST.') as unit_cost, MAX(COALESCE(product_variants.sale_price, 0)) as sale_price, MAX(COALESCE(product_variants.reorder_level, 0)) as reorder_level'
            .($extra ? ', '.$extra : '');
    }

    protected function label(object $r): string
    {
        return trim($r->pname.' '.$r->vname);
    }
}
