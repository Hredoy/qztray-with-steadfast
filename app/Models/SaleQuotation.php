<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaleQuotation extends Model
{
    protected $fillable = [
        'number', 'customer_id', 'name', 'phone', 'address', 'status', 'valid_until', 'notes',
        'order_discount', 'order_discount_type', 'delivery_charge', 'subtotal', 'discount_total', 'tax_total', 'grand_total',
        'converted_invoice_id', 'order_note_id', 'user_id',
    ];

    protected $casts = ['valid_until' => 'date'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleQuotationItem::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'converted_invoice_id');
    }

    public function isLocked(): bool
    {
        return in_array($this->status, ['converted', 'rejected', 'expired'], true);
    }
}
