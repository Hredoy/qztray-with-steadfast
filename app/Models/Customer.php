<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    public const TYPES = ['retail', 'wholesale', 'business'];

    protected $fillable = [
        'name',
        'phone',
        'customer_group_id',
        'type',
        'email',
        'notes',
    ];

    protected $casts = ['first_order_at' => 'datetime', 'last_order_at' => 'datetime'];

    protected static function booted(): void
    {
        // The phone key is derived, so every save keeps it in step with the phone; the code needs the id.
        static::saving(function (self $c) {
            if ($c->isDirty('phone') || $c->phone_key === null) {
                $c->phone_key = static::phoneKey($c->phone);
            }
        });
        static::created(function (self $c) {
            if (! $c->code) {
                $c->forceFill(['code' => sprintf('CUS-%06d', $c->id)])->saveQuietly();
            }
        });
    }

    /** Last 10 digits of the phone, so 01712345678, +8801712345678 and 017-1234-5678 collide. Null when there are too few digits. */
    public static function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return strlen($digits) >= 10 ? substr($digits, -10) : ($digits !== '' ? $digits : null);
    }

    public function group(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function ledger(): HasMany
    {
        return $this->hasMany(CustomerLedgerEntry::class);
    }

    public function loyaltyEntries(): HasMany
    {
        return $this->hasMany(LoyaltyEntry::class);
    }

    public function orderNotes(): HasMany
    {
        return $this->hasMany(OrderNote::class);
    }
}
