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

    /** Shared list filters for web + mobile: search/q, status (delivery), fulfillment, payment, courier, customer_id, from, to. */
    /** Day 69: orders that count towards a customer's history: not cancelled, not returned. */
    public function scopeCountsAsOrder($query)
    {
        return $query->where(fn ($q) => $q->whereNull('fulfillment_status')->orWhereNotIn('fulfillment_status', ['cancelled', 'returned']))
            ->where(fn ($q) => $q->whereNull('delivery_status')->orWhere('delivery_status', '!=', 'cancelled'));
    }

    /** Day 64: a pre-order is a customer deposit (liability) until delivered; only then does it count as revenue. */
    public function scopeRevenueRecognised($query)
    {
        return $query->where(fn ($q) => $q->where('sale_type', '!=', 'preorder')->orWhere('fulfillment_status', 'delivered'));
    }

    public function scopeFilter($query, array $f)
    {
        $f = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $f);
        $q = $f['search'] ?? $f['q'] ?? null;

        // Cancelled orders are history, not work: hidden unless the filter names a cancelled state or all=1 is passed.
        $showCancelled = ! empty($f['all']) || ($f['fulfillment'] ?? null) === 'cancelled' || ($f['status'] ?? null) === 'cancelled';

        return $query
            ->when(! $showCancelled, fn ($qq) => $qq->where(fn ($w) => $w->whereNull('fulfillment_status')->orWhere('fulfillment_status', '!=', 'cancelled'))
                ->where(fn ($w) => $w->whereNull('delivery_status')->orWhere('delivery_status', '!=', 'cancelled')))
            ->when($q, fn ($qq) => $qq->where(fn ($s) => $s->where('invoice_id', 'like', "%{$q}%")
                ->orWhere('stead_fast_id', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")))
            ->when($f['courier'] ?? null, fn ($qq, $c) => $c === 'none' ? $qq->whereNull('courier') : $qq->where('courier', $c))
            ->when($f['status'] ?? null, fn ($qq, $s) => $s === 'none' ? $qq->whereNull('delivery_status') : $qq->where('delivery_status', $s))
            ->when($f['fulfillment'] ?? null, fn ($qq, $s) => $s === 'legacy' ? $qq->whereNull('fulfillment_status') : $qq->where('fulfillment_status', $s))
            ->when($f['sale_type'] ?? null, fn ($qq, $s) => $qq->where('sale_type', $s))
            ->when($f['payment'] ?? null, fn ($qq, $s) => $qq->where('payment_status', $s))
            ->when($f['customer_id'] ?? null, fn ($qq, $c) => $qq->where('customer_id', $c))
            ->when($f['from'] ?? null, fn ($qq, $d) => $qq->whereDate('created_at', '>=', $d))
            ->when($f['to'] ?? null, fn ($qq, $d) => $qq->whereDate('created_at', '<=', $d));
    }

    protected static function booted(): void
    {
        // Day 77: keep the day's summary current when an invoice that counts changes (or goes away).
        static::saved(function (Invoice $invoice) {
            if ($invoice->wasRecentlyCreated || $invoice->wasChanged(['grand_total', 'discount_total', 'tax_total', 'delivery_charge', 'fulfillment_status', 'delivery_status', 'sale_type', 'created_at'])) {
                $svc = app(\App\Services\Reports\DailySummaryService::class);
                $svc->touch($invoice->created_at);
                $invoice->wasChanged('created_at') && $svc->touch($invoice->getOriginal('created_at'));
            }
        });
        static::deleted(fn (Invoice $invoice) => app(\App\Services\Reports\DailySummaryService::class)->touch($invoice->created_at));
        // Day 69: keep the customer's cached stats in step with their invoices.
        static::saved(function (Invoice $invoice) {
            if ($invoice->customer_id && ($invoice->wasRecentlyCreated || $invoice->wasChanged(['grand_total', 'fulfillment_status', 'delivery_status', 'customer_id']))) {
                app(\App\Services\Customers\CustomerStats::class)->refresh($invoice->customer_id);
            }
            if ($invoice->wasChanged('customer_id') && $invoice->getOriginal('customer_id')) {
                app(\App\Services\Customers\CustomerStats::class)->refresh((int) $invoice->getOriginal('customer_id'));
            }
        });
        static::deleted(fn (Invoice $invoice) => app(\App\Services\Customers\CustomerStats::class)->refresh($invoice->customer_id));
        // Day 71: loyalty points follow delivery (earn) and return / cancel (reverse).
        static::saved(function (Invoice $invoice) {
            $invoice->wasChanged(['fulfillment_status', 'delivery_status']) && app(\App\Services\Customers\LoyaltyService::class)->sync($invoice);
        });

        // Shoppers hear about their web order wherever the change came from: staff, webhook or nightly sync.
        static::updated(function (Invoice $invoice) {
            $stage = $invoice->wasChanged('fulfillment_status')
                ? ['ready' => 'preorder_ready', 'delivered' => 'delivered', 'returned' => 'returned'][$invoice->fulfillment_status] ?? null
                : null;
            // Goods sent back after delivery are a sale return, not a courier return.
            $stage === 'returned' && $invoice->getOriginal('fulfillment_status') === 'delivered' && $stage = null;
            $stage && \App\Services\Push\Notify::invoice($invoice->id, $stage);
            foreach (['stead_fast_id', 'pathao_consignment_id', 'carrybee_consignment_id'] as $id) {
                $invoice->wasChanged($id) && ! $invoice->getOriginal($id) && $invoice->{$id} && \App\Services\Push\Notify::invoice($invoice->id, 'booked');
            }
        });

        static::updated(function (Invoice $invoice) {
            if (! $invoice->wasChanged('delivery_status')) {
                return;
            }

            // Never let a refused transition break the courier webhook / sync that saved the status.
            rescue(fn () => app(\App\Services\Sales\InvoiceFulfillment::class)->syncFromCourier($invoice));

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

    /** Still owed. Legacy, cancelled and returned invoices do not count. */
    public function scopeOwing($query)
    {
        return $query->where('due_amount', '>', 0)->where('stock_state', '!=', 'legacy')->whereNotIn('fulfillment_status', ['cancelled', 'returned']);
    }
}
