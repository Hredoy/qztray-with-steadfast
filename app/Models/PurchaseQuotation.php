<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseQuotation extends Model
{
    protected $fillable = ['number', 'supplier_id', 'status', 'valid_until', 'notes', 'user_id'];

    protected $casts = ['valid_until' => 'date'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseQuotationItem::class);
    }

    public function isLocked(): bool
    {
        return $this->status === 'accepted';
    }
}
