<?php

namespace App\Http\Controllers;

use App\Actions\AcceptQuotation;
use App\Models\PurchaseImport;
use App\Models\PurchaseQuotation;
use App\Models\Supplier;
use App\Services\IdGenerateService;
use App\Services\Purchasing\PurchaseQuotationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PurchaseQuotationController extends Controller
{
    public function __construct(private PurchaseQuotationService $service) {}

    public function index(Request $request)
    {
        $quotations = PurchaseQuotation::with('supplier:id,name')->withCount('items')
            ->when(! $request->query('status'), fn ($q) => $q->whereIn('status', PurchaseQuotationService::OPEN))
            ->when($request->query('status') && $request->query('status') !== 'all', fn ($q) => $q->where('status', $request->query('status')))
            ->latest('id')->paginate(25)->withQueryString();

        return Inertia::render('purchase-quotations/Index', [
            'quotations' => $quotations,
            'filters' => ['status' => $request->query('status')],
            'statuses' => array_keys(PurchaseQuotationService::TRANSITIONS),
        ]);
    }

    public function create()
    {
        return Inertia::render('purchase-quotations/Form', ['quotation' => null, 'suppliers' => $this->suppliers()]);
    }

    public function store(Request $request, IdGenerateService $ids)
    {
        $data = $this->validated($request);
        $q = DB::transaction(function () use ($data, $ids, $request) {
            $q = PurchaseQuotation::create([
                'number' => $ids->generateNextPurchaseQuotationNo(),
                'supplier_id' => $data['supplier_id'], 'valid_until' => $data['valid_until'] ?? null,
                'notes' => $data['notes'] ?? null, 'user_id' => $request->user()?->id, 'status' => 'draft',
            ]);
            $q->items()->createMany($data['items']);

            return $q;
        });

        return redirect()->route('purchase-quotations.show', $q)->with('success', 'Quotation created.');
    }

    public function show(PurchaseQuotation $purchaseQuotation)
    {
        $q = $purchaseQuotation->load('supplier', 'items.variant.product');

        return Inertia::render('purchase-quotations/Show', [
            'quotation' => $this->present($q),
            'can_accept' => $q->status === 'quoted',
            'purchase_id' => PurchaseImport::where('quotation_id', $q->id)->value('id'),
            'transitions' => array_values(array_diff(PurchaseQuotationService::TRANSITIONS[$q->status], ['accepted'])),
            'whatsapp_url' => $this->service->whatsappUrl($q),
            'share_text' => $this->service->text($q),
        ]);
    }

    public function edit(PurchaseQuotation $purchaseQuotation)
    {
        abort_if($purchaseQuotation->isLocked(), 403, 'Accepted quotations are locked.');

        return Inertia::render('purchase-quotations/Form', [
            'quotation' => $this->present($purchaseQuotation->load('supplier', 'items.variant.product')),
            'suppliers' => $this->suppliers(),
        ]);
    }

    public function update(Request $request, PurchaseQuotation $purchaseQuotation)
    {
        abort_if($purchaseQuotation->isLocked(), 403, 'Accepted quotations are locked.');
        $data = $this->validated($request);
        DB::transaction(function () use ($data, $purchaseQuotation) {
            $purchaseQuotation->update([
                'supplier_id' => $data['supplier_id'], 'valid_until' => $data['valid_until'] ?? null, 'notes' => $data['notes'] ?? null,
            ]);
            $purchaseQuotation->items()->delete();
            $purchaseQuotation->items()->createMany($data['items']);
        });

        return redirect()->route('purchase-quotations.show', $purchaseQuotation)->with('success', 'Quotation updated.');
    }

    public function transition(Request $request, PurchaseQuotation $purchaseQuotation)
    {
        // accepted is handled by the Accept->purchase flow (Day 41), not by a plain status change.
        $to = $request->validate(['status' => ['required', 'in:sent,quoted,rejected,expired']])['status'];
        $this->service->transition($purchaseQuotation, $to);

        return back()->with('success', 'Status updated.');
    }

    public function accept(PurchaseQuotation $purchaseQuotation, AcceptQuotation $accept)
    {
        $po = $accept($purchaseQuotation);

        return redirect()->route('purchases.show', $po)->with('success', 'Quotation accepted.');
    }

    public function pdf(PurchaseQuotation $purchaseQuotation)
    {
        $q = $purchaseQuotation->load('supplier', 'items.variant.product');
        $rows = $q->items->map(fn ($i) => ['name' => $this->service->itemName($i), 'item' => $i]);

        return Pdf::loadView('prints.pdf.purchase-quotation', ['q' => $q, 'rows' => $rows])
            ->setPaper('a4')->setOptions(['defaultFont' => 'DejaVu Sans'])
            ->download($q->number.'.pdf');
    }

    private function suppliers()
    {
        return Supplier::orderBy('name')->get(['id', 'name', 'phone']);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'valid_until' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['nullable', 'exists:product_variants,id'],
            'items.*.draft_product_name' => ['nullable', 'string', 'max:255'],
            'items.*.draft_options' => ['nullable', 'array'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.quoted_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.moq' => ['nullable', 'integer', 'min:0'],
            'items.*.lead_time_days' => ['nullable', 'integer', 'min:0'],
            'items.*.demand_id' => ['nullable', 'integer'],
            'items.*.is_free_stock' => ['boolean'],
        ]);
        foreach ($data['items'] as $n => $i) {
            if (empty($i['variant_id']) && blank($i['draft_product_name'] ?? null)) {
                throw ValidationException::withMessages(["items.$n.variant_id" => 'Pick a product or name the new product.']);
            }
        }

        return $data;
    }

    private function present(PurchaseQuotation $q): array
    {
        return [
            'id' => $q->id, 'number' => $q->number, 'status' => $q->status, 'locked' => $q->isLocked(),
            'supplier_id' => $q->supplier_id, 'supplier' => $q->supplier?->only('id', 'name', 'phone'),
            'valid_until' => $q->valid_until?->toDateString(), 'notes' => $q->notes,
            'items' => $q->items->map(fn ($i) => [
                'variant_id' => $i->variant_id, 'name' => $this->service->itemName($i), 'sku' => $i->variant?->sku,
                'draft_product_name' => $i->draft_product_name, 'draft_options' => $i->draft_options,
                'qty' => $i->qty, 'quoted_price' => $i->quoted_price, 'moq' => $i->moq,
                'lead_time_days' => $i->lead_time_days, 'demand_id' => $i->demand_id, 'is_free_stock' => $i->is_free_stock,
            ])->values(),
        ];
    }
}
