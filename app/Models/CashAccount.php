<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashAccount extends Model
{
    protected $fillable = ['name', 'type', 'opening_balance', 'current_balance'];

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(CashLedgerEntry::class);
    }

    public function capitalTransactions(): HasMany
    {
        return $this->hasMany(CapitalTransaction::class);
    }
}
