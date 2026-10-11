<?php

namespace App\Support\Catalog;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

/** Evaluates a smart-collection rules array: brand_id, category_id, status, in_stock, price_min, price_max. */
class CollectionRules
{
    public static function query(array $rules): Builder
    {
        $q = Product::query();
        foreach (['brand_id', 'category_id', 'status'] as $k) {
            if (filled($rules[$k] ?? null)) {
                $q->where($k, $rules[$k]);
            }
        }
        $stock = ! empty($rules['in_stock']);
        $min = $rules['price_min'] ?? null;
        $max = $rules['price_max'] ?? null;
        if ($stock || filled($min) || filled($max)) {
            // One variant must satisfy stock and price together.
            $q->whereHas('variants', function ($v) use ($stock, $min, $max) {
                $v->when($stock, fn ($x) => $x->where('stock', '>', 0))
                    ->when(filled($min), fn ($x) => $x->where('sale_price', '>=', $min))
                    ->when(filled($max), fn ($x) => $x->where('sale_price', '<=', $max));
            });
        }

        return $q;
    }
}
