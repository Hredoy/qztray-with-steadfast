<?php

namespace App\Http\Controllers;

use App\Exceptions\IllegalFulfillmentTransition;
use App\Models\Invoice;
use App\Services\Preorder\PreorderCancellation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PreorderCancelController extends Controller
{
    public function cancel(Request $request, Invoice $invoice, PreorderCancellation $cancellation)
    {
        $d = $request->validate([
            'choice' => ['required', Rule::in(['refund', 'credit', 'transfer'])],
            'reason' => ['nullable', 'string', 'max:500'],
            'cash_account_id' => ['nullable', 'exists:cash_accounts,id'],
            'target_invoice_id' => ['nullable', 'exists:invoices,id'],
        ]);

        try {
            $cancellation->cancel($invoice, $d['choice'], $d['reason'] ?? '', $d['cash_account_id'] ?? null, $d['target_invoice_id'] ?? null);
        } catch (IllegalFulfillmentTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pre-order cancelled.');
    }

    /** Web "Add deposit" on an open pre-order. */
    public function deposit(Request $request, Invoice $invoice, \App\Services\Preorder\PreorderDeposits $deposits)
    {
        $d = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'method' => ['required', 'in:cash,bkash,nagad,bank'],
            'cash_account_id' => ['nullable', 'exists:cash_accounts,id'],
        ]);

        try {
            $deposits->add($invoice, (float) $d['amount'], $d['method'], $d['cash_account_id'] ?? null);
        } catch (IllegalFulfillmentTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Deposit recorded.');
    }

    public function supplierFailed(Request $request, PreorderCancellation $cancellation)
    {
        $d = $request->validate(['demand_ids' => ['required', 'array', 'min:1'], 'demand_ids.*' => ['integer', 'exists:preorder_demands,id']]);
        $invoices = $cancellation->supplierFailed($d['demand_ids']);

        return back()->with('success', count($invoices)
            ? 'Supplier failed. '.count($invoices).' pre-order(s) now need a deposit decision: '.Invoice::whereIn('id', $invoices)->pluck('invoice_id')->implode(', ')
            : 'Supplier failed. Demand cancelled.');
    }
}
