<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTake extends Model
{
    protected $guarded = [];

    protected $casts = ['applied_at' => 'datetime'];

    public function items(): HasMany
    {
        return $this->hasMany(StockTakeItem::class);
    }
}
