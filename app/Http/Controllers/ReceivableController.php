<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\CustomerLedgerService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ReceivableController extends Controller
{
    private const BUCKETS = ['current', 'd30', 'd60', 'd90'];

    /** Customers with open invoice dues, ageing by invoice date (0-30, 31-60, 61-90, 90+ days). */
    public function index(Request $request)
    {
        $q = $request->string('q')->toString();
        $now = now()->startOfDay();
        $rows = [];

        $invoices = Invoice::with('customer.group')->whereNotNull('customer_id')->where('due_amount', '>', 0)->where('stock_state', '!=', 'legacy')
            ->whereNotIn('fulfillment_status', ['cancelled', 'returned'])
            ->whereHas('customer', fn ($c) => $c->when($q, fn ($c) => $c->where(fn ($s) => $s->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))))
            ->orderBy('id')->get();

        foreach ($invoices as $i) {
            $age = (int) $i->created_at->startOfDay()->diffInDays($now);
            $b = self::BUCKETS[min(3, intdiv(max(0, $age - 1), 30))];
            $r = &$rows[$i->customer_id];
            $r ??= ['id' => $i->customer_id, 'name' => $i->customer->name, 'phone' => $i->customer->phone, 'limit' => (float) ($i->customer->group?->credit_limit ?? 0),
                'due' => 0.0, 'current' => 0.0, 'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0];
            $r['due'] = round($r['due'] + (float) $i->due_amount, 2);
            $r[$b] = round($r[$b] + (float) $i->due_amount, 2);
            unset($r);
        }
        $rows = collect($rows)->sortByDesc('due')->values();
        $last = app(\App\Services\Customers\DueReminders::class)->lastReminded($rows->pluck('id')->all());
        $rows = $rows->map(fn ($r) => $r + ['last_reminded' => $last[$r['id']] ?? null]);

        return Inertia::render('receivables/Index', [
            'rows' => $rows,
            'totals' => ['due' => round($rows->sum('due'), 2)] + collect(self::BUCKETS)->mapWithKeys(fn ($b) => [$b => round($rows->sum($b), 2)])->all(),
            'filters' => ['q' => $q],
            'template' => \App\Services\Customers\DueReminders::template(),
        ]);
    }

    /** Day 72: records a WhatsApp reminder for this customer's open dues and returns the wa.me link to open. */
    /** "Add payment" on the invoice page. */
    public function payInvoice(Request $request, \App\Models\Invoice $invoice, \App\Services\CustomerLedgerService $ledger)
    {
        $d = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'method' => ['required', 'in:cash,bkash,nagad,bank'],
            'cash_account_id' => ['required', 'exists:cash_accounts,id'],
        ]);
        $ledger->payInvoice($invoice, (float) $d['amount'], \App\Models\CashAccount::findOrFail($d['cash_account_id']), $d['method']);

        return back()->with('success', 'Payment recorded.');
    }

    public function updatePayment(Request $request, \App\Models\Invoice $invoice, \App\Models\InvoicePayment $payment, \App\Services\CustomerLedgerService $ledger)
    {
        abort_unless($payment->invoice_id === $invoice->id, 404);
        $d = $request->validate([
            'amount' => ['required', 'numeric', 'min:0'],
            'method' => ['required', 'in:cash,bkash,nagad,bank,cod'],
            'cash_account_id' => ['nullable', 'exists:cash_accounts,id'],
        ]);
        $ledger->updatePayment($payment, (float) $d['amount'], $d['method'], isset($d['cash_account_id']) ? \App\Models\CashAccount::findOrFail($d['cash_account_id']) : null);

        return back()->with('success', 'Payment updated.');
    }

    public function remind(Request $request, Customer $customer, \App\Services\Customers\DueReminders $reminders)
    {
        $sent = $reminders->send($customer, $request->user()?->id);
        abort_if($sent === null, 422, 'This customer has nothing due.');

        return response()->json($sent);
    }

    public function saveTemplate(Request $request)
    {
        $d = $request->validate(['template' => ['required', 'string', 'max:1000']]);
        \App\Services\Customers\DueReminders::saveTemplate($d['template']);

        return back()->with('success', 'Reminder message saved.');
    }

    public function collect(Request $request, Customer $customer, CustomerLedgerService $ledger)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'cash_account_id' => ['required', 'exists:cash_accounts,id'],
            'method' => ['nullable', 'in:cash,bkash,nagad,bank'],
            'ref' => ['nullable', 'string', 'max:255'],
        ]);

        [$allocs, $credit] = $ledger->collect($customer, (float) $data['amount'], CashAccount::findOrFail($data['cash_account_id']), $data['method'] ?? null, $data['ref'] ?? null);

        return back()->with('success', 'Payment collected: '.count($allocs).' invoice(s) settled'.($credit > 0 ? ", {$credit} kept as customer credit." : '.'));
    }

    public function statement(Request $request, Customer $customer, CustomerLedgerService $ledger)
    {
        $range = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return Inertia::render('receivables/Statement', [
            'customer' => $customer->only('id', 'name', 'phone'),
            'statement' => $ledger->statement($customer, $range['from'] ?? null, $range['to'] ?? null),
        ]);
    }

    public function statementPdf(Request $request, Customer $customer, CustomerLedgerService $ledger)
    {
        $range = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return Pdf::loadView('prints.pdf.customer-statement', ['customer' => $customer, 's' => $ledger->statement($customer, $range['from'] ?? null, $range['to'] ?? null)])
            ->setPaper('a4')->setOptions(['defaultFont' => 'DejaVu Sans'])->download('statement-customer-'.$customer->id.'.pdf');
    }
}
