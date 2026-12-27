<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An order from the shop, waiting for staff. It is not a sale: nothing touches stock or money until it is approved. */
class WebOrder extends Model
{
    protected $guarded = [];

    protected $hidden = ['token_hash', 'client_key'];

    protected $casts = ['pricing' => 'array'];

    public function items(): HasMany
    {
        return $this->hasMany(WebOrderItem::class);
    }

    /** Unpaid cash-on-delivery orders reserve stock and coupons only this long, so fake ones cannot tie them up. */
    public const UNPAID_HOLD_HOURS = 24;

    /** Waiting orders that still reserve stock and coupon uses. */
    public function scopeHolding($query)
    {
        return $query->where('status', 'pending')
            ->where(fn ($q) => $q->where('payment_method', '!=', 'cod')->orWhere('created_at', '>', now()->subHours(self::UNPAID_HOLD_HOURS)));
    }

    public function invoice(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** Approved orders whose customer has sent a balance payment that staff have not checked. */
    public function scopeBalanceWaiting($query)
    {
        return $query->where('status', 'approved')->whereHas('proofs', fn ($q) => $q->where('status', 'pending'));
    }

    public function proofs(): HasMany
    {
        return $this->hasMany(WebPaymentProof::class);
    }
}
