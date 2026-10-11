<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleQuotationItem extends Model
{
    protected $fillable = ['sale_quotation_id', 'product_variant_id', 'name', 'sku', 'qty', 'unit_price', 'discount', 'discount_type', 'tax_rate', 'line_total'];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
