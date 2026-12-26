<?php

namespace App\Services;

use App\Models\InvoiceEvent;
use App\Models\BusinessSetting;
use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Services\Sales\InvoiceFulfillment;

/**
 * Day 54: the one writer of customer_ledger. balance = debits - credits (positive = customer owes us, negative = customer credit).
 * Hooks: postSale/postPayment (SaleCreator, collect), postReturn (called by the sale-returns flow).
 */
class CustomerLedgerService
{
    public const MODE_KEY = 'customer.credit_limit_mode'; // off|warn|block

    public function __construct(private CashLedgerService $cash) {}

    public function post(Customer $customer, string $type, float $debit, float $credit, ?string $refType = null, ?int $refId = null, ?string $note = null, $at = null): CustomerLedgerEntry
    {
        return DB::transaction(function () use ($customer, $type, $debit, $credit, $refType, $refId, $note, $at) {
            Customer::lockForUpdate()->findOrFail($customer->id); // serialises balance_after per customer
            $balance = round($this->balance($customer) + $debit - $credit, 2);

            return CustomerLedgerEntry::create([
                'customer_id' => $customer->id, 'type' => $type, 'ref_type' => $refType, 'ref_id' => $refId,
                'debit' => $debit, 'credit' => $credit, 'balance_after' => $balance, 'note' => $note,
                'user_id' => auth()->id(), 'created_at' => $at ?? now(),
            ]);
        });
    }

    public function balance(Customer $customer): float
    {
        return round((float) CustomerLedgerEntry::where('customer_id', $customer->id)->sum(DB::raw('debit - credit')), 2);
    }

    public function postSale(Invoice $invoice, $at = null): ?CustomerLedgerEntry
    {
        return $invoice->customer_id && (float) $invoice->grand_total > 0
            ? $this->post($invoice->customer, 'sale', (float) $invoice->grand_total, 0, 'invoice', $invoice->id, $invoice->invoice_id, $at ?? $invoice->created_at)
            : null;
    }

    public function postPayment(Invoice $invoice, InvoicePayment $payment, ?float $amount = null): ?CustomerLedgerEntry
    {
        return $invoice->customer_id
            ? $this->post($invoice->customer, 'payment', 0, $amount ?? (float) $payment->amount, 'invoice_payment', $payment->id, $invoice->invoice_id, $payment->paid_at)
            : null;
    }

    /** Hook for the sale-returns flow: reduces what the customer owes. */
    public function postReturn(Customer $customer, float $amount, string $refType, int $refId, ?string $note = null): CustomerLedgerEntry
    {
        return $this->post($customer, 'return', 0, $amount, $refType, $refId, $note);
    }

    public static function creditLimitMode(): string
    {
        $m = BusinessSetting::firstWhere('key', self::MODE_KEY)?->value;

        return in_array($m, ['warn', 'block'], true) ? $m : 'off';
    }

    /** Message when `$newDue` on top of the current balance would pass the customer's group credit limit (null/0 limit = unlimited). */
    public function creditLimitBreach(Customer $customer, float $newDue): ?string
    {
        $limit = (float) ($customer->group?->credit_limit ?? 0);
        if ($limit <= 0 || $newDue <= 0) {
            return null;
        }
        $projected = round($this->balance($customer) + $newDue, 2);

        return $projected > $limit ? "Credit limit exceeded for {$customer->name}: balance would be {$projected} (limit {$limit})." : null;
    }

    /** Open invoices, oldest first. Legacy invoices are excluded: their COD collection is unknown (see erp:backfill-customer-ledger). */
    public function dueInvoices(Customer $customer): Builder
    {
        return Invoice::where('customer_id', $customer->id)->where('due_amount', '>', 0)->where('stock_state', '!=', 'legacy')
            ->whereNotIn('fulfillment_status', ['cancelled', 'returned'])->orderBy('id');
    }

