<?php

namespace App\Http\Controllers\API\Mobile;

use App\Exceptions\IllegalFulfillmentTransition;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\Preorder\PreorderDeposits;
use App\Services\Preorder\PreorderStats;
use App\Services\Sales\InvoiceFulfillment;
use App\Support\Erp\PreorderSettings;
use App\Support\MobileData;
use Illuminate\Http\Request;

/** Day 64: staff mobile surface for pre-orders. Creating one goes through POST /invoices (sale_type=preorder); this adds the status list and deposits. */
class PreorderApiController extends Controller
{
    public function index(Request $request, PreorderStats $stats)
    {
        $rows = Invoice::where('sale_type', 'preorder')
            ->when($request->query('status'), fn ($q, $s) => $q->where('fulfillment_status', $s))
            ->when(! $request->query('status') && ! $request->boolean('all'), fn ($q) => $q->whereIn('fulfillment_status', InvoiceFulfillment::PREORDER_STATES))
            ->latest('id')->limit(100)->get();

        return response()->json([
            'enabled' => PreorderSettings::enabled(),
            'deposit_min_percent' => PreorderSettings::get()['deposit_min_percent'],
            'summary' => $stats->summary(),
            'data' => $rows->map(fn (Invoice $i) => MobileData::invoice($i))->values(),
        ]);
    }

    public function deposit(Request $request, Invoice $invoice, PreorderDeposits $deposits)
    {
        $d = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'method' => ['nullable', 'in:cash,bkash,nagad,bank'],
            'cash_account_id' => ['nullable', 'exists:cash_accounts,id'],
        ]);

        try {
            $deposits->add($invoice, (float) $d['amount'], $d['method'] ?? 'cash', $d['cash_account_id'] ?? null);
        } catch (IllegalFulfillmentTransition $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => MobileData::invoice($invoice->fresh())]);
    }
}
