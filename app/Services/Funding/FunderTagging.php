<?php

namespace App\Services\Funding;

use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use Illuminate\Support\Facades\DB;

/** Tags products with the funder who paid for them; sale lines snapshot that tag when created. */
class FunderTagging
{
    /**
     * @param  array<int, int>  $productIds
     * @return int products whose funder changed
     */
    public function assignProducts(array $productIds, int $funderId, bool $updatePastSales): int
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if ($productIds === []) {
            return 0;
        }

        return DB::transaction(function () use ($productIds, $funderId, $updatePastSales) {
            $changed = Product::whereIn('id', $productIds)
                ->where(fn ($q) => $q->whereNull('funder_id')->orWhere('funder_id', '!=', $funderId))
                ->update(['funder_id' => $funderId]);

            if ($updatePastSales) {
                $variantIds = ProductVariant::whereIn('product_id', $productIds)->pluck('id');
                foreach ($variantIds->chunk(500) as $chunk) {
                    InvoiceItem::whereIn('product_variant_id', $chunk)->update(['funder_id' => $funderId]);
                }
            }

            return $changed;
        });
    }

    /**
     * Products on a received purchase belong to the purchase's funder. A purchase with no funder (NULL: AI/mobile
     * import, quotation PO, or a purchase from before funding existed) means "not specified": nothing is retagged,
     * so existing tags stay and new products stay NULL (counted as the owner).
     */
    public function tagFromPurchase(PurchaseImport $purchase): void
    {
        if ($purchase->funder_id === null) {
            return;
        }

        $items = $purchase->items()->get(['product_id', 'product_variant_id']);
        $ids = $items->pluck('product_id')->filter()->all();
        $viaVariant = $items->whereNull('product_id')->pluck('product_variant_id')->filter()->all();
        if ($viaVariant) {
            $ids = array_merge($ids, ProductVariant::whereIn('id', $viaVariant)->pluck('product_id')->all());
        }

        $this->assignProducts($ids, (int) $purchase->funder_id, false);
    }
}
