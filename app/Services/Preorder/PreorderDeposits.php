<?php

namespace App\Services\Preorder;

use App\Exceptions\IllegalFulfillmentTransition;
use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PreorderDemand;
use App\Services\CashLedgerService;
use App\Services\CustomerLedgerService;
use App\Services\Sales\InvoiceFulfillment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Day 64: money in against an open pre-order (web, mobile, and deposits moved over from a cancelled pre-order). */
class PreorderDeposits
{
    public function __construct(private CashLedgerService $cash, private CustomerLedgerService $customerLedger) {}

    /** Records a deposit payment. The first deposit starts the demand's place in the first-paid-first-served queue. */
    public function add(Invoice $invoice, float $amount, ?string $method = 'cash', ?int $cashAccountId = null, ?string $ref = null): InvoicePayment
    {
        return DB::transaction(function () use ($invoice, $amount, $method, $cashAccountId, $ref) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->sale_type !== 'preorder' || ! in_array($invoice->fulfillment_status, InvoiceFulfillment::PREORDER_STATES, true)) {
                throw new IllegalFulfillmentTransition("Invoice #{$invoice->id} is not an open pre-order.");
            }
            $amount = round($amount, 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
            }
            if ($amount > (float) $invoice->due_amount + 0.001) {
                throw ValidationException::withMessages(['amount' => "A deposit cannot exceed the balance due ({$invoice->due_amount})."]);
            }

            $payment = $invoice->payments()->create([
                'type' => 'deposit', 'amount' => $amount, 'cash_account_id' => $cashAccountId, 'method' => $method, 'ref' => $ref,
                'paid_at' => now(), 'user_id' => auth()->id(),
            ]);
            $cashAccountId && $this->cash->post(CashAccount::findOrFail($cashAccountId), CashLedgerEntry::SOURCE_SALE, $invoice->id, $amount);
            $invoice->customer_id && $this->customerLedger->postPayment($invoice, $payment);

            $paid = round((float) $invoice->paid_amount + $amount, 2);
            $due = max(0, round((float) $invoice->grand_total - $paid, 2));
            $invoice->forceFill(['paid_amount' => $paid, 'due_amount' => $due, 'payment_status' => $due <= 0 ? 'paid' : 'partial'])->save();
            PreorderDemand::where('invoice_id', $invoice->id)->whereNull('deposit_at')->update(['deposit_at' => now()]);
            $invoice->events()->create(['type' => 'preorder.deposit', 'user_id' => auth()->id(), 'payload' => ['amount' => $amount, 'method' => $method, 'ref' => $ref]]);

            return $payment;
        });
    }
}
