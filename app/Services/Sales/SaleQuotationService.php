<?php

namespace App\Services\Sales;

use App\Models\Invoice;
use App\Models\SaleQuotation;
use App\Services\IdGenerateService;
use App\Services\WhatsAppFreeService;
use App\Support\Erp\TaxSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Day 47: sale quotation lifecycle. 'converted' is reachable only through convert(). */
class SaleQuotationService
{
    /** Statuses that still need someone to act: the default list. */
    public const OPEN = ['draft', 'sent', 'accepted'];

    public const TRANSITIONS = [
        'draft' => ['sent', 'accepted', 'rejected'],
        'sent' => ['accepted', 'rejected', 'expired'],
        'accepted' => ['rejected', 'expired'],
        'rejected' => [],
        'expired' => [],
        'converted' => [],
    ];

    public function __construct(private IdGenerateService $ids, private SaleCreator $sales) {}

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public function transition(SaleQuotation $q, string $to): SaleQuotation
    {
        if (! self::canTransition($q->status, $to)) {
            throw ValidationException::withMessages(['status' => "Cannot change status from {$q->status} to {$to}."]);
        }
        $q->update(['status' => $to]);

        return $q;
    }

    /**
     * Creates or replaces header + lines and snapshots totals.
     *
     * @param  array  $d  name, phone, address, customer_id?, valid_until?, notes?, order_discount?, order_discount_type?, delivery_charge?, items[]{product_variant_id?, name?, sku?, qty, unit_price, discount?, discount_type?, tax_rate?}
     */
    public function save(array $d, ?SaleQuotation $q = null, ?int $userId = null, array $extra = []): SaleQuotation
    {
        return DB::transaction(function () use ($d, $q, $userId, $extra) {
            $disc = fn ($v, $t) => (float) $v > 0 ? ['type' => $t ?: 'fixed', 'value' => $v] : null;
            $totals = SaleTotalsCalculator::compute([
                'lines' => array_map(fn ($i) => [
                    'unit_price' => $i['unit_price'], 'qty' => (int) $i['qty'],
                    'discount' => $disc($i['discount'] ?? 0, $i['discount_type'] ?? 'fixed'),
                    'tax_rate' => ($i['tax_rate'] ?? '') === '' ? null : $i['tax_rate'],
                ], $d['items']),
                'order_discount' => $disc($d['order_discount'] ?? 0, $d['order_discount_type'] ?? 'fixed'),
                'delivery_charge' => $d['delivery_charge'] ?? 0,
            ], TaxSettings::default());

            $head = [
                'customer_id' => $d['customer_id'] ?? null, 'name' => $d['name'], 'phone' => $d['phone'], 'address' => $d['address'],
                'valid_until' => $d['valid_until'] ?? null, 'notes' => $d['notes'] ?? null,
                'order_discount' => $d['order_discount'] ?? 0, 'order_discount_type' => $d['order_discount_type'] ?? 'fixed',
                'delivery_charge' => $totals['delivery_charge'], 'subtotal' => $totals['subtotal'], 'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'], 'grand_total' => $totals['grand_total'],
            ];
            if ($q) {
                $q->update($head);
                $q->items()->delete();
            } else {
                $q = SaleQuotation::create($head + $extra + ['number' => $this->ids->generateNextSaleQuotationNo(), 'status' => 'draft', 'user_id' => $userId]);
            }
            foreach (array_values($d['items']) as $n => $i) {
                $q->items()->create([
                    'product_variant_id' => $i['product_variant_id'] ?? null, 'name' => $i['name'], 'sku' => $i['sku'] ?? null,
                    'qty' => $i['qty'], 'unit_price' => $i['unit_price'], 'discount' => $i['discount'] ?? 0,
                    'discount_type' => $i['discount_type'] ?? 'fixed',
                    'tax_rate' => ($i['tax_rate'] ?? '') === '' ? null : $i['tax_rate'], 'line_total' => $totals['lines'][$n]['total'],
                ]);
            }

            return $q;
        });
    }

    /**
     * Turns the quotation into an invoice via SaleCreator (reserves stock; honours inventory.enforce).
     * Idempotent: a second call returns the existing invoice. Free-text lines (no variant) block conversion.
     */
    public function convert(SaleQuotation $q): Invoice
    {
        return DB::transaction(function () use ($q) {
            $q = SaleQuotation::whereKey($q->id)->lockForUpdate()->firstOrFail();
            if ($q->converted_invoice_id) {
                return Invoice::findOrFail($q->converted_invoice_id);
            }
            if (! in_array($q->status, ['draft', 'sent', 'accepted'], true)) {
                throw ValidationException::withMessages(['status' => "A {$q->status} quotation cannot be converted."]);
            }
            $q->load('items');
            $free = $q->items->whereNull('product_variant_id');
            if ($free->isNotEmpty() || $q->items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Replace the free-text lines with catalog products before converting.']);
            }

            $invoice = $this->sales->create([
                'customer_id' => $q->customer_id, 'order_note_id' => $q->order_note_id, 'name' => $q->name, 'phone' => $q->phone,
                'address' => $q->address, 'delivery_type' => 2, 'wgt' => '0.1', 'notes' => $q->notes,
                'invoice_id' => $this->ids->generateNextSaleInvoiceNo(),
            ], [
                'items' => $q->items->map(fn ($i) => [
                    'product_variant_id' => $i->product_variant_id, 'qty' => $i->qty, 'unit_price' => $i->unit_price,
                    'discount' => $i->discount, 'discount_type' => $i->discount_type, 'tax_rate' => $i->tax_rate,
                ])->all(),
                'order_discount' => $q->order_discount, 'order_discount_type' => $q->order_discount_type, 'delivery_charge' => $q->delivery_charge,
            ]);
            $q->update(['status' => 'converted', 'converted_invoice_id' => $invoice->id]);

            return $invoice;
        });
    }

    public function text(SaleQuotation $q): string
    {
        $q->loadMissing('items');
        $lines = $q->items->map(fn ($i, $n) => ($n + 1).'. '.$i->name.' x '.$i->qty.' = '.number_format((float) $i->line_total, 2))->implode("\n");

        return "Quotation {$q->number}\n{$lines}\nTotal: ".number_format((float) $q->grand_total, 2).($q->valid_until ? "\nValid until: {$q->valid_until->toDateString()}" : '');
    }

    public function whatsappUrl(SaleQuotation $q): ?string
    {
        return $q->phone ? WhatsAppFreeService::deliveryLink($q->phone, $this->text($q)) : null;
    }
}
