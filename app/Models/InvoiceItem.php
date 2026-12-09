<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        // Snapshot who funded the product at sale time; must never block a sale.
        static::creating(function (self $item) {
            if ($item->funder_id !== null) {
                return;
            }
            try {
                $item->funder_id = ($item->product_variant_id
                    ? Product::whereKey(ProductVariant::whereKey($item->product_variant_id)->value('product_id'))->value('funder_id')
                    : null) ?? Funder::owner()->id;
            } catch (\Throwable $e) {
                report($e);
                // fall back to the owner when that can be resolved; still never throw
                try {
                    $item->funder_id = Funder::owner()->id;
                } catch (\Throwable) {
                }
            }
        });
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function funder(): BelongsTo
    {
        return $this->belongsTo(Funder::class);
    }
}
