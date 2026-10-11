<?php

namespace App\Models;

use App\Services\CostService;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseImport extends Model
{
    protected $fillable = [
        'original_filename', 'supplier', 'supplier_id', 'invoice_date', 'invoice_number',
        'total_amount', 'amount_paid', 'due', 'raw_extracted', 'status',
    ];

    protected $casts = [
        'raw_extracted' => 'array',
        'invoice_date' => 'date',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseImportItem::class);
    }

    public function supplierRecord(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function purchaseCosts(): HasMany
    {
        return $this->hasMany(PurchaseCost::class);
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PurchasePaymentAllocation::class);
    }

    /**
     * Landed unit cost per item = item.unit_cost + this item's value share of the
     * shipment's extra costs (freight, china-local, bd delivery, customs, other).
     * Allocation is by value share since weight isn't tracked per item.
     */
    public function applyLandedCosts(): void
    {
        $extraCostsTotal = (float) $this->purchaseCosts()->sum('amount');
        $itemsTotalCost = (float) $this->items()->sum('total_cost');

        if ($extraCostsTotal <= 0 || $itemsTotalCost <= 0) {
            return;
        }

        $this->items()->get()->each(function (PurchaseImportItem $item) use ($extraCostsTotal, $itemsTotalCost) {
            $valueShare = (float) $item->total_cost / $itemsTotalCost;
            $landedTotal = (float) $item->total_cost + ($valueShare * $extraCostsTotal);
            $landedUnitCost = $item->quantity > 0 ? $landedTotal / $item->quantity : (float) $item->unit_cost;

            if ($item->product_variant_id) {
                $variant = ProductVariant::find($item->product_variant_id);
                if ($variant && round((float) $variant->last_cost, 2) !== round($landedUnitCost, 2)) {
                    app(CostService::class)->setLastCost($variant, $landedUnitCost, 'purchase', $this);
                }
            }
        });
    }
}
