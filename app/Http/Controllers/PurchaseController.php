<?php

namespace App\Http\Controllers;

use App\Models\Funder;
use App\Models\ProductVariant;
use App\Models\PurchaseCost;
use App\Models\PurchaseImport;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\PurchaseReceivingService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Manual purchases (source=manual): draft/ordered form. Receiving lives in PurchaseReceivingService. */
class PurchaseController extends Controller
{
    public function create()
    {
        return Inertia::render('Purchases/Form', ['purchase' => null] + $this->lookups());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $po = DB::transaction(fn () => $this->save(new PurchaseImport(['source' => 'manual', 'original_filename' => 'manual']), $data));

        return redirect()->route('purchases.show', $po)->with('success', 'Purchase saved.');
    }

    public function edit(PurchaseImport $purchase)
    {
        abort_unless($this->editable($purchase), 403, 'This purchase can no longer be edited.');
        $purchase->load('items.variant', 'purchaseCosts');

        return Inertia::render('Purchases/Form', ['purchase' => [
            'id' => $purchase->id, 'supplier_id' => $purchase->supplier_id, 'invoice_date' => $purchase->invoice_date?->toDateString(),
            'invoice_number' => $purchase->invoice_number, 'warehouse_id' => $purchase->warehouse_id,
            'expected_at' => $purchase->expected_at?->toDateString(), 'notes' => $purchase->notes, 'status' => $purchase->status,
            'discount' => $purchase->discount, 'tax' => $purchase->tax, 'amount_paid' => $purchase->amount_paid,
            'funder_id' => $purchase->funder_id,
            'items' => $purchase->items->map(fn ($i) => [
                'product_variant_id' => $i->product_variant_id, 'product_name' => $i->product_name, 'variant_name' => $i->variant_name,
                'sku' => $i->sku, 'quantity' => $i->quantity, 'unit_cost' => $i->unit_cost, 'set_cost' => $i->set_cost,
                'last_cost' => $i->variant?->last_cost,
            ])->values(),
            'costs' => $purchase->purchaseCosts->map->only('type', 'amount')->values(),
        ]] + $this->lookups($purchase->funder_id));
    }

    public function update(Request $request, PurchaseImport $purchase)
    {
        abort_unless($this->editable($purchase), 403, 'This purchase can no longer be edited.');
        $data = $this->validated($request, $purchase->funder_id);
        DB::transaction(fn () => $this->save($purchase, $data));

        return redirect()->route('purchases.show', $purchase)->with('success', 'Purchase updated.');
    }

    public function show(PurchaseImport $purchase)
    {
        $purchase->load('items.variant', 'purchaseCosts', 'receipts.items', 'funder');

        return Inertia::render('Purchases/Show', [
            'purchase' => [
                'id' => $purchase->id, 'supplier' => $purchase->supplier, 'funder' => $purchase->funder?->name, 'status' => $purchase->status, 'editable' => $this->editable($purchase),
                'invoice_number' => $purchase->invoice_number, 'invoice_date' => $purchase->invoice_date?->toDateString(),
                'total_amount' => $purchase->total_amount, 'amount_paid' => $purchase->amount_paid, 'due' => $purchase->due,
                'items' => $purchase->items->map(fn ($i) => [
                    'id' => $i->id, 'product_variant_id' => $i->product_variant_id, 'name' => trim($i->product_name.' '.$i->variant_name), 'sku' => $i->sku, 'quantity' => $i->quantity,
                    'unit_cost' => $i->unit_cost, 'set_cost' => $i->set_cost, 'last_cost' => $i->variant?->last_cost,
                    'received' => (int) $purchase->receipts->flatMap->items->where('purchase_import_item_id', $i->id)->sum('quantity'),
                ])->values(),
                'costs' => $purchase->purchaseCosts->map->only('type', 'amount')->values(),
            ],
        ]);
    }

