<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shipment extends Model
{
    protected $guarded = [];

    protected $casts = ['payload' => 'array', 'booked_at' => 'datetime', 'cod_amount' => 'decimal:2', 'cost' => 'decimal:2'];

    protected static function booted(): void
    {
        static::created(fn (Shipment $s) => \App\Services\Push\Notify::invoice($s->invoice_id, 'booked'));
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    /** Map a courier's raw delivery_status to booked|in_transit|delivered|returned|cancelled. */
    public static function statusFromDelivery(?string $raw): string
    {
        $s = strtolower(trim((string) $raw));

        return match (true) {
            $s === '' => 'booked',
            in_array($s, ['delivered', 'partial_delivered'], true) => 'delivered',
            str_contains($s, 'cancel') => 'cancelled',
            str_contains($s, 'return') => 'returned',
            default => 'in_transit',
        };
    }
}
