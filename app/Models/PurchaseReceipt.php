<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReceipt extends Model
{
    protected $fillable = ['purchase_import_id', 'warehouse_id', 'received_at', 'user_id', 'notes', 'idempotency_key'];

    protected $casts = ['received_at' => 'datetime'];

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReceiptItem::class);
    }

    public function purchaseImport(): BelongsTo
    {
        return $this->belongsTo(PurchaseImport::class);
    }
}
