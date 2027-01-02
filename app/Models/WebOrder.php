<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An order from the shop, waiting for staff. It is not a sale: nothing touches stock or money until it is approved. */
class WebOrder extends Model
{
    protected $guarded = [];

    protected $hidden = ['token_hash', 'client_key'];

    protected $casts = ['pricing' => 'array', 'hold_expires_at' => 'datetime'];

    public function items(): HasMany
    {
        return $this->hasMany(WebOrderItem::class);
    }

    /** How long the customer has to send payment, and then how long staff have to decide. */
    public const HOLD_HOURS = 24;

    /** Waiting orders that still reserve stock and coupon uses. */
    public function scopeHolding($query)
    {
        return $query->where('status', 'pending')->where('hold_expires_at', '>', now());
    }

    public function isHolding(): bool
    {
        return $this->status === 'pending' && (bool) $this->hold_expires_at?->isFuture();
    }

    /** Pieces of a variant that waiting orders have reserved. */
    public static function heldQty(int $variantId): int
    {
        return (int) WebOrderItem::where('product_variant_id', $variantId)
            ->whereIn('web_order_id', self::holding()->where('type', 'normal')->select('id'))
            ->sum('qty');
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

    /** Devices that hold this order's link. */
    public function pushTokens(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(PushToken::class, 'push_token_web_order');
    }

    public function proofs(): HasMany
    {
        return $this->hasMany(WebPaymentProof::class);
    }
}
