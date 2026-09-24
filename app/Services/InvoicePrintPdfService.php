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
    public const TYPES = ['packaging-slip', 'logo', 'instruction', 'combined'];

    public function build(Invoice $invoice, string $type)
    {
        return match ($type) {
            'logo' => $this->logo($invoice),
            'instruction' => $this->instruction($invoice),
            'combined' => $this->combined($invoice),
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
        $brandLogo = $this->imgToDataUri(public_path('logo/logo.jpg'));
        $miniLogo = $this->imgToDataUri(public_path('logo/SVG/Asset 2.svg'));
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

        return [
            'invoice' => $invoice,
            'courier' => $courier,
            // Truncated defensively so a long real-world name/address can never
            // push this fixed 3x4in label onto a second physical sticker.
            'recipient' => [
                'name' => Str::limit((string) $invoice->name, 24, '…'),
                'phone' => (string) $invoice->phone,
                'address' => Str::limit((string) $invoice->address, 65, '…'),
            ],
            'qrBase64' => 'data:image/png;base64,'.base64_encode($qrResult->getString()),
            'barcodeBase64' => 'data:image/png;base64,'.base64_encode(
                $generator->getBarcode($qrText, $generator::TYPE_CODE_39, 2, 80)
            ),
            'barcodeText' => $qrText,
            'brandLogo' => $this->imgToDataUri(public_path('logo/logo.jpg')),
            'miniLogo' => $this->imgToDataUri(public_path('logo/SVG/Asset 2.svg')),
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
                'store_name' => Str::limit(config('services.pathao.store_name') ?: 'Pathao Store', 16, '…'),
                'store_id' => (string) (config('services.pathao.store_id') ?: '-'),
                'name' => 'Pathao',
                'site' => 'pathao.com',
                // No bundled Pathao logo asset — the slip falls back to a text badge.
                'logo' => null,
            ];
        }

        return [
            'key' => 'steadfast',
            'label' => 'SF-ID',
            'consignment_id' => $invoice->stead_fast_id,
            'store_name' => Str::limit(config('services.steadfast.store_name') ?: 'Happy Pixel', 16, '…'),
            'store_id' => (string) (config('services.steadfast.store_id') ?: '-'),
            'name' => 'Steadfast',
            'site' => 'www.steadfast.com.bd',
            'logo' => $this->imgToDataUri(public_path('logo/SVG/Asset 4.svg')),
        ];
    }

    public function combined(Invoice $invoice)
    {
        return Pdf::loadView('prints.pdf.combined-receipt', [
            'invoice' => $invoice,
            'logo' => $this->imgToDataUri(public_path('logo/SVG/Asset 5.svg')),
            'items' => app(ParseInstructionService::class)->parse($invoice->instruction ?? ''),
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
            'items' => app(ParseInstructionService::class)->parse($invoice->instruction ?? ''),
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
            'img1' => public_path('logo/thankyou.svg'),
            'img2' => public_path('logo/combine-logo.svg'),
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