    public function receive(Request $request, PurchaseImport $purchase, PurchaseReceivingService $svc)
    {
        $data = $request->validate([
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'allow_over' => ['nullable', 'boolean'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'min:0'],
        ]);

        try {
            $svc->receiveLines($purchase, $data['lines'], $data['idempotency_key'] ?? null, $request->user(), (bool) ($data['allow_over'] ?? false));
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('purchases.show', $purchase)->with('success', 'Stock received.');
    }

    private function editable(PurchaseImport $p): bool
    {
        return $p->source === 'manual' && in_array($p->status, ['draft', 'ordered'], true) && ! $p->receipts()->exists();
    }

    private function lookups(?int $funderId = null): array
    {
        return [
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name', 'is_default']),
            'funders' => Funder::options($funderId),
            'costTypes' => PurchaseCost::TYPES,
        ];
    }

    public function validated(Request $request, ?int $currentFunderId = null): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'invoice_date' => ['nullable', 'date'],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'funder_id' => ['nullable', Funder::rule($currentFunderId)],
            'expected_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'in:draft,ordered'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tax' => ['nullable', 'numeric', 'min:0'],
            'amount_paid' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['nullable', 'exists:product_variants,id'],
            'items.*.product_name' => ['nullable', 'string', 'max:255'],
            'items.*.variant_name' => ['nullable', 'string', 'max:255'],
            'items.*.sku' => ['nullable', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.set_cost' => ['nullable', 'boolean'],
            'costs' => ['nullable', 'array'],
            'costs.*.type' => ['required', 'in:'.implode(',', PurchaseCost::TYPES)],
            'costs.*.amount' => ['required', 'numeric', 'min:0'],
        ]);
        foreach ($data['items'] as $n => $i) {
            if (empty($i['product_variant_id']) && blank($i['product_name'] ?? null)) {
                throw ValidationException::withMessages(["items.$n.product_variant_id" => 'Pick a product or name the new product.']);
            }
        }

        return $data;
    }

    public function save(PurchaseImport $po, array $d): PurchaseImport
    {
        $lines = collect($d['items'])->map(function ($i) {
            $v = ! empty($i['product_variant_id']) ? ProductVariant::with('product')->find($i['product_variant_id']) : null;

            return [
                'product_id' => $v?->product_id, 'product_variant_id' => $v?->id,
                'product_name' => $v?->product->name ?? $i['product_name'], 'variant_name' => $v ? $v->variant_name : ($i['variant_name'] ?? null),
                'sku' => $v?->sku ?? ($i['sku'] ?? null), 'quantity' => $i['quantity'], 'unit_cost' => $i['unit_cost'],
                'total_cost' => round($i['quantity'] * $i['unit_cost'], 2), 'set_cost' => (bool) ($i['set_cost'] ?? false),
            ];
        });
        $discount = (float) ($d['discount'] ?? 0);
        $tax = (float) ($d['tax'] ?? 0);
        $paid = (float) ($d['amount_paid'] ?? 0);
        $total = round($lines->sum('total_cost') - $discount + $tax, 2);

        $po->fill([
            'supplier_id' => $d['supplier_id'], 'supplier' => Supplier::find($d['supplier_id'])->name,
            'invoice_date' => $d['invoice_date'] ?? null, 'invoice_number' => $d['invoice_number'] ?? null,
            'funder_id' => $d['funder_id'] ?? $po->funder_id ?? Funder::owner()->id,
            'warehouse_id' => $d['warehouse_id'] ?? Warehouse::default()->id, 'expected_at' => $d['expected_at'] ?? null,
            'notes' => $d['notes'] ?? null, 'status' => $d['status'], 'discount' => $discount, 'tax' => $tax,
            'total_amount' => $total, 'amount_paid' => $paid, 'due' => round($total - $paid, 2),
        ])->save();

        $po->items()->delete();
        $po->items()->createMany($lines->all());
        $po->purchaseCosts()->delete();
        $po->purchaseCosts()->createMany(collect($d['costs'] ?? [])->map(fn ($c) => ['type' => $c['type'], 'amount' => $c['amount']])->all());

        return $po;
    }
}
