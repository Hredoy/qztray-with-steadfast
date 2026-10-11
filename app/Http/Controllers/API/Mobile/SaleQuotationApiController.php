<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\SaleQuotation;
use App\Services\Sales\SaleQuotationService;
use App\Support\MobileData;
use Illuminate\Http\Request;

/** Sale quotations for the staff app (the successor of Order Notes). Same service as the web screens. */
class SaleQuotationApiController extends Controller
{
    public function __construct(private SaleQuotationService $service) {}

    public function index(Request $request)
    {
        $q = trim($request->string('q')->toString());
        $rows = SaleQuotation::withCount('items')
            ->when(! $request->query('status'), fn ($x) => $x->whereIn('status', SaleQuotationService::OPEN))
            ->when($request->query('status') && $request->query('status') !== 'all', fn ($x) => $x->where('status', $request->query('status')))
            ->when($q !== '', fn ($x) => $x->where(fn ($s) => $s->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")->orWhere('number', 'like', "%{$q}%")))
            ->latest('id')->paginate(25)->withQueryString();

        return response()->json([
            'data' => $rows->getCollection()->map(fn (SaleQuotation $s) => $this->row($s))->values(),
            'meta' => MobileData::pagination($rows),
            'statuses' => array_keys(SaleQuotationService::TRANSITIONS),
        ]);
    }

    public function show(SaleQuotation $saleQuotation)
    {
        $q = $saleQuotation->load('items');

        return response()->json([
            'data' => $this->row($q) + [
                'address' => $q->address, 'notes' => $q->notes, 'customer_id' => $q->customer_id, 'subtotal' => (float) $q->subtotal, 'discount_total' => (float) $q->discount_total,
                'tax_total' => (float) $q->tax_total, 'delivery_charge' => (float) $q->delivery_charge,
                'items' => $q->items->map(fn ($i) => ['name' => $i->name, 'sku' => $i->sku, 'qty' => (int) $i->qty, 'unit_price' => (float) $i->unit_price, 'discount' => (float) $i->discount, 'line_total' => (float) $i->line_total])->values(),
            ],
            'transitions' => array_values(array_diff(SaleQuotationService::TRANSITIONS[$q->status] ?? [], ['converted'])),
            'can_convert' => in_array($q->status, ['draft', 'sent', 'accepted'], true),
            'share_text' => $this->service->text($q),
            'whatsapp_url' => $this->service->whatsappUrl($q),
        ]);
    }

    public function store(Request $request)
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
        ]);
        $q = $this->service->save($d, null, $request->user()?->id);

        return response()->json(['message' => 'Quotation created.', 'data' => $this->row($q->loadCount('items'))], 201);
    }

    public function transition(Request $request, SaleQuotation $saleQuotation)
    {
        $to = $request->validate(['status' => ['required', 'in:sent,accepted,rejected,expired']])['status'];
        $q = $this->service->transition($saleQuotation, $to);

        return response()->json(['data' => $this->row($q->loadCount('items'))]);
    }

    public function convert(Request $request, SaleQuotation $saleQuotation)
    {
        $invoice = $this->service->convert($saleQuotation);

        return response()->json(['message' => 'Quotation converted to a sale.', 'data' => MobileData::invoice($invoice, $request->bearerToken())]);
    }

    private function row(SaleQuotation $s): array
    {
        return [
            'id' => $s->id, 'number' => $s->number, 'status' => $s->status, 'name' => $s->name, 'phone' => $s->phone, 'grand_total' => (float) $s->grand_total,
            'valid_until' => $s->valid_until?->toDateString(), 'items_count' => $s->items_count ?? $s->items()->count(), 'converted_invoice_id' => $s->converted_invoice_id,
        ];
    }
}
