<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\InvoicePayment;
use App\Models\WebOrder;
use App\Models\WebPaymentProof;
use App\Services\Shop\WebOrderApproval;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class WebOrderController extends Controller
{
    private const STATUSES = ['pending', 'balance', 'approved', 'rejected'];

    public function index(Request $request)
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'pending';

        $orders = WebOrder::query()
            ->when($status === 'balance', fn ($q) => $q->balanceWaiting(), fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(25, ['id', 'number', 'type', 'name', 'phone', 'total', 'payment_method', 'status', 'created_at'])->withQueryString();

        return $request->is('api/*')
            ? response()->json($orders)
            : Inertia::render('web-orders/Index', ['status' => $status, 'statuses' => self::STATUSES, 'orders' => $orders]);
    }

    public function show(Request $request, WebOrder $webOrder)
    {
        $api = $request->is('api/*');
        $data = [
            'order' => [
                ...$webOrder->only(['id', 'number', 'type', 'status', 'name', 'phone', 'address', 'thana', 'district', 'payment_method', 'invoice_id', 'reject_reason', 'created_at']),
                'subtotal' => (float) $webOrder->subtotal,
                'discount_total' => (float) $webOrder->discount_total,
                'tax_total' => (float) $webOrder->tax_total,
                'delivery_charge' => (float) $webOrder->delivery_charge,
                'total' => (float) $webOrder->total,
                'deposit' => $webOrder->pricing['deposit'] ?? null,
                'hold_expired' => $webOrder->status === 'pending' && ! $webOrder->isHolding(),
                'items' => $webOrder->items->map->only(['product_variant_id', 'name', 'qty', 'unit_price', 'line_total']),
                'proofs' => $webOrder->proofs->map(fn (WebPaymentProof $p) => [
                    'url' => $api ? "/api/mobile/web-orders/{$webOrder->id}/proofs/{$p->id}" : route('web-orders.proof', [$webOrder, $p], false),
                    'id' => $p->id,
                    'status' => $p->status,
                    'method' => $p->method,
                    'claimed' => (float) $p->claimed_amount,
                    'verified' => $p->verified_amount === null ? null : (float) $p->verified_amount,
                    'trx_id' => $p->trx_id,
                    'sender' => $p->sender,
                    'duplicates' => $this->duplicates($p, $webOrder),
                ]),
            ],
            'invoice' => $webOrder->invoice ? [
                'due' => (float) $webOrder->invoice->due_amount,
                'booked' => (bool) ($webOrder->invoice->stead_fast_id || $webOrder->invoice->pathao_consignment_id || $webOrder->invoice->carrybee_consignment_id || $webOrder->invoice->shipments()->exists()),
            ] : null,
            'cashAccounts' => CashAccount::orderBy('name')->get(['id', 'name']),
        ];

        return $api ? response()->json($data) : Inertia::render('web-orders/Show', $data);
    }

    public function proof(WebOrder $webOrder, WebPaymentProof $proof)
    {
        abort_unless($proof->web_order_id === $webOrder->id && Storage::disk('local')->exists($proof->path), 404);

        return Storage::disk('local')->response($proof->path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function approve(Request $request, WebOrder $webOrder, WebOrderApproval $approval)
    {
        $data = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:0'],
            'cash_account_id' => ['nullable', 'required_unless:amount,null,0', 'exists:cash_accounts,id'],
        ]);
        $invoice = $approval->approve($webOrder, (float) ($data['amount'] ?? 0), $data['cash_account_id'] ?? null);

        return $request->is('api/*')
            ? response()->json(['invoice_id' => $invoice->id])
            : redirect()->route('invoices.show', $invoice->id)->with('success', "{$webOrder->number} approved.");
    }

    public function reject(Request $request, WebOrder $webOrder, WebOrderApproval $approval)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $approval->reject($webOrder, $data['reason']);

        return $this->respond($request, "{$webOrder->number} rejected.");
    }

    public function approveBalance(Request $request, WebOrder $webOrder, WebPaymentProof $proof, WebOrderApproval $approval)
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0'], 'cash_account_id' => ['required', 'exists:cash_accounts,id']]);
        $approval->approveBalance($webOrder, $proof, (float) $data['amount'], (int) $data['cash_account_id']);

        return $this->respond($request, "{$webOrder->number} payment recorded.");
    }

    public function rejectBalance(Request $request, WebOrder $webOrder, WebPaymentProof $proof, WebOrderApproval $approval)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $approval->rejectBalance($webOrder, $proof, $data['reason']);

        return $this->respond($request, "{$webOrder->number} payment rejected.");
    }

    private function respond(Request $request, string $message)
    {
        return $request->is('api/*') ? response()->json(['message' => $message]) : back()->with('success', $message);
    }

    /** Where else this screenshot or transaction id has already been used. */
    private function duplicates(WebPaymentProof $proof, WebOrder $order): array
    {
        // Other proofs include this order's own: a deposit screenshot sent again as the balance must show up.
        $others = WebPaymentProof::whereKeyNot($proof->id)->where(fn ($q) => $q
            ->where('file_hash', $proof->file_hash)
            ->when($proof->trx_id, fn ($q) => $q->orWhere('trx_id', $proof->trx_id)));
        $orders = WebOrder::whereIn('id', $others->select('web_order_id'))->pluck('number');
        $payments = $proof->trx_id
            ? InvoicePayment::where('ref', $proof->trx_id)->when($order->invoice_id, fn ($q) => $q->where('invoice_id', '!=', $order->invoice_id))->pluck('invoice_id')->map(fn ($id) => "Invoice #$id")
            : collect();

        return $orders->concat($payments)->unique()->values()->all();
    }
}
