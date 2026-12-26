<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\InvoicePayment;
use App\Services\CustomerLedgerService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Money received from customers: against dues, or as an advance. */
class PaymentController extends Controller
{
    public function index(Request $request, CustomerLedgerService $ledger)
    {
        $customer = $request->integer('customer') ? Customer::find($request->integer('customer')) : null;

        $payments = InvoicePayment::with('invoice:id,invoice_id,name,customer_id', 'invoice.customer:id,name', 'customer:id,name', 'cashAccount:id,name')
            ->whereIn('type', ['payment', 'deposit', 'advance'])
            ->when($customer, fn ($q) => $q->where(fn ($w) => $w->where('customer_id', $customer->id)->orWhereHas('invoice', fn ($i) => $i->where('customer_id', $customer->id))))
            ->latest('id')->paginate(20)->withQueryString();

        return Inertia::render('payments/Index', [
            'payments' => $payments,
            'customers' => Customer::orderBy('name')->get(['id', 'name', 'phone']),
            'cashAccounts' => CashAccount::orderBy('name')->get(['id', 'name']),
            'selected' => $customer ? [
                'id' => $customer->id,
                'invoices' => $ledger->dueInvoices($customer)->get(['id', 'invoice_id', 'grand_total', 'paid_amount', 'due_amount']),
                'advance' => $ledger->availableAdvance($customer->id),
            ] : null,
        ]);
    }

    public function store(Request $request, CustomerLedgerService $ledger)
    {
        $d = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'in:cash,bkash,nagad,bank'],
            'cash_account_id' => ['required', 'exists:cash_accounts,id'],
            'ref' => ['nullable', 'string', 'max:255'],
        ]);
        [$allocations, $advance] = $ledger->collect(Customer::findOrFail($d['customer_id']), (float) $d['amount'], CashAccount::findOrFail($d['cash_account_id']), $d['method'], $d['ref'] ?? null);

        return $this->done($request, 'Payment recorded: '.count($allocations).' invoice(s)'.($advance > 0 ? ", {$advance} kept as advance." : '.'));
    }

    public function update(Request $request, InvoicePayment $payment, CustomerLedgerService $ledger)
    {
        $d = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'in:cash,bkash,nagad,bank,cod'],
            'cash_account_id' => ['nullable', 'exists:cash_accounts,id'],
        ]);
        $ledger->updatePayment($payment, (float) $d['amount'], $d['method'], isset($d['cash_account_id']) ? CashAccount::findOrFail($d['cash_account_id']) : null);

        return $this->done($request, 'Payment updated.');
    }

    public function applyAdvance(Request $request, CustomerLedgerService $ledger)
    {
        $d = $request->validate(['customer_id' => ['required', 'exists:customers,id'], 'invoice_id' => ['nullable', 'integer']]);
        $used = $ledger->applyAdvance(Customer::findOrFail($d['customer_id']), $d['invoice_id'] ?? null);

        return $this->done($request, "Used {$used} from advance.");
    }

    public function destroy(Request $request, InvoicePayment $payment, CustomerLedgerService $ledger)
    {
        $ledger->deletePayment($payment);

        return $this->done($request, 'Payment deleted.');
    }
}
