<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseReturnItem extends Model
{
    protected $fillable = ['purchase_return_id', 'purchase_import_item_id', 'product_variant_id', 'quantity', 'unit_cost', 'total'];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function purchaseImportItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseImportItem::class);
    }
}
