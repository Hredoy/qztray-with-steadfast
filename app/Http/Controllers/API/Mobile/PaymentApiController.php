<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Services\CustomerLedgerService;
use App\Services\Sales\InvoiceFulfillment;
use Illuminate\Http\Request;

/** What the app's payment screen shows. Writes go to the same controllers the web uses. */
class PaymentApiController extends Controller
{
    private const EDITABLE = [null, 'cash', 'bkash', 'nagad', 'bank', 'cod'];

    public function index(Request $request, CustomerLedgerService $ledger)
    {
        $invoice = $request->integer('invoice_id') ? Invoice::findOrFail($request->integer('invoice_id')) : null;
        $customerId = $invoice ? $invoice->customer_id : $request->integer('customer_id');
        $customer = $customerId ? Customer::find($customerId) : null;
        $finance = (bool) $request->user()?->can('finance.manage');

        $payments = InvoicePayment::with('invoice:id,invoice_id,name,customer_id', 'invoice.customer:id,name', 'customer:id,name')
            ->whereIn('type', ['payment', 'deposit', 'advance'])
            ->when($invoice, fn ($q) => $q->where('invoice_id', $invoice->id))
            ->when(! $invoice && $customer, fn ($q) => $q->where(fn ($w) => $w->where('customer_id', $customer->id)->orWhereHas('invoice', fn ($i) => $i->where('customer_id', $customer->id))))
            ->latest('id')->limit(30)->get();

        // Open pre-orders take money through their deposit button.
        $dues = match (true) {
            $invoice !== null => Invoice::owing()->whereKey($invoice->id)->whereNotIn('fulfillment_status', InvoiceFulfillment::PREORDER_STATES)->get(),
            $customer !== null => $ledger->dueInvoices($customer)->get(),
            default => collect(),
        };

        return response()->json([
            'payments' => $payments->map(function (InvoicePayment $p) use ($finance) {
                $editable = $p->type !== 'deposit' && in_array($p->method, self::EDITABLE, true);

                return [
                    'id' => $p->id, 'type' => $p->type, 'amount' => (float) $p->amount, 'method' => $p->method,
                    'cash_account_id' => $p->cash_account_id, 'date' => ($p->paid_at ?? $p->created_at)?->toIso8601String(),
                    'invoice_number' => $p->invoice?->invoice_id,
                    'customer' => $p->customer?->name ?? $p->invoice?->customer?->name ?? $p->invoice?->name,
                    'can_edit' => $editable, 'can_delete' => $finance && ($editable || $p->method === 'advance'),
                ];
            })->values(),
            'dues' => $dues->map(fn (Invoice $i) => ['id' => $i->id, 'invoice_id' => $i->invoice_id, 'due' => (float) $i->due_amount])->values(),
            'customer_id' => $customer?->id,
            'advance' => $customer ? $ledger->availableAdvance($customer->id) : 0,
            'cash_accounts' => CashAccount::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
