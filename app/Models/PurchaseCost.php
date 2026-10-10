<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseCost extends Model
{
    public const TYPES = ['china_local', 'china_to_bd_freight', 'bd_to_local_delivery', 'customs', 'other'];

    protected $fillable = ['purchase_import_id', 'type', 'amount', 'notes'];

    public function purchaseImport(): BelongsTo
    {
        return $this->belongsTo(PurchaseImport::class);
    }
}
