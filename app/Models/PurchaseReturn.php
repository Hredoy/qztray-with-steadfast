<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReturn extends Model
{
    protected $fillable = ['number', 'supplier_id', 'purchase_import_id', 'warehouse_id', 'returned_at', 'total', 'credit_applied', 'notes', 'user_id'];

    protected $casts = ['returned_at' => 'date'];

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReturnItem::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseImport(): BelongsTo
    {
        return $this->belongsTo(PurchaseImport::class);
    }
}
