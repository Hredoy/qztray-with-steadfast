<?php

namespace App\Http\Controllers;

use App\Models\PurchaseImport;
use App\Models\PurchaseReturn;
use App\Models\StockLevel;
use App\Services\Purchasing\PurchaseReturnService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PurchaseReturnController extends Controller
{
    public function __construct(private PurchaseReturnService $service) {}

    public function index()
    {
        return Inertia::render('purchase-returns/Index', [
            'returns' => PurchaseReturn::with('supplier:id,name', 'purchaseImport:id,invoice_number')->latest('id')->paginate(25),
        ]);
    }

    public function create(Request $request)
    {
        $purchase = $request->integer('purchase') ? PurchaseImport::with('items.variant.product')->find($request->integer('purchase')) : null;

        return Inertia::render('purchase-returns/Create', [
            'purchases' => PurchaseImport::whereNotNull('supplier_id')->whereNotNull('received_at')->latest('id')->limit(200)
                ->get(['id', 'invoice_number', 'invoice_date'])->map(fn ($p) => ['id' => $p->id, 'label' => ($p->invoice_number ?? "#{$p->id}").' · '.($p->invoice_date?->toDateString() ?? '')]),
            'purchase' => $purchase ? [
                'id' => $purchase->id,
                'label' => $purchase->invoice_number ?? "#{$purchase->id}",
                'items' => $purchase->items->filter(fn ($i) => $i->product_variant_id)->map(fn ($i) => [
                    'id' => $i->id, 'product_variant_id' => $i->product_variant_id, 'name' => trim($i->product_name.' '.$i->variant_name), 'unit_cost' => (float) $i->unit_cost,
                    'returnable' => $this->service->returnable($i), 'in_stock' => $i->variant ? StockLevel::totalOnHand($i->variant->id) : 0,
                ])->values(),
            ] : null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'purchase_import_id' => ['required', 'exists:purchase_imports,id'],
            'returned_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['nullable', 'integer', 'min:0'],
        ]);

        $return = $this->service->create(PurchaseImport::findOrFail($data['purchase_import_id']), $data['items'], $data['returned_at'], $data['notes'] ?? null, $request->user());

        return redirect()->route('purchase-returns.show', $return)->with('success', 'Purchase return recorded.');
    }

    public function show(PurchaseReturn $purchaseReturn)
    {
        $purchaseReturn->load('supplier:id,name', 'purchaseImport:id,invoice_number', 'items.purchaseImportItem');

        return Inertia::render('purchase-returns/Show', ['purchaseReturn' => [
            'id' => $purchaseReturn->id, 'number' => $purchaseReturn->number, 'returned_at' => $purchaseReturn->returned_at->toDateString(),
            'total' => (float) $purchaseReturn->total, 'credit_applied' => (float) $purchaseReturn->credit_applied, 'notes' => $purchaseReturn->notes,
            'supplier' => $purchaseReturn->supplier, 'purchase' => $purchaseReturn->purchaseImport,
            'items' => $purchaseReturn->items->map(fn ($i) => [
                'product_variant_id' => $i->purchaseImportItem->product_variant_id,
                'name' => trim($i->purchaseImportItem->product_name.' '.$i->purchaseImportItem->variant_name),
                'quantity' => $i->quantity, 'unit_cost' => (float) $i->unit_cost, 'total' => (float) $i->total,
            ]),
        ]]);
    }
}
