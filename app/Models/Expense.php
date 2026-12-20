<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    public const CATEGORIES = ['rent', 'ads', 'salaries', 'packaging', 'own_courier_cost', 'utilities', 'misc'];

    protected $fillable = [
        'category', 'amount', 'date', 'description', 'is_recurring', 'recurrence_interval', 'cash_account_id', 'funder_id',
    ];

    protected $casts = [
        'date' => 'date',
        'is_recurring' => 'boolean',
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
