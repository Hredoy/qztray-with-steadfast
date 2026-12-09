<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CapitalTransaction extends Model
{
    protected $fillable = ['cash_account_id', 'type', 'amount', 'date', 'notes', 'funder_id'];

    protected $casts = [
        'date' => 'date',
    ];

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    public function funder(): BelongsTo
    {
        return $this->belongsTo(Funder::class);
    }
}
