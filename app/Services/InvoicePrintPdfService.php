<?php

namespace App\Services;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Picqer\Barcode\BarcodeGeneratorPNG;

class InvoicePrintPdfService
{
    public const TYPES = ['packaging-slip', 'logo', 'instruction', 'combined', 'a4', 'thermal', 'fulfillment'];

    public function build(Invoice $invoice, string $type)
    {
        return match ($type) {
            'logo' => $this->logo($invoice),
            'instruction' => $this->invoiceThermal($invoice), // "USB print: receipt" prints the POS receipt
            'combined' => $this->combined($invoice),
            'a4' => $this->invoiceA4($invoice),
            'thermal' => $this->invoiceThermal($invoice),
            'fulfillment' => $this->fulfillmentSlip($invoice),
            default => $this->packagingSlip($invoice),
        };
    }

    public function packagingSlip(Invoice $invoice)
    {
        return Pdf::loadView('prints.invoices.packaging-slip-pdf', $this->packagingSlipData($invoice))
            ->setPaper(config('printing.paper.packaging_slip'))
            ->setOptions([
                'dpi' => 203,
                'defaultFont' => 'DejaVu Sans',
            ]);
    }

    /**
     * One PDF with one packaging-slip page per invoice (used by the bulk print routes).
     */
    public function packagingSlipBulk(Collection $invoices)
    {
        $brandLogo = $this->imgToDataUri(public_path('logo/kawaiicart-192.png'));
        $miniLogo = $this->imgToDataUri(public_path('logo/kawaiicart-192.png'));
        $packLogo = $this->imgToDataUri(public_path('logo/SVG/Asset 3.svg'));

        $slips = $invoices->map(fn (Invoice $invoice) => [
            ...$this->packagingSlipData($invoice),
            'brandLogo' => $brandLogo,
            'miniLogo' => $miniLogo,
            'packLogo' => $packLogo,
        ])->values();

        return Pdf::loadView('prints.invoices.packaging-slip-pdf-bulk', ['slips' => $slips])
            ->setPaper(config('printing.paper.packaging_slip'))
            ->setOptions([
                'dpi' => 203,
                'defaultFont' => 'DejaVu Sans',
            ]);
    }

    /**
     * Build the view data for one packaging slip, keyed by whichever courier
     * actually booked the invoice — Steadfast and Pathao each print their
     * own store identity and consignment id, not a single hardcoded one.
     */
    private function packagingSlipData(Invoice $invoice): array
    {
        $courier = $this->courierPrintMeta($invoice);
        $qrText = $courier['consignment_id'] ?: $invoice->invoice_id;

        $qrResult = (new Builder(
            writer: new PngWriter,
            writerOptions: [],
            validateResult: false,
            data: $qrText,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 220,
            margin: 0,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
        ))->build();

        $generator = new BarcodeGeneratorPNG;
        $isCod = strtolower((string) $invoice->payment_method) !== 'paid' && (float) $invoice->cod > 0;

        return [
            'invoice' => $invoice,
            'courier' => $courier,
            'shipment' => [
                'invoice_id' => (string) $invoice->invoice_id,
                'order_date' => $invoice->created_at?->format('d M Y') ?? now()->format('d M Y'),
                'package_number' => '1/1',
                'weight' => trim((string) ($invoice->wgt ?: '0.1')).' kg',
                'payment_type' => $isCod ? 'COD' : 'PREPAID',
                'cod_amount' => number_format((float) $invoice->cod, 2),
            ],
            // Truncated defensively so long real-world details cannot push this
            // fixed 2.98x3.98in label onto a second physical sticker.
            'recipient' => [
                'name' => Str::limit((string) $invoice->name, 26, '...'),
                'phone' => (string) $invoice->phone,
                'address' => Str::limit((string) $invoice->address, 125, '...'),
            ],
            'handling' => ['Handle with care', 'Keep dry', 'This side up'],
            'qrBase64' => 'data:image/png;base64,'.base64_encode($qrResult->getString()),
            'barcodeBase64' => 'data:image/png;base64,'.base64_encode(
                $generator->getBarcode($qrText, $generator::TYPE_CODE_128, 2, 80)
            ),
            'barcodeText' => $qrText,
            'brandLogo' => $this->imgToDataUri(public_path('logo/kawaiicart-192.png')),
            'miniLogo' => $this->imgToDataUri(public_path('logo/kawaiicart-192.png')),
            'packLogo' => $this->imgToDataUri(public_path('logo/SVG/Asset 3.svg')),
        ];
    }

