<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\SaleQuotation;
use App\Services\Sales\SaleQuotationService;
use App\Support\Erp\TaxSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SaleQuotationController extends Controller
{
    public function __construct(private SaleQuotationService $service) {}

    public function index(Request $request)
    {
        $q = $request->string('q')->toString();
        $rows = SaleQuotation::withCount('items')
            // Open (not yet accepted-and-converted, rejected or expired) by default; status=all shows everything.
            ->when(! $request->query('status'), fn ($x) => $x->whereIn('status', SaleQuotationService::OPEN))
            ->when($request->query('status') && $request->query('status') !== 'all', fn ($x) => $x->where('status', $request->query('status')))
            ->when($q, fn ($x) => $x->where(fn ($s) => $s->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")->orWhere('number', 'like', "%{$q}%")))
            ->latest('id')->paginate(25)->withQueryString();

        return Inertia::render('sale-quotations/Index', [
            'quotations' => $rows,
            'filters' => ['status' => $request->query('status'), 'q' => $q],
            'statuses' => array_keys(SaleQuotationService::TRANSITIONS),
        ]);
    }

    public function create()
    {
        return Inertia::render('sale-quotations/Form', ['quotation' => null] + $this->formProps());
    }

    public function store(Request $request)
    {
        $q = $this->service->save($this->validated($request), null, $request->user()?->id);

        return redirect()->route('sale-quotations.show', $q)->with('success', 'Quotation created.');
    }

    public function show(SaleQuotation $saleQuotation)
    {
        $q = $saleQuotation->load('items');

        return Inertia::render('sale-quotations/Show', [
            'quotation' => $this->present($q),
            'transitions' => array_values(SaleQuotationService::TRANSITIONS[$q->status]),
            'can_convert' => in_array($q->status, ['draft', 'sent', 'accepted'], true),
            'whatsapp_url' => $this->service->whatsappUrl($q),
        ]);
    }

    public function edit(SaleQuotation $saleQuotation)
    {
        abort_if($saleQuotation->isLocked(), 403, 'This quotation is locked.');

        return Inertia::render('sale-quotations/Form', ['quotation' => $this->present($saleQuotation->load('items'))] + $this->formProps());
    }

    public function update(Request $request, SaleQuotation $saleQuotation)
    {
        abort_if($saleQuotation->isLocked(), 403, 'This quotation is locked.');
        $this->service->save($this->validated($request), $saleQuotation);

        return redirect()->route('sale-quotations.show', $saleQuotation)->with('success', 'Quotation updated.');
    }

    public function transition(Request $request, SaleQuotation $saleQuotation)
    {
        $to = $request->validate(['status' => ['required', 'in:sent,accepted,rejected,expired']])['status'];
        $this->service->transition($saleQuotation, $to);

        return back()->with('success', 'Status updated.');
    }

    public function convert(SaleQuotation $saleQuotation)
    {
        $invoice = $this->service->convert($saleQuotation);

        return redirect()->route('invoices.show', $invoice)->with('success', 'Quotation converted to sale.');
    }

    public function pdf(SaleQuotation $saleQuotation)
    {
        $q = $saleQuotation->load('items');

        return Pdf::loadView('prints.pdf.sale-quotation', ['q' => $q])
            ->setPaper('a4')->setOptions(['defaultFont' => 'DejaVu Sans'])
            ->download($q->number.'.pdf');
    }

    private function formProps(): array
    {
        return [
            'customers' => Customer::with('addresses:id,customer_id,address')->orderBy('name')->get(['id', 'name', 'phone'])
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'address' => $c->addresses->first()?->address]),
            'sale' => ['tax' => TaxSettings::default(), 'canEditPrice' => (bool) auth()->user()?->can('prices.edit')],
        ];
    }

    private function validated(Request $request): array
    {
        $d = $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'valid_until' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'order_discount' => ['nullable', 'numeric', 'min:0'],
            'order_discount_type' => ['nullable', 'in:fixed,percent'],
            'delivery_charge' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['nullable', 'exists:product_variants,id'],
            'items.*.name' => ['required', 'string', 'max:5000'],
            'items.*.sku' => ['nullable', 'string', 'max:255'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_type' => ['nullable', 'in:fixed,percent'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0'],
        ]);

        return $d;
    }

    private function present(SaleQuotation $q): array
    {
        return [
            'id' => $q->id, 'number' => $q->number, 'status' => $q->status, 'locked' => $q->isLocked(),
            'customer_id' => $q->customer_id, 'name' => $q->name, 'phone' => $q->phone, 'address' => $q->address,
            'valid_until' => $q->valid_until?->toDateString(), 'notes' => $q->notes, 'converted_invoice_id' => $q->converted_invoice_id,
            'order_discount' => $q->order_discount, 'order_discount_type' => $q->order_discount_type, 'delivery_charge' => $q->delivery_charge,
            'subtotal' => $q->subtotal, 'discount_total' => $q->discount_total, 'tax_total' => $q->tax_total, 'grand_total' => $q->grand_total,
            'items' => $q->items->map(fn ($i) => [
                'product_variant_id' => $i->product_variant_id, 'name' => $i->name, 'sku' => $i->sku, 'qty' => $i->qty,
                'unit_price' => $i->unit_price, 'discount' => $i->discount, 'discount_type' => $i->discount_type,
                'tax_rate' => $i->tax_rate, 'line_total' => $i->line_total,
            ])->values(),
        ];
    }
}
