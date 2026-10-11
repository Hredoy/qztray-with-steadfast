<?php

namespace App\Services\Preorder;

use App\Exceptions\IllegalFulfillmentTransition;
use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Models\Invoice;
use App\Models\PreorderDemand;
use App\Services\CashLedgerService;
use App\Services\CustomerLedgerService;
use App\Services\Sales\InvoiceFulfillment;
use App\Support\Erp\PreorderSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Day 63: cancelling a pre-order. Staff decide what happens to the deposit: refund it from a cash account, keep it as
 * customer credit, or transfer it to another pre-order. The settings policy supplies the default; choosing something else
 * needs a reason, which is stored on the invoice event. Reservations are released through PreorderAllocator so the
 * stock flows on to the next customer in the queue.
 */
class PreorderCancellation
{
    public function __construct(private PreorderAllocator $allocator, private CashLedgerService $cash, private CustomerLedgerService $customerLedger) {}

    /** The settings default for this invoice. "Non-refundable after quotation accepted" turns a cash refund into customer credit. */
    public function defaultChoice(Invoice $invoice): string
    {
        $p = PreorderSettings::get();
        if ($p['refund_rule'] === 'refund' && $p['non_refundable_after_quotation']
            && PreorderDemand::where('invoice_id', $invoice->id)->whereIn('status', [PreorderDemand::ORDERED, PreorderDemand::PARTIAL, PreorderDemand::ALLOCATED])->exists()) {
            return 'credit';
        }

        return $p['refund_rule'];
    }