    /**
     * @return array{key: string, label: string, consignment_id: ?string, store_name: string, store_id: string, name: string, site: string, logo: ?string}
     */
    private function courierPrintMeta(Invoice $invoice): array
    {
        if ($invoice->courier === 'pathao' && $invoice->pathao_consignment_id) {
            return [
                'key' => 'pathao',
                'label' => 'PA-ID',
                'consignment_id' => $invoice->pathao_consignment_id,
                'store_name' => Str::limit(config('services.pathao.store_name') ?: 'Pathao Store', 14, '...'),
                'store_id' => (string) (config('services.pathao.store_id') ?: '-'),
                'name' => 'Pathao',
                'site' => 'pathao.com',
                // No bundled Pathao logo asset — the slip falls back to a text badge.
                'logo' => null,
            ];
        }

        if ($invoice->courier === 'carrybee' && $invoice->carrybee_consignment_id) {
            return [
                'key' => 'carrybee',
                'label' => 'CB-ID',
                'consignment_id' => $invoice->carrybee_consignment_id,
                'store_name' => Str::limit(config('services.carrybee.store_name') ?: 'Carrybee Store', 14, '...'),
                'store_id' => (string) (config('services.carrybee.store_id') ?: '-'),
                'name' => 'Carrybee',
                'site' => 'carrybee.com',
                // No bundled Carrybee logo asset — the slip falls back to a text badge.
                'logo' => null,
            ];
        }

        return [
            'key' => 'steadfast',
            'label' => 'SF-ID',
            'consignment_id' => $invoice->stead_fast_id,
            'store_name' => Str::limit(config('services.steadfast.store_name') ?: 'Happy Pixel', 14, '...'),
            'store_id' => (string) (config('services.steadfast.store_id') ?: '-'),
            'name' => 'Steadfast',
            'site' => 'www.steadfast.com.bd',
            'logo' => $this->imgToDataUri(public_path('logo/SVG/Asset 4.svg')),
        ];
    }

    /**
     * Lines for any print: invoice_items when present, else the legacy free-text
     * `instruction` parsed into rows (flagged legacy, no prices).
     *
     * @return array{lines: array<int, array<string, mixed>>, legacy: bool}
     */
    public function lines(Invoice $invoice): array
    {
        $invoice->loadMissing('items');

        if ($invoice->items->isNotEmpty()) {
            return ['legacy' => false, 'lines' => $invoice->items->map(fn ($i) => [
                'name' => $i->name, 'sku' => $i->sku, 'qty' => (int) $i->qty,
                'unit_price' => (float) $i->unit_price, 'discount' => (float) $i->discount,
                'tax_amount' => (float) $i->tax_amount, 'line_total' => (float) $i->line_total,
                'details' => '', 'note' => '',
            ])->all()];
        }

        return ['legacy' => true, 'lines' => collect(app(ParseInstructionService::class)->parse($invoice->instruction ?? ''))
            ->map(fn ($r) => [
                'name' => $r['item'] ?? '', 'sku' => null, 'qty' => $r['qty'] ?? '',
                'unit_price' => null, 'discount' => null, 'tax_amount' => null, 'line_total' => null,
                'details' => $r['details'] ?? '', 'note' => $r['note'] ?? '',
            ])->all()];
    }

    /** Rows in the {item, qty, details, note} shape the 80mm receipt views already render. */
    public function receiptItems(Invoice $invoice): array
    {
        $r = $this->lines($invoice);

        return array_map(fn ($l) => [
            'item' => trim($l['name'].($l['sku'] ? " ({$l['sku']})" : '')),
            'qty' => $l['qty'],
            'details' => $r['legacy'] ? $l['details'] : '@ '.number_format($l['unit_price'], 2).($l['discount'] > 0 ? ' - '.number_format($l['discount'], 2) : ''),
            'note' => $l['note'],
        ], $r['lines']);
    }

    public function documentData(Invoice $invoice): array
    {
        $invoice->loadMissing('payments');

        return $this->lines($invoice) + [
            'invoice' => $invoice,
            'payments' => $invoice->payments,
            'logo' => $this->imgToDataUri(public_path('logo/SVG/Asset 5.svg')),
        ];
    }

    public function invoiceA4(Invoice $invoice)
    {
        return Pdf::loadView('prints.pdf.invoice-a4', $this->documentData($invoice) + ['brandLogo' => $this->imgToDataUri(public_path('logo/kawaiicart-192.png')), 'signature' => $this->imgToDataUri(public_path('logo/signature.svg')), 'decoTop' => $this->imgToDataUri(public_path('logo/invoice-top.svg')), 'decoBottom' => $this->imgToDataUri(public_path('logo/invoice-bottom.svg'))])
            ->setPaper('a4')->setOptions(['defaultFont' => 'DejaVu Sans', 'isHtml5ParserEnabled' => true]);
    }

    public function invoiceThermal(Invoice $invoice)
    {
        return $this->thermalPdf('prints.pdf.invoice-thermal', $this->documentData($invoice) + ['brandLogo' => $this->imgToDataUri(public_path('logo/kawaiicart-192.png'))]);
    }

    /** Packing pick list: a tick box, product, variant and quantity per line. No prices. */
    public function fulfillmentSlip(Invoice $invoice)
    {
        // One 4in tall label per page: a shorter page prints sideways or shrunk, and a long order continues on the next label.
        $width = (int) config('printing.thermal_width_mm') === 58 ? 164.41 : 226.77;

        return Pdf::loadView('prints.pdf.invoice-thermal', $this->fulfillmentData($invoice) + ['body' => 'prints.pdf._fulfillment-body'])
            ->setPaper([0, 0, $width, 288])->setOptions(['dpi' => 203, 'defaultFont' => 'DejaVu Sans', 'isHtml5ParserEnabled' => true]);
    }

