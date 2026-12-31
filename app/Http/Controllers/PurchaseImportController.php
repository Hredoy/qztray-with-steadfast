<?php

namespace App\Http\Controllers;

use App\Models\Funder;
use App\Models\PreorderDemand;
use App\Models\PurchaseQuotation;
use App\Services\Preorder\PreorderReceipts;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseCost;
use App\Models\PurchaseImport;
use App\Models\PurchaseImportItem;
use App\Models\Supplier;
use App\Services\PurchaseReceivingService;
use App\Services\GeminiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseImportController extends Controller
{
    public function index(\Illuminate\Http\Request $request): Response
    {
        $imports = PurchaseImport::latest()
            ->when(! $request->boolean('all'), fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->withCount('items')
            ->get();
        $deletable = $request->user()->can('inventory.manage') ? PurchaseImport::deletable()->pluck('id')->flip() : collect();
        $imports = $imports
            ->map(fn ($i) => [
                'id' => $i->id,
                'original_filename' => $i->original_filename,
                'supplier' => $i->supplier,
                'invoice_number' => $i->invoice_number,
                'invoice_date' => $i->invoice_date?->format('Y-m-d'),
                'total_amount' => $i->total_amount,
                'status' => $i->status,
                'items_count' => $i->items_count,
                'deletable' => $deletable->has($i->id),
                'created_at' => $i->created_at->format('Y-m-d H:i'),
            ]);

        return Inertia::render('PurchaseImport/Index', ['imports' => $imports, 'showAll' => $request->boolean('all')]);
    }

    public function create(): Response
    {
        return Inertia::render('PurchaseImport/Create');
    }

    /**
     * Upload PDF and extract with Gemini â€” returns preview data without saving confirmed stock.
     */
    public function extract(Request $request, GeminiService $gemini)
    {
        $request->validate([
            'pdf' => ['required', 'file', 'mimes:pdf', 'max:20480'],
        ]);

        $file = $request->file('pdf');
        $pdfBase64 = base64_encode(file_get_contents($file->getRealPath()));

        $extracted = $gemini->extractInvoice($pdfBase64);

        $supplierId = null;
        $supplierName = trim($extracted['supplier'] ?? '');

        if ($supplierName !== '') {
            $supplierId = Supplier::firstOrCreate(['name' => $supplierName])->id;
        }

        $totalAmount = (float) ($extracted['total_amount'] ?? 0);

        // Save as pending import
        $import = PurchaseImport::create([
            'original_filename' => $file->getClientOriginalName(),
            'supplier' => $extracted['supplier'] ?? null,
            'supplier_id' => $supplierId,
            'invoice_date' => $extracted['invoice_date'] ?? null,
            'invoice_number' => $extracted['invoice_number'] ?? null,
            'total_amount' => $totalAmount,
            'due' => $totalAmount,
            'raw_extracted' => $extracted,
            'status' => 'draft',
        ]);

        // Save items (unlinked to products yet)
        foreach ($extracted['items'] ?? [] as $item) {
            $import->items()->create([
                'product_name' => $item['product_name'] ?? 'Unknown',
                'variant_name' => $item['variant_name'] ?? null,
                'sku' => $item['sku'] ?? null,
                'quantity' => (int) ($item['quantity'] ?? 0),
                'unit_cost' => (float) ($item['unit_cost'] ?? 0),
                'total_cost' => (float) ($item['total_cost'] ?? 0),
            ]);
        }

        return redirect()->route('purchase-imports.show', $import);
    }

    public function show(PurchaseImport $purchaseImport): Response|\Illuminate\Http\RedirectResponse
    {
        if (in_array($purchaseImport->source, ['manual', 'quotation'], true)) {
            return redirect()->route('purchases.show', $purchaseImport);
        }
        $purchaseImport->load('items', 'purchaseCosts');

        return Inertia::render('PurchaseImport/Show', [
            'purchaseImport' => [
                'id' => $purchaseImport->id,
                'original_filename' => $purchaseImport->original_filename,
                'supplier' => $purchaseImport->supplier,
                'supplier_id' => $purchaseImport->supplier_id,
                'invoice_number' => $purchaseImport->invoice_number,
                'invoice_date' => $purchaseImport->invoice_date?->format('Y-m-d'),
                'total_amount' => $purchaseImport->total_amount,
                'amount_paid' => $purchaseImport->amount_paid,
                'due' => $purchaseImport->due,
                'status' => $purchaseImport->status,
                'funder_id' => $purchaseImport->funder_id,
                'items' => $purchaseImport->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'variant_name' => $item->variant_name,
                    'sku' => $item->sku,
                    'quantity' => $item->quantity,
                    'unit_cost' => $item->unit_cost,
                    'total_cost' => $item->total_cost,
                ]),
                'purchase_costs' => $purchaseImport->purchaseCosts->map(fn ($cost) => [
                    'id' => $cost->id,
                    'type' => $cost->type,
                    'amount' => $cost->amount,
                    'notes' => $cost->notes,
                ]),
            ],
            'costTypes' => PurchaseCost::TYPES,
            'funders' => Funder::options($purchaseImport->funder_id),
        ]);
    }

    /** Delete a purchase nothing has arrived for. Items and costs cascade; pre-order demand and the quotation reopen. */
    public function destroy(PurchaseImport $purchaseImport, PreorderReceipts $preorders)
    {
        $deleted = DB::transaction(function () use ($purchaseImport, $preorders) {
            // same row lock as receiving, so a delete cannot race a receipt
            $po = PurchaseImport::deletable()->whereKey($purchaseImport->id)->lockForUpdate()->first();
            if (! $po) {
                return false;
            }

            $demands = PreorderDemand::whereIn('purchase_item_id', $po->items()->pluck('id'))
                ->where('status', PreorderDemand::ORDERED)->get();
            foreach ($demands as $demand) {
                $demand->update([
                    'status' => $demand->purchase_quotation_item_id ? PreorderDemand::QUOTED : PreorderDemand::OPEN,
                    'purchase_item_id' => null,
                ]);
            }
            // back to 'quoted' so it can be accepted again; 'accepted' has no normal transition out
            PurchaseQuotation::whereKey($po->quotation_id)->where('status', 'accepted')->update(['status' => 'quoted']);
            $po->delete();
            $preorders->refreshInvoices($demands->pluck('invoice_id')->all());

            return true;
        });

        return $deleted
            ? redirect()->route('purchase-imports.index')->with('success', 'Purchase deleted.')
            : back()->withErrors(['error' => 'This purchase has received goods or payments and cannot be deleted.']);
    }

    public function storeCost(Request $request, PurchaseImport $purchaseImport)
    {
        $data = $request->validate([
            'type' => ['required', 'string', 'in:'.implode(',', PurchaseCost::TYPES)],
            'amount' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $purchaseImport->purchaseCosts()->create($data);

        if ($purchaseImport->status === 'received') {
            $purchaseImport->applyLandedCosts();
        }

        return back()->with('success', 'Landed cost added.');
    }

    public function destroyCost(PurchaseImport $purchaseImport, PurchaseCost $cost)
    {
        $cost->delete();

        if ($purchaseImport->status === 'received') {
            $purchaseImport->applyLandedCosts();
        }

        return back()->with('success', 'Landed cost removed.');
    }

    /**
     * Confirm import: create/update products, variants, and stock.
     */
    public function confirm(Request $request, PurchaseImport $purchaseImport)
    {
        if (app(PurchaseReceivingService::class)->isReceived($purchaseImport)) {
            return back()->withErrors(['error' => 'This import has already been confirmed.']);
        }

        // Allow editing items before confirm
        $request->validate([
            'items' => ['required', 'array'],
            'items.*.id' => ['required', 'integer'],
            'items.*.product_name' => ['required', 'string'],
            'items.*.variant_name' => ['nullable', 'string'],
            'items.*.sku' => ['nullable', 'string'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.total_cost' => ['required', 'numeric', 'min:0'],
            // NULL = not specified: receiving keeps the products' current funder (see FunderTagging::tagFromPurchase)
            'funder_id' => ['nullable', Funder::rule($purchaseImport->funder_id)],
        ]);

        DB::transaction(function () use ($request, $purchaseImport) {
            if ($request->has('funder_id')) {
                $purchaseImport->update(['funder_id' => $request->input('funder_id') ?: null]);
            }
            app(PurchaseReceivingService::class)->receive($purchaseImport, $request->items, $request->user(), landed: true);
        });

        return redirect()->route('purchase-imports.index')
            ->with('success', 'Purchase import confirmed. Stock updated.');
    }
}
