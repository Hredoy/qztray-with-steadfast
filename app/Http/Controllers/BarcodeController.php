<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\BarcodeGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Picqer\Barcode\BarcodeGeneratorPNG;

class BarcodeController extends Controller
{
    public function index()
    {
        $products = Product::with(['variants' => fn ($q) => $q->sellable()])->latest()->get()->map(fn ($p) => [
            'id'       => $p->id,
            'name'     => $p->name,
            'variants' => $p->variants->map(fn ($v) => [
                'id'           => $v->id,
                'variant_name' => $v->variant_name,
                'sku'          => $v->barcode ?: $v->sku,
                'has_barcode'  => !empty($v->barcode) || !empty($v->sku),
            ]),
        ]);

        return Inertia::render('Products/Barcodes', compact('products'));
    }

    public function generate(Request $request, BarcodeGenerator $gen)
    {
        $type = $request->query('type', 'ean13');
        abort_unless(in_array($type, ['ean13', 'sku'], true), 422);

        return response()->json(['code' => $type === 'sku' ? $gen->sku() : $gen->ean13()]);
    }

    public function generateAll()
    {
        $variants = ProductVariant::whereNull('sku')->orWhere('sku', '')->get();

        foreach ($variants as $variant) {
            $variant->sku = 'V' . str_pad($variant->id, 6, '0', STR_PAD_LEFT);
            $variant->save();
        }

        return response()->json(['generated' => $variants->count()]);
    }

    public function printPdf(Request $request)
    {
        // items: [{variant_id: 1, quantity: 5}, ...]
        $items = $request->input('items', []);

        $generator = new BarcodeGeneratorPNG();
        $labels    = [];

        foreach ($items as $item) {
            $variantId = (int) ($item['variant_id'] ?? 0);
            $qty       = max(1, (int) ($item['quantity'] ?? 1));

            $variant = ProductVariant::with('product')->find($variantId);
            if (!$variant) {
                continue;
            }

            $code = $variant->barcode ?: $variant->sku
                ?: 'V' . str_pad($variant->id, 6, '0', STR_PAD_LEFT);

            // CODE_128: widthFactor=1 keeps it narrow enough for 3 cm label
            $png          = $generator->getBarcode($code, $generator::TYPE_CODE_128, 1, 50);
            $barcodeUri   = 'data:image/png;base64,' . base64_encode($png);

            for ($i = 0; $i < $qty; $i++) {
                $labels[] = [
                    'product_name' => $variant->product->name,
                    'variant_name' => $variant->variant_name,
                    'code'         => $code,
                    'barcode'      => $barcodeUri,
                ];
            }
        }

        $logo = $this->logoDataUri();

        return Pdf::loadView('prints.pdf.barcode-labels', compact('labels', 'logo'))
            ->setPaper('a4')
            ->setOptions([
                'dpi'         => 203,
                'defaultFont' => 'DejaVu Sans',
            ])
            ->stream('barcode-labels.pdf');
    }

    private function logoDataUri(): string
    {
        $path = public_path('logo/SVG/Asset 5.svg');
        if (!file_exists($path)) {
            return '';
        }
        return 'data:image/svg+xml;base64,' . base64_encode(file_get_contents($path));
    }
}