    /** Allocates oldest-first; any surplus is kept as customer credit (negative balance). Returns [allocations, overpayment]. */
    public function collect(Customer $customer, float $amount, CashAccount $account, ?string $method = null, ?string $ref = null): array
    {
        return DB::transaction(function () use ($customer, $amount, $account, $method, $ref) {
            $this->cash->post($account, CashLedgerEntry::SOURCE_CUSTOMER_PAYMENT, $customer->id, $amount);
            $remaining = round($amount, 2);
            $allocations = [];

            foreach ($this->dueInvoices($customer)->lockForUpdate()->get() as $invoice) {
                if ($remaining <= 0) {
                    break;
                }
                $take = min($remaining, (float) $invoice->due_amount);
                $this->applyPayment($invoice, $take, $account, $method, $ref);
                $allocations[$invoice->id] = $take;
                $remaining = round($remaining - $take, 2);
            }

            if ($remaining > 0) {
                $advance = InvoicePayment::create(['customer_id' => $customer->id, 'type' => 'advance', 'amount' => $remaining,
                    'cash_account_id' => $account->id, 'method' => $method, 'ref' => $ref, 'paid_at' => now(), 'user_id' => auth()->id()]);
                $this->post($customer, 'payment', 0, $remaining, 'invoice_payment', $advance->id, 'Advance');
            }

            return [$allocations, $remaining];
        });
    }

