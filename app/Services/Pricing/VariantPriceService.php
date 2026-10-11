<?php

namespace App\Services\Pricing;

use App\Models\PriceChange;
use App\Models\PriceList;
use App\Models\ProductVariant;
use App\Models\VariantPrice;
use Illuminate\Support\Facades\DB;

/** Single writer for variant_prices. Retail tier-1 price is mirrored into product_variants.sale_price (and vice versa via ProductVariant::saved). */
class VariantPriceService
{
    public function setPrice(ProductVariant $variant, float $price, ?PriceList $list = null, int $minQty = 1, ?float $compareAt = null, ?string $source = null): VariantPrice
    {
        $list ??= PriceList::default();

        return DB::transaction(function () use ($variant, $price, $list, $minQty, $compareAt, $source) {
            $key = ['product_variant_id' => $variant->id, 'price_list_id' => $list->id, 'min_qty' => $minQty];
            $old = VariantPrice::where($key)->value('price');
            $row = VariantPrice::updateOrCreate($key, ['price' => $price, 'compare_at' => $compareAt]);
            // Audit only when a source is given (bulk editor) and the tier-1 price actually changed.
            if ($source && $minQty === 1 && ($old === null || (float) $old !== $price)) {
                PriceChange::create(['product_variant_id' => $variant->id, 'price_list_id' => $list->id, 'old_price' => $old,
                    'new_price' => $price, 'source' => $source, 'user_id' => auth()->id()]);
            }
            if ($list->is_default && $minQty === 1) {
                $variant->sale_price = $price;
                $variant->saveQuietly();
            }

            return $row;
        });
    }
}
