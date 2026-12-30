<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\Invoice;
use App\Models\SaleReturn;
use App\Services\Sales\SaleReturnService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SaleReturnController extends Controller
{
    public function __construct(private SaleReturnService $service) {}

    public function index()
    {
        return Inertia::render('sale-returns/Index', [
            'returns' => SaleReturn::with('invoice:id,invoice_id', 'customer:id,name')->latest('id')->paginate(25),
        ]);
    }

    public function create(Request $request)
    {
        $invoice = Invoice::with('items')->findOrFail($request->integer('invoice'));

        return Inertia::render('sale-returns/Create', [
            'invoice' => [
                'id' => $invoice->id, 'invoice_id' => $invoice->invoice_id, 'grand_total' => (float) $invoice->grand_total,
                'paid_amount' => (float) $invoice->paid_amount, 'has_customer' => (bool) $invoice->customer_id,
            ],
            'refundOnly' => $this->service->isRefundOnly($invoice),
            'items' => $invoice->items->map(fn ($i) => [
                'id' => $i->id, 'product_variant_id' => $i->product_variant_id, 'name' => $i->name, 'qty' => $i->qty, 'returnable' => $this->service->returnable($i),
                'unit' => $i->qty ? round((float) $i->line_total / $i->qty, 2) : 0,
            ])->values(),
            'accounts' => CashAccount::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'invoice_id' => ['required', 'exists:invoices,id'],
            'reason' => ['nullable', 'string', 'max:500'],
            'refund_method' => ['required', 'in:cash_account,customer_credit,none'],
            'refund_amount' => ['nullable', 'numeric', 'min:0'],
            'cash_account_id' => ['nullable', 'exists:cash_accounts,id'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'items' => ['nullable', 'array'],
            'items.*.qty' => ['nullable', 'integer', 'min:0'],
            'items.*.condition' => ['nullable', 'in:restock,damaged'],
        ]);

        $return = $this->service->create(
            Invoice::findOrFail($data['invoice_id']), $data['items'] ?? [], $data['reason'] ?? '', $data['refund_method'],
            isset($data['refund_amount']) ? (float) $data['refund_amount'] : null, $data['cash_account_id'] ?? null,
            isset($data['amount']) ? (float) $data['amount'] : null, $request->user(),
        );

        return redirect()->route('sale-returns.show', $return)->with('success', 'Return recorded.');
    }

    public function show(SaleReturn $saleReturn)
    {
        $saleReturn->load('invoice:id,invoice_id', 'customer:id,name', 'items.invoiceItem');

        return Inertia::render('sale-returns/Show', ['saleReturn' => [
            'id' => $saleReturn->id, 'number' => $saleReturn->number, 'reason' => $saleReturn->reason, 'created_at' => $saleReturn->created_at->toDateString(),
            'total' => (float) $saleReturn->total, 'refund_method' => $saleReturn->refund_method, 'refund_amount' => (float) $saleReturn->refund_amount,
            'invoice' => $saleReturn->invoice, 'customer' => $saleReturn->customer,
            'items' => $saleReturn->items->map(fn ($i) => [
                'product_variant_id' => $i->invoiceItem->product_variant_id, 'name' => $i->invoiceItem->name, 'qty' => $i->qty, 'unit_price' => (float) $i->unit_price, 'total' => (float) $i->total, 'condition' => $i->condition,
            ]),
        ]]);
    }

    public function pdf(SaleReturn $saleReturn)
    {
        $saleReturn->load('invoice', 'customer', 'items.invoiceItem');

        return Pdf::loadView('prints.pdf.credit-note', ['r' => $saleReturn])
            ->setPaper('a4')->setOptions(['defaultFont' => 'DejaVu Sans'])
            ->download('CN-'.$saleReturn->number.'.pdf');
    }
}
