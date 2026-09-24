<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    protected $fillable = [
        'customer_id',
        'order_note_id',
        'invoice_id',
        'stead_fast_id',
        'courier',
        'pathao_consignment_id',
        'pathao_meta',
        'carrybee_consignment_id',
        'carrybee_meta',
        'delivery_status',
        'delivery_status_checked_at',
        'tracking_logs',
        'wgt',
        'name',
        'phone',
        'address',
        'cod',
        'delivery_type',
        'total',
        'instruction',
        'notes',
    ];

    protected $casts = [
        'tracking_logs' => 'array',
        'pathao_meta' => 'array',
        'carrybee_meta' => 'array',
        'delivery_status_checked_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function orderNote(): BelongsTo
    {
        return $this->belongsTo(OrderNote::class);
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }
}
