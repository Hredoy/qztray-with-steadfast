<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockLevel extends Model
{
    public $incrementing = false;

    protected $primaryKey = null;

    protected $guarded = [];

    /** Row-locked level (created if missing). Call inside a transaction. */
    public static function lockFor(int $variantId, int $warehouseId): self
    {
        $key = ['product_variant_id' => $variantId, 'warehouse_id' => $warehouseId];
        static::insertOrIgnore($key + ['on_hand' => 0, 'reserved' => 0, 'damaged' => 0]);

        return static::where($key)->lockForUpdate()->first();
    }

    public static function forVariant(ProductVariant $v, ?Warehouse $wh = null): self
    {
        return static::firstOrNew(
            ['product_variant_id' => $v->id, 'warehouse_id' => ($wh ?? Warehouse::default())->id],
            ['on_hand' => 0, 'reserved' => 0, 'damaged' => 0],
        );
    }

    public static function totalOnHand(int $variantId): int
    {
        return (int) static::where('product_variant_id', $variantId)->sum('on_hand');
    }

    public function available(): int
    {
        return $this->on_hand - $this->reserved;
    }

    /** Composite PK: update by both columns. */
    protected function setKeysForSaveQuery($query)
    {
        return $query->where('product_variant_id', $this->product_variant_id)->where('warehouse_id', $this->warehouse_id);
    }
}
