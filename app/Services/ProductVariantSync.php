<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

/**
 * Syncs a variable product's options and generates the variant matrix server-side.
 * Existing variants are matched by option_values (or id) so their IDs never change;
 * variants no longer in the matrix are deleted only when nothing references them.
 */
class ProductVariantSync
{
    // Invoices keep no variant ids (free text only), so sales are covered by the text guard in isReferenced().
    private const REFERENCING_TABLES = ['purchase_import_items', 'stock_adjustments', 'stock_movements', 'stock_take_items', 'variant_cost_history',
        'invoice_items', 'purchase_receipt_items', 'purchase_return_items', 'sale_quotation_items', 'sale_return_items', 'web_order_items', 'price_changes'];

    public function sync(Product $product, array $options, array $overrides = [], array $defaults = []): void
    {
        DB::transaction(function () use ($product, $options, $overrides, $defaults) {
            $product->options()->delete(); // values cascade; nothing else points at options
            foreach (array_values($options) as $i => $o) {
                $opt = $product->options()->create(['name' => $o['name'], 'position' => $i]);
                foreach (array_values($o['values']) as $j => $val) {
                    $opt->values()->create(['value' => $val, 'position' => $j]);
                }
            }

            $existing = $product->variants()->get();
            $kept = [];
            foreach ($this->combinations($options) as $combo) {
                $variant = $existing->first(fn ($v) => $v->option_values === $combo || $v->option_values == $combo);
                $over = collect($overrides)->first(fn ($o) => ($variant && ($o['id'] ?? null) == $variant->id)
                    || (($o['option_values'] ?? null) == $combo)) ?? [];

                $fields = array_filter([
                    'sale_price' => $over['sale_price'] ?? ($variant ? null : ($defaults['sale_price'] ?? null)),
                    'cost_price' => $over['cost_price'] ?? ($variant ? null : ($defaults['cost_price'] ?? null)),
                    'reorder_level' => $over['reorder_level'] ?? ($variant ? null : ($defaults['reorder_level'] ?? null)),
                    'sku' => ($over['sku'] ?? null) ?: null,
                    'barcode' => ($over['barcode'] ?? null) ?: null,
                ], fn ($x) => $x !== null);
                $fields += ['option_values' => $combo, 'variant_name' => implode(' / ', $combo)];
                if (array_key_exists('is_active', $over)) {
                    $fields['is_active'] = (bool) $over['is_active'];
                }

                if ($variant) {
                    // Existing variant: cost changes go through CostService (history source 'manual', last_cost/avg_cost).
                    $newCost = $fields['cost_price'] ?? null;
                    unset($fields['cost_price']);
                    $variant->update($fields);
                    if ($newCost !== null && round((float) $newCost, 2) !== round((float) $variant->cost_price, 2)) {
                        app(CostService::class)->setLastCost($variant, (float) $newCost, 'manual', null, auth()->user());
                    }
                } else {
                    $variant = $product->variants()->create($fields + ['stock' => 0]);
                    \App\Http\Controllers\ProductController::openingStock($variant, $over['opening_stock'] ?? 0);
                }
                $kept[] = $variant->id;
            }

            foreach ($existing->whereNotIn('id', $kept) as $gone) {
                $this->isReferenced($gone) ? $gone->update(['is_active' => false]) : $gone->delete();
            }
        });
    }

    /** @return list<array<string,string>> */
    public function combinations(array $options): array
    {
        $out = [[]];
        foreach ($options as $o) {
            $next = [];
            foreach ($out as $partial) {
                foreach ($o['values'] as $val) {
                    $next[] = $partial + [$o['name'] => $val];
                }
            }
            $out = $next;
        }

        return $out;
    }

    public function isReferenced(ProductVariant $v): bool
    {
        if ($v->stock != 0 || DB::table('stock_levels')->where('product_variant_id', $v->id)->where(fn ($q) => $q->where('on_hand', '!=', 0)->orWhere('reserved', '!=', 0))->exists()) {
            return true;
        }
        foreach (self::REFERENCING_TABLES as $t) {
            if (DB::table($t)->where('product_variant_id', $v->id)->exists()) {
                return true;
            }
        }

        foreach (['preorder_demands', 'purchase_quotation_items'] as $t) {
            if (DB::table($t)->where('variant_id', $v->id)->exists()) {
                return true;
            }
        }

        return $this->soldInText($v);
    }

    /**
     * Soft guard: sku / variant name appearing in invoice instruction+notes or order-note product lists.
     * Cost: unindexed LIKE scans of invoices+order_notes per removed variant; fine at shop scale, only runs
     * for variants being dropped. Over-matches (generic names) on purpose: false positive = disabled, not deleted.
     */
    private function soldInText(ProductVariant $v): bool
    {
        foreach (array_filter([$v->sku, $v->variant_name]) as $needle) {
            $like = '%'.addcslashes($needle, '%_\\').'%';
            if (DB::table('invoices')->where(fn ($q) => $q->where('instruction', 'like', $like)->orWhere('notes', 'like', $like))->exists()
                || DB::table('order_notes')->where('product_list', 'like', $like)->exists()) {
                return true;
            }
        }

        return false;
    }
}
