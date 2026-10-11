<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PreorderAllocation extends Model
{
    protected $fillable = ['demand_id', 'purchase_receipt_item_id', 'qty', 'overridden_by'];

    public function demand(): BelongsTo
    {
        return $this->belongsTo(PreorderDemand::class, 'demand_id');
    }
}
