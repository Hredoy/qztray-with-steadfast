<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Promotion extends Model
{
    public const KINDS = ['line', 'bxgy', 'order', 'free_delivery'];

    protected $fillable = [
        'name', 'code', 'kind', 'value_type', 'value', 'buy_qty', 'get_qty', 'min_qty', 'min_order_amount', 'max_discount',
        'scope', 'starts_at', 'ends_at', 'usage_limit', 'per_customer_limit', 'priority', 'stackable', 'active',
    ];

    /** Mirrors the column defaults so a freshly created model behaves like one loaded from the database. */
    protected $attributes = ['kind' => 'line', 'value_type' => 'percent', 'scope' => 'all', 'priority' => 100, 'stackable' => true, 'active' => true];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'stackable' => 'boolean', 'active' => 'boolean'];

    public function targets(): HasMany
    {
        return $this->hasMany(PromotionTarget::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(PromotionRedemption::class);
    }

    /** disabled | scheduled | expired | exhausted | active */
    public function status(): string
    {
        return match (true) {
            ! $this->active => 'disabled',
            $this->starts_at && $this->starts_at->isFuture() => 'scheduled',
            $this->ends_at && $this->ends_at->isPast() => 'expired',
            $this->usage_limit !== null && $this->redemptions()->count() >= $this->usage_limit => 'exhausted',
            default => 'active',
        };
    }

    /** Replace the product / category / brand targets in one go. @param  array{product?: int[], category?: int[], brand?: int[]}  $ids */
    public function syncTargets(array $ids): void
    {
        $this->targets()->delete();
        foreach (['product', 'category', 'brand'] as $type) {
            foreach (array_unique($ids[$type] ?? []) as $id) {
                $this->targets()->create(['target_type' => $type, 'target_id' => (int) $id]);
            }
        }
    }
}
