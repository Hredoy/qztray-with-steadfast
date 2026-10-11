<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['product_variant_id', 'price_list_id', 'old_price', 'new_price', 'source', 'user_id'];
}