    /** A payment against one chosen invoice. Also works with no saved customer (cash ledger only). */
    public function payInvoice(Invoice $invoice, float $amount, CashAccount $account, string $method): void
    {
        DB::transaction(function () use ($invoice, $amount, $account, $method) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $amount = round($amount, 2);
            // Open pre-orders take money through their deposit flow.
            if ($invoice->stock_state === 'legacy' || in_array($invoice->fulfillment_status, ['cancelled', 'returned', ...InvoiceFulfillment::PREORDER_STATES], true)) {
                throw ValidationException::withMessages(['amount' => 'This invoice cannot take a payment.']);
            }
            if ($amount <= 0 || $amount > (float) $invoice->due_amount + 0.001) {
                throw ValidationException::withMessages(['amount' => "Enter an amount up to the balance due ({$invoice->due_amount})."]);
            }
            $this->cash->post($account, CashLedgerEntry::SOURCE_SALE, $invoice->id, $amount);
            $this->applyPayment($invoice, $amount, $account, $method);
        });
    }

    /** Correct a recorded payment: only the difference moves cash, the invoice and the customer ledger. */
    public function updatePayment(InvoicePayment $payment, float $amount, ?string $method, ?CashAccount $account): void
    {
        if (! $payment->invoice_id) {
            $this->updateAdvance($payment, $amount, $method, $account);

            return;
        }
        DB::transaction(function () use ($payment, $amount, $method, $account) {
            $invoice = Invoice::whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
            $payment = InvoicePayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $amount = round($amount, 2);
            $old = round((float) $payment->amount, 2);
            $delta = round($amount - $old, 2);

            // A return recomputes the balance itself, so payments are frozen after one.
            if ($payment->type !== 'payment' || ! in_array($payment->method, [null, 'cash', 'bkash', 'nagad', 'bank', 'cod'], true)
                || \App\Models\SaleReturn::where('invoice_id', $invoice->id)->exists() || $invoice->stock_state === 'legacy' || in_array($invoice->fulfillment_status, ['cancelled', 'returned'], true)) {
                throw ValidationException::withMessages(['amount' => 'This payment cannot be edited.']);
            }
            if ($amount < 0 || $delta > (float) $invoice->due_amount + 0.001) {
                throw ValidationException::withMessages(['amount' => 'The amount cannot exceed '.round($old + (float) $invoice->due_amount, 2).'.']);
            }

            if ($delta != 0.0 || (int) $payment->cash_account_id !== (int) $account?->id) {
                $payment->cash_account_id && $this->cash->post(CashAccount::findOrFail($payment->cash_account_id), CashLedgerEntry::SOURCE_SALE, $invoice->id, -$old);
                $account && $amount > 0 && $this->cash->post($account, CashLedgerEntry::SOURCE_SALE, $invoice->id, $amount);
            }
            if ($delta != 0.0 && $invoice->customer_id && CustomerLedgerEntry::where(['ref_type' => 'invoice_payment', 'ref_id' => $payment->id])->exists()) {
                $this->post($invoice->customer, 'payment', max(-$delta, 0), max($delta, 0), 'invoice_payment', $payment->id, $invoice->invoice_id.' payment edited');
            }

            $was = [$payment->method, $payment->cash_account_id];
            $payment->update(['amount' => $amount, 'method' => $method, 'cash_account_id' => $account?->id]);
            $paid = round((float) $invoice->paid_amount + $delta, 2);
            $due = round((float) $invoice->due_amount - $delta, 2);
            $invoice->forceFill(['paid_amount' => $paid, 'due_amount' => $due, 'payment_status' => $due <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid')])->save();
            InvoiceEvent::create(['invoice_id' => $invoice->id, 'type' => 'payment.edited', 'payload' => ['payment_id' => $payment->id, 'from' => $old, 'to' => $amount, 'was' => $was, 'now' => [$method, $account?->id]], 'user_id' => auth()->id(), 'created_at' => now()]);
        });
    }

    /** Reverses the money (cash, invoice, ledger) and removes the row; the ledgers keep the trail. */
    public function deletePayment(InvoicePayment $payment): void
    {
        if ($payment->method === 'advance') {
            $this->returnToAdvance($payment);

            return;
        }
        DB::transaction(function () use ($payment) {
            $this->updatePayment($payment, 0, $payment->method, $payment->cashAccount);
            $payment->delete();
        });
    }

    public function availableAdvance(int $customerId): float
    {
        return round((float) InvoicePayment::where(['type' => 'advance', 'customer_id' => $customerId])->sum('amount'), 2);
    }

    /**
     * Moves advance money onto due invoices, oldest first. The money was already received and credited, so neither cash nor the
     * customer ledger moves. The payment keeps the advance's cash account, with its method in `ref`, so it can be moved back.
     * Returns the amount used.
     */
    public function applyAdvance(Customer $customer, ?int $invoiceId = null): float
    {
        return DB::transaction(function () use ($customer, $invoiceId) {
            $advances = InvoicePayment::where(['type' => 'advance', 'customer_id' => $customer->id])->orderBy('id')->lockForUpdate()->get();
            $invoices = $this->dueInvoices($customer)->whereNotIn('fulfillment_status', InvoiceFulfillment::PREORDER_STATES)
                ->when($invoiceId, fn ($q) => $q->whereKey($invoiceId))->lockForUpdate()->get();
            $used = 0.0;

            foreach ($invoices as $invoice) {
                foreach ($advances as $advance) {
                    $take = round(min((float) $advance->amount, (float) $invoice->due_amount), 2);
                    if ($take <= 0) {
                        continue;
                    }
                    $invoice->payments()->create(['type' => 'payment', 'amount' => $take, 'cash_account_id' => $advance->cash_account_id,
                        'method' => 'advance', 'ref' => $advance->method, 'paid_at' => now(), 'user_id' => auth()->id()]);
                    $this->moveBalance($invoice, $take);
                    $advance->amount = round((float) $advance->amount - $take, 2);
                    $used = round($used + $take, 2);
                }
            }
            $advances->each(fn ($a) => (float) $a->amount > 0 ? $a->save() : $a->delete());

            if ($used <= 0) {
                throw ValidationException::withMessages(['amount' => 'There is no advance or no due invoice to use it on.']);
            }

            return $used;
        });
    }

    /** Removing a payment made from advance gives the money back to the advance. */
    private function returnToAdvance(InvoicePayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment = InvoicePayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $invoice = Invoice::whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
            if (in_array($invoice->fulfillment_status, ['cancelled', 'returned'], true) || \App\Models\SaleReturn::where('invoice_id', $invoice->id)->exists()) {
                throw ValidationException::withMessages(['amount' => 'This payment cannot be removed.']);
            }
            $this->moveBalance($invoice, -(float) $payment->amount);
            InvoiceEvent::create(['invoice_id' => $invoice->id, 'type' => 'payment.removed', 'payload' => ['payment_id' => $payment->id, 'amount' => (float) $payment->amount], 'user_id' => auth()->id(), 'created_at' => now()]);
            $payment->update(['invoice_id' => null, 'customer_id' => $invoice->customer_id, 'type' => 'advance', 'method' => $payment->ref, 'ref' => null]);
        });
    }

    private function moveBalance(Invoice $invoice, float $delta): void
    {
        $paid = round((float) $invoice->paid_amount + $delta, 2);
        $due = round((float) $invoice->due_amount - $delta, 2);
        $invoice->forceFill(['paid_amount' => $paid, 'due_amount' => $due, 'payment_status' => $due <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid')])->save();
    }

    private function updateAdvance(InvoicePayment $payment, float $amount, ?string $method, ?CashAccount $account): void
    {
        DB::transaction(function () use ($payment, $amount, $method, $account) {
            $payment = InvoicePayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $amount = round($amount, 2);
            $old = round((float) $payment->amount, 2);
            if ($payment->type !== 'advance' || $amount < 0) {
                throw ValidationException::withMessages(['amount' => 'This payment cannot be edited.']);
            }
            $customer = Customer::findOrFail($payment->customer_id);
            if ($amount !== $old || (int) $payment->cash_account_id !== (int) $account?->id) {
                $payment->cash_account_id && $this->cash->post(CashAccount::findOrFail($payment->cash_account_id), CashLedgerEntry::SOURCE_CUSTOMER_PAYMENT, $customer->id, -$old);
                $account && $amount > 0 && $this->cash->post($account, CashLedgerEntry::SOURCE_CUSTOMER_PAYMENT, $customer->id, $amount);
            }
            $delta = round($amount - $old, 2);
            $delta != 0.0 && $this->post($customer, 'payment', max(-$delta, 0), max($delta, 0), 'invoice_payment', $payment->id, 'Advance edited');
            $payment->update(['amount' => $amount, 'method' => $method, 'cash_account_id' => $account?->id]);
        });
    }

    private function applyPayment(Invoice $invoice, float $amount, CashAccount $account, ?string $method, ?string $ref = null): void
    {
        $payment = $invoice->payments()->create(['type' => 'payment', 'amount' => $amount, 'cash_account_id' => $account->id,
            'method' => $method, 'ref' => $ref, 'paid_at' => now(), 'user_id' => auth()->id()]);
        $due = round((float) $invoice->due_amount - $amount, 2);
        $invoice->forceFill(['paid_amount' => round((float) $invoice->paid_amount + $amount, 2), 'due_amount' => $due,
            'payment_status' => $due <= 0 ? 'paid' : 'partial'])->save();
        $this->postPayment($invoice, $payment);
    }

    /** @return array{opening: float, rows: array, closing: float, from: ?string, to: ?string} */
    public function statement(Customer $customer, ?string $from = null, ?string $to = null): array
    {
        $opening = 0.0;
        $rows = [];
        foreach (CustomerLedgerEntry::where('customer_id', $customer->id)->orderBy('id')->get() as $e) {
            $date = $e->created_at->toDateString();
            if ($from && $date < $from) {
                $opening = (float) $e->balance_after;

                continue;
            }
            if ($to && $date > $to) {
                continue;
            }
            $rows[] = ['date' => $date, 'type' => $e->type, 'ref' => (string) $e->note, 'debit' => (float) $e->debit, 'credit' => (float) $e->credit, 'balance' => (float) $e->balance_after];
        }

        return ['opening' => $opening, 'rows' => $rows, 'closing' => $rows ? end($rows)['balance'] : $opening, 'from' => $from, 'to' => $to];
    }
}
