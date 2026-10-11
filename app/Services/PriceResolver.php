<?php

namespace App\Services;

use App\Exceptions\NoPriceDefined;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\ProductVariant;
use App\Models\VariantPrice;

/**
 * Single source of unit prices. Customer's group list (best qty tier) wins; otherwise the default (Retail) list.
 * A price of 0 counts as defined (Day 29 cleans zero prices); only a missing row throws.
 */
class PriceResolver
{
    /** @return array{unit_price: string, compare_at: ?string, list: string, source: 'group'|'default'} */
    public function resolve(ProductVariant $variant, int $qty = 1, ?Customer $customer = null): array
    {
        $groupList = $customer?->group?->priceList;
        $default = PriceList::default();

        foreach (array_filter([[$groupList, 'group'], [$default, 'default']], fn ($p) => $p[0]) as [$list, $source]) {
            $row = VariantPrice::where('product_variant_id', $variant->id)
                ->where('price_list_id', $list->id)->where('min_qty', '<=', max(1, $qty))
                ->orderByDesc('min_qty')->first();
            if ($row) {
                return ['unit_price' => $row->price, 'compare_at' => $row->compare_at, 'list' => $list->code, 'source' => $source];
            }
        }

        throw new NoPriceDefined("No price defined for variant {$variant->id}");
    }
}
