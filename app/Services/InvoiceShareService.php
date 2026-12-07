<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Builds the customer-facing share bundle for an invoice: a signed public PDF link
 * (no login needed to open it) and a friendly summary text for WhatsApp / Messenger / TikTok.
 */
class InvoiceShareService
{
    public function pdfUrl(Invoice $invoice, bool $download = false): string
    {
        return URL::temporarySignedRoute(
            'invoices.public.pdf',
            now()->addDays(90),
            ['invoice' => $invoice->id] + ($download ? ['download' => 1] : []),
        );
    }

    public function message(Invoice $invoice, ?string $url = null): string
    {
        $invoice->loadMissing('items');
        $shop = config('app.business_name');
        $total = (float) ($invoice->grand_total ?: $invoice->total);
        $paid = (float) $invoice->paid_amount;
        $due = (float) $invoice->due_amount;
        $fmt = fn (float $n) => 'Tk '.number_format($n, 2);

        $lines = $invoice->items->take(5)->map(fn ($i) => '• '.Str::limit($i->name, 40, '…').' × '.(int) $i->qty)->all();
        if ($invoice->items->count() > 5) {
            $lines[] = '• +'.($invoice->items->count() - 5).' more item(s)';
        }

        $parts = [
            'Hello '.($invoice->name ?: 'there').'! 👋',
            "Thank you for shopping with *{$shop}*. 💙",
            '',
            "🧾 *Invoice {$invoice->invoice_id}*",
            '📅 '.($invoice->created_at?->format('d M Y') ?? now()->format('d M Y')),
        ];
        if ($lines) {
            $parts[] = '';
            array_push($parts, ...$lines);
        }
        $parts[] = '';
        $parts[] = '💰 Total: *'.$fmt($total).'*';
        if ($paid > 0) {
            $parts[] = '✅ Paid: '.$fmt($paid);
        }
        $parts[] = $due > 0.004 ? '⏳ Due: *'.$fmt($due).'*' : '🎉 Fully paid — thank you!';
        if ($url) {
            $parts[] = '';
            $parts[] = '📄 Your invoice PDF is attached.';
        }
        $parts[] = '';
        $parts[] = 'Questions? Just reply to this message. We are happy to help! 🙌';

        return implode("\n", $parts);
    }

    /** @return array{text: string, pdf_url: string, download_url: string, whatsapp_url: string} */
    public function bundle(Invoice $invoice): array
    {
        $pdf = $this->pdfUrl($invoice);
        $text = $this->message($invoice, $pdf);  // $pdf only toggles the "attached" line; the link itself is never sent
        $digits = preg_replace('/\D+/', '', (string) $invoice->phone);
        if (str_starts_with($digits, '0')) {
            $digits = '880'.substr($digits, 1);
        }

        return [
            'text' => $text,
            'pdf_url' => $pdf,
            'download_url' => $this->pdfUrl($invoice, true),
            'whatsapp_url' => 'https://wa.me/'.$digits.'?text='.rawurlencode($text),
        ];
    }
}
