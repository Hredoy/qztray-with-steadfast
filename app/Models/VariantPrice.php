<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VariantPrice extends Model
{
    protected $fillable = ['product_variant_id', 'price_list_id', 'price', 'compare_at', 'min_qty'];
}