    public function fulfillmentData(Invoice $invoice): array
    {
        $invoice->loadMissing('items.variant.product');
        // Receipts' rule: invoice_items when present, else the parsed legacy instruction.
        $lines = $invoice->items->isNotEmpty()
            ? $invoice->items->map(function ($i) {
                $product = $i->variant?->product?->name;

                return [
                    // item->name is "product variant"; split it only while the product still resolves.
                    'name' => $product ?: $i->name,
                    'variant' => $product && $i->variant->variant_name !== 'Default' ? (string) $i->variant->variant_name : '',
                    'qty' => (int) $i->qty,
                ];
            })->all()
            : array_map(fn ($l) => ['name' => $l['name'], 'variant' => trim($l['details'].' '.$l['note']), 'qty' => $l['qty']], $this->lines($invoice)['lines']);

        return ['invoice' => $invoice, 'lines' => $lines, 'totalQty' => array_sum(array_map(fn ($l) => (int) $l['qty'], $lines))];
    }

    private function thermalPdf(string $view, array $data)
    {
        $width = (int) config('printing.thermal_width_mm') === 58 ? 164.41 : 226.77;
        $make = fn (float $height) => Pdf::loadView($view, $data)
            ->setPaper([0, 0, $width, $height])->setOptions(['dpi' => 203, 'defaultFont' => 'DejaVu Sans', 'isHtml5ParserEnabled' => true]);

        // Thermal roll: lay the receipt out on a very tall page first to measure it,
        // then make the real page exactly that long, so it never breaks or feeds blank paper.
        $contentHeight = 0;
        $probe = $make(14400);
        $probe->setCallbacks([['event' => 'end_frame', 'f' => function ($frame) use (&$contentHeight) {
            if ($frame->get_node()->nodeName === 'body') {
                $contentHeight = $frame->get_margin_height();
            }
        }]]);
        $probe->render();

        // 12pt is the top and bottom padding of <html>, 4pt is spare for rounding.
        return $make(ceil($contentHeight) + 16);
    }

    /** Receipts as one browser page, printed on the PC's own USB printer: DomPDF cannot size each page to its receipt. */
    public function thermalBulk(Collection $invoices)
    {
        $logo = $this->imgToDataUri(public_path('logo/kawaiicart-192.png'));

        return view('prints.pdf.invoice-thermal-bulk', [
            'width' => (int) config('printing.thermal_width_mm') === 58 ? 58 : 80,
            'receipts' => $invoices->map(fn (Invoice $invoice) => $this->documentData($invoice) + ['brandLogo' => $logo]),
        ]);
    }

    /** Fulfillment slips for many invoices, one page each, printed by the browser. */
    public function fulfillmentBulk(Collection $invoices)
    {
        return view('prints.pdf.invoice-thermal-bulk', [
            'title' => 'Fulfillment slips',
            'body' => 'prints.pdf._fulfillment-body',
            'width' => (int) config('printing.thermal_width_mm') === 58 ? 58 : 80,
            'receipts' => $invoices->map(fn (Invoice $invoice) => $this->fulfillmentData($invoice)),
        ]);
    }

    public function combined(Invoice $invoice)
    {
        return Pdf::loadView('prints.pdf.combined-receipt', [
            'invoice' => $invoice,
            'logo' => $this->imgToDataUri(public_path('logo/SVG/Asset 5.svg')),
            'items' => $this->receiptItems($invoice),
        ])->setPaper(config('printing.paper.receipt'))->setOptions([
            'dpi' => 203,
            'defaultFont' => 'DejaVu Sans',
            'isHtml5ParserEnabled' => true,
        ]);
    }

    public function instruction(Invoice $invoice)
    {
        return Pdf::loadView('prints.pdf.instruction-receipt', [
            'invoice' => $invoice,
            'logo' => $this->imgToDataUri(public_path('logo/SVG/Asset 5.svg')),
            'items' => $this->receiptItems($invoice),
        ])->setPaper(config('printing.paper.receipt'))->setOptions([
            'dpi' => 203,
            'defaultFont' => 'DejaVu Sans',
            'isHtml5ParserEnabled' => true,
        ]);
    }

    public function logo(Invoice $invoice)
    {
        return Pdf::loadView('prints.pdf.logo-labels', [
            'invoice' => $invoice,
            'img1' => public_path('logo/kawaiicart-thanks.png'),
            'img2' => public_path('logo/kawaiicart.png'),
        ])->setPaper(config('printing.paper.logo'));
    }

    private function imgToDataUri(string $path): string
    {
        if (! file_exists($path)) {
            logger()->error('Image not found: '.$path);

            return '';
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($ext === 'svg') {
            return 'data:image/svg+xml;base64,'.base64_encode(file_get_contents($path));
        }

        $mime = match ($ext) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };

        return "data:$mime;base64,".base64_encode(file_get_contents($path));
    }
}
