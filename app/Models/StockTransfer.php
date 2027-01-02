<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTransfer extends Model
{
    protected $guarded = [];

    protected $casts = ['qty' => 'integer', 'from_variant_id' => 'integer', 'to_variant_id' => 'integer', 'user_id' => 'integer'];

    public function from(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'from_variant_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'to_variant_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
