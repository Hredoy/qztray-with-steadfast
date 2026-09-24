<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WholesaleOrder extends Model
{
    protected $fillable = [
        'order_number',
        'movedrop_order_id',
        'movedrop_product_id',
        'movedrop_variation_id',
        'sku',
        'product_name',
        'variation_name',
        'quantity',
        'unit_price',
        'delivery_charge',
        'local_delivery_charge',
        'total',
        'customer_name',
        'customer_phone',
        'customer_email',
        'customer_address',
        'status',
        'tracking_code',
        'tracking_status',
        'tracking_payload',
        'notes',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'delivery_charge' => 'decimal:2',
        'local_delivery_charge' => 'decimal:2',
        'total' => 'decimal:2',
        'tracking_payload' => 'array',
    ];
}
