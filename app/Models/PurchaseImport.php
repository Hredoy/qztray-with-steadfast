<?php

namespace App\Models;

use App\Services\CostService;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseImport extends Model
{
    protected $fillable = [
        'original_filename', 'supplier', 'supplier_id', 'invoice_date', 'invoice_number',
        'total_amount', 'amount_paid', 'due', 'raw_extracted', 'status', 'received_at',
        'source', 'warehouse_id', 'expected_at', 'notes', 'discount', 'tax', 'quotation_id', 'funder_id',
    ];

    protected $casts = [
        'raw_extracted' => 'array',
        'invoice_date' => 'date',
        'received_at' => 'datetime',
        'expected_at' => 'date',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseImportItem::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseReceipt::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    /** Deletable = no goods have arrived and no supplier payment is allocated to it. */
    public function scopeDeletable(Builder $query): void
    {
        $query->whereNull('received_at')->whereNotIn('status', ['received', 'partial'])
            ->whereDoesntHave('receipts')->whereDoesntHave('returns')->whereDoesntHave('paymentAllocations')
            // a manual purchase records money in amount_paid alone, with no allocation row
            ->where(fn (Builder $q) => $q->whereNull('amount_paid')->orWhere('amount_paid', 0));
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
     * Landed unit cost per item id = item.unit_cost + this item's value share of the
     * shipment's extra costs (freight, china-local, bd delivery, customs, other).
     * Allocation is by value share since weight isn't tracked per item.
     * Returns plain unit costs when there are no extra costs.
     *
     * @return array<int, float>
     */
    public function landedUnitCosts(): array
    {
        $extraCostsTotal = (float) $this->purchaseCosts()->sum('amount');
        $itemsTotalCost = (float) $this->items()->sum('total_cost');
        $out = [];

        foreach ($this->items()->get() as $item) {
            $out[$item->id] = (float) $item->unit_cost;
            if ($extraCostsTotal > 0 && $itemsTotalCost > 0 && $item->quantity > 0) {
                $total = (float) $item->total_cost * (1 + $extraCostsTotal / $itemsTotalCost);
                $out[$item->id] = $total / $item->quantity;
            }
        }

        return $out;
    }

    /**
     * Re-apply landed costs AFTER confirm (a cost added/removed later). Confirm itself writes
     * the landed cost directly in its single history row; this only adds a row when the cost changed.
     */
    public function applyLandedCosts(): void
    {
        if ($this->purchaseCosts()->sum('amount') <= 0 || $this->items()->sum('total_cost') <= 0) {
            return;
        }

        $landed = $this->landedUnitCosts();
        $this->items()->get()->each(function (PurchaseImportItem $item) use ($landed) {
            $variant = $item->product_variant_id ? ProductVariant::find($item->product_variant_id) : null;
            if ($variant && round((float) $variant->last_cost, 2) !== round($landed[$item->id], 2)) {
                app(CostService::class)->setLastCost($variant, $landed[$item->id], 'purchase', $this);
            }
        });
    }

    public function funder(): BelongsTo
    {
        return $this->belongsTo(Funder::class);
    }
}
