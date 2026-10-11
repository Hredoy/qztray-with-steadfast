<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerLedgerEntry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'customer_ledger';

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime'];
}