    public function cancel(Invoice $invoice, string $choice, string $reason = '', ?int $cashAccountId = null, ?int $targetInvoiceId = null): Invoice
    {
        if (! in_array($choice, PreorderSettings::REFUND_RULES, true)) {
            throw ValidationException::withMessages(['choice' => 'Unknown deposit choice.']);
        }

        return DB::transaction(function () use ($invoice, $choice, $reason, $cashAccountId, $targetInvoiceId) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->sale_type !== 'preorder' || ! in_array($invoice->fulfillment_status, InvoiceFulfillment::PREORDER_STATES, true)) {
                throw new IllegalFulfillmentTransition("Invoice #{$invoice->id} is not an open pre-order.");
            }
            $held = max(0, round((float) $invoice->paid_amount, 2));
            $default = $this->defaultChoice($invoice);
            $overridden = $choice !== $default;
            if ($overridden && trim($reason) === '') {
                throw ValidationException::withMessages(['reason' => "A reason is required when the choice differs from the policy default ({$default})."]);
            }
            $account = $target = null;
            if ($held > 0) {
                [$account, $target] = $this->resolveDestination($invoice, $choice, $cashAccountId, $targetInvoiceId);
            }

            foreach (PreorderDemand::where('invoice_id', $invoice->id)->get() as $d) {
                $this->allocator->cancel($d);
            }

            $customer = $invoice->customer;
            $posted = $customer && CustomerLedgerEntry::where(['customer_id' => $customer->id, 'type' => 'sale', 'ref_type' => 'invoice', 'ref_id' => $invoice->id])->exists();
            $posted && $this->customerLedger->postReturn($customer, (float) $invoice->grand_total, 'preorder_cancel', $invoice->id, $invoice->invoice_id.' cancelled');

            $held > 0 && $this->payOut($invoice, $customer, $posted, $choice, $held, $account, $target);

            $from = $invoice->fulfillment_status;
            $invoice->forceFill(['fulfillment_status' => InvoiceFulfillment::CANCELLED, 'stock_state' => 'none', 'paid_amount' => 0, 'due_amount' => 0, 'payment_status' => 'unpaid'])->save();
            $invoice->events()->create([
                'type' => 'preorder.cancel', 'from_state' => $from, 'to_state' => InvoiceFulfillment::CANCELLED, 'user_id' => auth()->id(),
                'payload' => ['choice' => $choice, 'default' => $default, 'overridden' => $overridden, 'amount' => $held, 'reason' => $reason ?: null, 'target_invoice_id' => $target?->id],
            ]);

            return $invoice;
        });
    }

    /**
     * Supplier could not deliver: cancel the demand lines (stock passes down the queue) and report the invoices that no longer
     * have any live line, so staff can ask each customer what to do with the deposit.
     *
     * @param  int[]  $demandIds
     * @return int[] invoice ids that now need a refund decision
     */
    public function supplierFailed(array $demandIds): array
    {
        return DB::transaction(function () use ($demandIds) {
            $demands = PreorderDemand::whereIn('id', $demandIds)->get();
            foreach ($demands as $d) {
                $this->allocator->cancel($d);
            }
            $needDecision = [];
            foreach ($demands->pluck('invoice_id')->unique() as $invoiceId) {
                $invoice = Invoice::find($invoiceId);
                $live = PreorderDemand::where('invoice_id', $invoiceId)->where('status', '!=', PreorderDemand::CANCELLED)->exists();
                $invoice?->events()->create(['type' => 'preorder.supplier_failed', 'user_id' => auth()->id(), 'payload' => ['demand_ids' => $demands->where('invoice_id', $invoiceId)->pluck('id')->all(), 'all_lines_cancelled' => ! $live]]);
                if (! $live && $invoice && in_array($invoice->fulfillment_status, InvoiceFulfillment::PREORDER_STATES, true)) {
                    $needDecision[] = $invoiceId;
                }
            }

            return $needDecision;
        });
    }

    /** @return array{0: ?CashAccount, 1: ?Invoice} */
    private function resolveDestination(Invoice $invoice, string $choice, ?int $cashAccountId, ?int $targetInvoiceId): array
    {
        if ($choice === 'refund') {
            $account = $cashAccountId ? CashAccount::find($cashAccountId) : null;
            $account || throw ValidationException::withMessages(['cash_account_id' => 'Choose the cash account the refund is paid from.']);

            return [$account, null];
        }
        if ($choice === 'credit') {
            $invoice->customer_id || throw ValidationException::withMessages(['choice' => 'This pre-order has no customer to credit.']);

            return [null, null];
        }
        $target = $targetInvoiceId ? Invoice::whereKey($targetInvoiceId)->lockForUpdate()->first() : null;
        if (! $target || $target->id === $invoice->id || $target->sale_type !== 'preorder' || ! in_array($target->fulfillment_status, InvoiceFulfillment::PREORDER_STATES, true)) {
            throw ValidationException::withMessages(['target_invoice_id' => 'Choose another open pre-order to receive the deposit.']);
        }
        if ($invoice->customer_id !== $target->customer_id) {
            throw ValidationException::withMessages(['target_invoice_id' => 'The deposit can only move to a pre-order of the same customer.']);
        }

        return [null, $target];
    }

    private function payOut(Invoice $invoice, ?Customer $customer, bool $posted, string $choice, float $held, ?CashAccount $account, ?Invoice $target): void
    {
        $invoice->payments()->create([
            'type' => 'refund', 'amount' => $held, 'cash_account_id' => $account?->id, 'ref' => $target?->invoice_id ?? $invoice->invoice_id,
            'method' => match ($choice) { 'refund' => 'cash', 'credit' => 'credit', default => 'transfer' }, 'paid_at' => now(), 'user_id' => auth()->id(),
        ]);

        if ($choice === 'refund') {
            $this->cash->post($account, CashLedgerEntry::SOURCE_PREORDER_REFUND, $invoice->id, -$held);
            $posted && $this->customerLedger->post($customer, 'adjustment', $held, 0, 'preorder_cancel', $invoice->id, $invoice->invoice_id.' deposit refunded');
        } elseif ($choice === 'credit') {
            Customer::whereKey($invoice->customer_id)->increment('credit_balance', $held);
        } else {
            $posted && $this->customerLedger->post($customer, 'adjustment', $held, 0, 'preorder_cancel', $invoice->id, $invoice->invoice_id.' deposit moved to '.$target->invoice_id);
            $this->addDeposit($target, $held, $invoice);
        }
    }

    /** The moved money becomes a deposit on the target; its demand queue position starts now if it had no deposit yet. */
    private function addDeposit(Invoice $target, float $amount, Invoice $from): void
    {
        $payment = $target->payments()->create(['type' => 'deposit', 'amount' => $amount, 'method' => 'transfer', 'ref' => $from->invoice_id, 'paid_at' => now(), 'user_id' => auth()->id()]);
        $paid = round((float) $target->paid_amount + $amount, 2);
        $due = max(0, round((float) $target->grand_total - $paid, 2));
        $target->forceFill(['paid_amount' => $paid, 'due_amount' => $due, 'payment_status' => $due <= 0 ? 'paid' : 'partial'])->save();
        PreorderDemand::where('invoice_id', $target->id)->whereNull('deposit_at')->update(['deposit_at' => now()]);
        $target->customer_id && $this->customerLedger->postPayment($target, $payment);
        $target->events()->create(['type' => 'preorder.deposit_transfer_in', 'user_id' => auth()->id(), 'payload' => ['from_invoice_id' => $from->id, 'amount' => $amount]]);
    }
}
