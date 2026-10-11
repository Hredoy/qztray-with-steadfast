<?php

namespace App\Services\Purchasing;

use App\Models\PurchaseQuotation;
use App\Models\PurchaseQuotationItem;
use App\Services\WhatsAppFreeService;
use Illuminate\Validation\ValidationException;

class PurchaseQuotationService
{
    /** Statuses that still need someone to act: the default list. */
    public const OPEN = ['draft', 'sent', 'quoted'];

    public const TRANSITIONS = [
        'draft' => ['sent'],
        'sent' => ['quoted', 'rejected', 'expired'],
        'quoted' => ['accepted', 'rejected', 'expired'],
        'accepted' => [],
        'rejected' => [],
        'expired' => [],
    ];

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public function transition(PurchaseQuotation $q, string $to): PurchaseQuotation
    {
        if (! self::canTransition($q->status, $to)) {
            throw ValidationException::withMessages(['status' => "Cannot change status from {$q->status} to {$to}."]);
        }
        $q->update(['status' => $to]);

        return $q;
    }

    /** Plain-text body shared by the WhatsApp link. */
    public function text(PurchaseQuotation $q): string
    {
        $q->loadMissing('items.variant.product', 'supplier');
        $lines = $q->items->map(fn ($i, $n) => ($n + 1).'. '.$this->itemName($i).' x '.$i->qty)->implode("\n");

        return "Quotation request {$q->number}\n{$lines}".($q->valid_until ? "\nValid until: {$q->valid_until->toDateString()}" : '');
    }

    public function whatsappUrl(PurchaseQuotation $q): ?string
    {
        return $q->supplier->phone ? WhatsAppFreeService::deliveryLink($q->supplier->phone, $this->text($q)) : null;
    }

    public function itemName(PurchaseQuotationItem $i): string
    {
        return $i->variant
            ? trim($i->variant->product?->name.' '.$i->variant->variant_name)
            : (string) $i->draft_product_name;
    }
}
