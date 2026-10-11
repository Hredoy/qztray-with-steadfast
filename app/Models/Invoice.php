<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    /**
     * Delivery statuses that mean the courier finished the drop-off (fully or partially).
     */
    private const DELIVERED_STATUSES = ['delivered', 'partial_delivered'];

    protected $fillable = [
        'customer_id',
        'order_note_id',
        'invoice_id',
        'stead_fast_id',
        'courier',
        'pathao_consignment_id',
        'pathao_meta',
        'carrybee_consignment_id',
        'carrybee_meta',
        'delivery_status',
        'delivery_status_checked_at',
        'tracking_logs',
        'wgt',
        'name',
        'phone',
        'address',
        'cod',
        'delivery_type',
        'payment_method',
        'cash_account_id',
        'total',
        'instruction',
        'notes',
    ];

    protected $casts = [
        'tracking_logs' => 'array',
        'pathao_meta' => 'array',
        'carrybee_meta' => 'array',
        'delivery_status_checked_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function orderNote(): BelongsTo
    {
        return $this->belongsTo(OrderNote::class);
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(InvoiceEvent::class);
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }

    protected static function booted(): void
    {
        static::updated(function (Invoice $invoice) {
            if (! $invoice->wasChanged('delivery_status')) {
                return;
            }

            if (! in_array($invoice->delivery_status, self::DELIVERED_STATUSES, true)) {
                return;
            }

            $orderNote = $invoice->orderNote;

            if ($orderNote && (float) $orderNote->due > 0) {
                $orderNote->update([
                    'paid' => $orderNote->total,
                    'due' => 0,
                ]);
            }
        });
    }
}
