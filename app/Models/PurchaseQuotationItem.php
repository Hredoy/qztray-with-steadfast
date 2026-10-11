<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseQuotationItem extends Model
{
    protected $fillable = ['purchase_quotation_id', 'variant_id', 'draft_product_name', 'draft_options', 'qty',
        'quoted_price', 'moq', 'lead_time_days', 'demand_id', 'is_free_stock'];

    protected $casts = ['draft_options' => 'array', 'is_free_stock' => 'boolean'];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
