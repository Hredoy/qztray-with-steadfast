<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Asset extends Model
{
    public const STATUSES = ['in_use', 'sold', 'disposed'];

    protected $fillable = ['name', 'category', 'cost', 'purchase_date', 'status', 'notes', 'cash_account_id'];

    protected $casts = [
        'purchase_date' => 'date',
    ];

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }
}
