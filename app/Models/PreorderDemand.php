<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PreorderDemand extends Model
{
    public const OPEN = 'open';
    public const QUOTED = 'quoted';
    public const ORDERED = 'ordered';
    public const PARTIAL = 'partial';
    public const ALLOCATED = 'allocated';
    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'invoice_id', 'invoice_item_id', 'variant_id', 'customer_id', 'qty', 'qty_allocated', 'deposit_at', 'status',
        'purchase_quotation_item_id', 'purchase_item_id',
    ];

    protected $casts = ['deposit_at' => 'datetime'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PreorderAllocation::class, 'demand_id');
    }

    public function remaining(): int
    {
        return max(0, $this->qty - $this->qty_allocated);
    }
}
