<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariant extends Model
{
    use HasFactory;

    protected $fillable = ['product_id', 'variant_name', 'sku', 'cost_price', 'sale_price', 'stock',
        'barcode', 'option_values', 'legacy_variant_name', 'reorder_level', 'last_cost', 'avg_cost', 'is_default', 'is_active'];

    protected $casts = ['option_values' => 'array', 'is_default' => 'boolean', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        // Every sale_price write (controller, sync, excel) lands in the Retail price row.
        static::saved(function (self $v) {
            if ($v->wasRecentlyCreated || $v->wasChanged('sale_price')) {
                $retail = PriceList::where('is_default', true)->value('id');
                $retail && VariantPrice::updateOrCreate(
                    ['product_variant_id' => $v->id, 'price_list_id' => $retail, 'min_qty' => 1],
                    ['price' => $v->sale_price ?? 0],
                );
            }
        });
    }

    /** Disabled variants are hidden from pickers/lookups unless they still hold stock. */
    public function scopeSellable($q)
    {
        return $q->where(fn ($w) => $w->where('is_active', true)->orWhere('stock', '>', 0));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function costHistory(): HasMany
    {
        return $this->hasMany(VariantCostHistory::class);
    }

    public function purchaseImportItems(): HasMany
    {
        return $this->hasMany(PurchaseImportItem::class, 'product_variant_id');
    }
}

