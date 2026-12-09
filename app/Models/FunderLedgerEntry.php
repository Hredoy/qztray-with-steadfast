<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FunderLedgerEntry extends Model
{
    public const TYPE_CAPITAL_IN = 'capital_in';
    public const TYPE_CAPITAL_RETURNED = 'capital_returned';
    public const TYPE_PROFIT_PAID = 'profit_paid';
    public const TYPE_ADJUSTMENT = 'adjustment';

    protected $fillable = ['funder_id', 'type', 'amount', 'date', 'cash_account_id', 'notes'];

    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function funder(): BelongsTo
    {
        return $this->belongsTo(Funder::class);
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }
}
