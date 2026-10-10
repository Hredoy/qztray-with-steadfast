<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $fillable = ['name', 'phone', 'address', 'notes'];

    public function purchaseImports(): HasMany
    {
        return $this->hasMany(PurchaseImport::class);
    }

    public function purchasePayments(): HasMany
    {
        return $this->hasMany(PurchasePayment::class);
    }

    public function totalDue(): float
    {
        return (float) $this->purchaseImports()->sum('due');
    }
}
