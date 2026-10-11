<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VariantCostHistory extends Model
{
    protected $table = 'variant_cost_history';

    protected $fillable = ['product_variant_id', 'old_cost', 'new_cost', 'source', 'reference_type', 'reference_id', 'user_id'];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
