<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchasePaymentAllocation extends Model
{
    protected $fillable = ['purchase_payment_id', 'purchase_import_id', 'allocated_amount'];

    public function purchasePayment(): BelongsTo
    {
        return $this->belongsTo(PurchasePayment::class);
    }

    public function purchaseImport(): BelongsTo
    {
        return $this->belongsTo(PurchaseImport::class);
    }
}
