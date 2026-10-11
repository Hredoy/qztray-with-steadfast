<?php

namespace App\Services\Sales;

use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CashLedgerService;
use App\Services\CustomerLedgerService;
use App\Services\IdGenerateService;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Day 51: partial/full returns of shipped or delivered invoices, with restock or damaged stock,
 * refund (cash account | customer credit | none) and exchange (return + new sale in one transaction).
 * Invoice math: net = grand_total - returned value; due = max(0, net - paid); refunds can only pay back what was overpaid.
 */
class SaleReturnService
{
    public function __construct(
        private InventoryService $inventory,
        private CashLedgerService $ledger,
        private IdGenerateService $ids,
        private InvoiceFulfillment $fulfillment,
        private SaleCreator $sales,
        private CustomerLedgerService $customerLedger,
    ) {}

    /** Units of this invoice line still returnable (sold - already returned, restocked or damaged). */
    public function returnable(InvoiceItem $item): int
    {
        return max(0, (int) $item->qty - (int) SaleReturnItem::where('invoice_item_id', $item->id)->sum('qty'));
    }

    /** Legacy invoices (no line items / stock_state legacy) can only be refunded, never restocked. */
    public function isRefundOnly(Invoice $invoice): bool
    {
        return $invoice->stock_state === 'legacy' || ! $invoice->items()->exists();
    }

    /**
     * @param  array<int,array{qty:int,condition?:string}>  $lines  invoice_item id => qty + condition (restock|damaged); ignored for refund-only invoices
     * @param  ?float  $amount  refund-only invoices: the value being returned
     * @param  string  $method  cash_account|customer_credit|none|exchange
     * @param  ?float  $refund  null = refund the whole overpaid amount
     */
    public function create(Invoice $invoice, array $lines, string $reason = '', string $method = 'none', ?float $refund = null, ?int $cashAccountId = null, ?float $amount = null, ?User $user = null): SaleReturn
    {
        if (! in_array($method, ['cash_account', 'customer_credit', 'none', 'exchange'], true)) {
            throw ValidationException::withMessages(['refund_method' => 'Unknown refund method.']);
        }

        return DB::transaction(function () use ($invoice, $lines, $reason, $method, $refund, $cashAccountId, $amount, $user) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! in_array($this->fulfillment->current($invoice), [InvoiceFulfillment::SHIPPED, InvoiceFulfillment::DELIVERED], true)) {
                throw ValidationException::withMessages(['invoice' => 'Only shipped or delivered invoices can be returned.']);
            }
            $refundOnly = $this->isRefundOnly($invoice);
            $before = (float) SaleReturn::where('invoice_id', $invoice->id)->sum('total');

            $return = SaleReturn::create([
                'number' => $this->ids->generateNextSaleReturnNo(), 'invoice_id' => $invoice->id, 'customer_id' => $invoice->customer_id,
                'reason' => $reason ?: null, 'refund_method' => $method, 'user_id' => $user?->id ?? auth()->id(),
            ]);

            $total = $refundOnly ? $this->refundOnlyTotal($invoice, $before, $amount) : $this->returnLines($invoice, $return, $lines);

            $net = round((float) $invoice->grand_total - $before - $total, 2);
            if ($net < -0.001) {
                throw ValidationException::withMessages(['items' => 'Returned value exceeds the invoice total.']);
            }
            $overpaid = max(0, round((float) $invoice->paid_amount - $net, 2));
            $refund = $method === 'none' ? 0.0 : round($refund ?? $overpaid, 2);
            if ($refund > $overpaid + 0.001) {
                throw ValidationException::withMessages(['refund_amount' => "Cannot refund more than the overpaid {$overpaid}."]);
            }
            $account = null;
            if ($method === 'cash_account') {
                $account = $cashAccountId ? CashAccount::find($cashAccountId) : null;
                $account || throw ValidationException::withMessages(['cash_account_id' => 'Choose the cash account the refund is paid from.']);
            }
            if ($method === 'customer_credit' && ! $invoice->customer_id) {
                throw ValidationException::withMessages(['refund_method' => 'This invoice has no customer to credit.']);
            }

            $paid = round((float) $invoice->paid_amount - $refund, 2);
            $due = max(0, round($net - $paid, 2));
            $invoice->forceFill([
                'paid_amount' => $paid, 'due_amount' => $due,
                'payment_status' => $due <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
                'fulfillment_status' => $this->fullyReturned($invoice, $net) ? InvoiceFulfillment::RETURNED : $this->fulfillment->current($invoice),
            ])->save();

            $return->update(['total' => $total, 'refund_amount' => $refund, 'cash_account_id' => $account?->id]);
            $this->payOut($invoice, $return, $method, $refund, $account);
            $this->postCustomerLedger($invoice, $return, $method, $total, $refund);
            $invoice->events()->create([
                'type' => 'return', 'to_state' => $invoice->fulfillment_status, 'user_id' => $user?->id ?? auth()->id(),
                'payload' => ['return' => $return->number, 'total' => $total, 'refund' => $refund, 'method' => $method, 'refund_only' => $refundOnly],
            ]);

            return $return->load('items');
        });
    }

    /**
     * Return lines and buy new ones in one atomic flow. The overpaid money moves to the new sale as 'exchange' credit;
     * what the credit cannot cover is collected through $saleIn['payments'] (or stays due), surplus is paid out via $surplus.
     *
     * @param  array  $saleData  invoice columns for the new sale (defaults copied from the old invoice)
     * @param  array  $saleIn  SaleCreator input: items[], payments?[] ...
     * @param  array{method?:string,cash_account_id?:int}  $surplus  where credit left over after the new sale goes
     * @return array{0:SaleReturn,1:Invoice}
     */
    public function exchange(Invoice $invoice, array $lines, array $saleData, array $saleIn, string $reason = '', array $surplus = [], ?User $user = null): array
    {
        return DB::transaction(function () use ($invoice, $lines, $saleData, $saleIn, $reason, $surplus, $user) {
            $return = $this->create($invoice, $lines, $reason, 'exchange', null, null, null, $user);
            $credit = (float) $return->refund_amount;

            $new = $this->sales->create($saleData + $invoice->only(['customer_id', 'name', 'phone', 'address', 'delivery_type']), $saleIn);
            $apply = min($credit, (float) $new->due_amount);
            if ($apply > 0) {
                $paid = round((float) $new->paid_amount + $apply, 2);
                $due = round((float) $new->due_amount - $apply, 2);
                $new->forceFill(['paid_amount' => $paid, 'due_amount' => $due, 'payment_status' => $due <= 0 ? 'paid' : 'partial'])->save();
                $new->payments()->create(['type' => 'payment', 'amount' => $apply, 'method' => 'exchange', 'ref' => $return->number, 'paid_at' => now(), 'user_id' => $user?->id ?? auth()->id()]);
            }
            $left = round($credit - $apply, 2);
            if ($left > 0) {
                $method = $surplus['method'] ?? ($invoice->customer_id ? 'customer_credit' : 'cash_account');
                $account = $method === 'cash_account' ? CashAccount::find($surplus['cash_account_id'] ?? 0) : null;
                if ($method === 'cash_account' && ! $account) {
                    throw ValidationException::withMessages(['surplus' => 'Choose a cash account to pay back the difference.']);
                }
                if ($method === 'customer_credit' && ! $invoice->customer_id) {
                    throw ValidationException::withMessages(['surplus' => 'No customer to credit the difference to.']);
                }
                $this->payOut($invoice, $return, $method, $left, $account);
            }
            $return->forceFill(['reason' => trim($return->reason.' exchange '.$new->invoice_id)])->save();
            $invoice->events()->create(['type' => 'exchange', 'user_id' => $user?->id ?? auth()->id(), 'payload' => ['return' => $return->number, 'new_invoice' => $new->id, 'credit' => $credit, 'applied' => $apply, 'surplus' => $left]]);

            return [$return, $new];
        });
    }

    private function refundOnlyTotal(Invoice $invoice, float $before, ?float $amount): float
    {
        $amount = round((float) $amount, 2);
        if ($amount <= 0 || $amount > round((float) $invoice->grand_total - $before, 2) + 0.001) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount up to what is still returnable on this invoice.']);
        }

        return $amount;
    }

    /** Validates + writes the return items and moves stock; returns the returned value. */
    private function returnLines(Invoice $invoice, SaleReturn $return, array $lines): float
    {
        $lines = array_filter($lines, fn ($l) => (int) ($l['qty'] ?? 0) > 0);
        if (! $lines) {
            throw ValidationException::withMessages(['items' => 'Enter a quantity to return.']);
        }
        $wh = $invoice->warehouse_id ? Warehouse::find($invoice->warehouse_id) : null;
        $total = 0.0;
        foreach ($lines as $itemId => $l) {
            $item = $invoice->items()->with('variant')->whereKey($itemId)->first();
            $qty = (int) $l['qty'];
            $cond = $l['condition'] ?? 'restock';
            if (! $item) {
                throw ValidationException::withMessages(["items.$itemId" => 'Line does not belong to this invoice.']);
            }
            if (! in_array($cond, ['restock', 'damaged'], true)) {
                throw ValidationException::withMessages(["items.$itemId" => 'Condition must be restock or damaged.']);
            }
            $left = $this->returnable($item);
            if ($qty > $left) {
                throw ValidationException::withMessages(["items.$itemId" => "Cannot return more than {$left} unit(s) of {$item->name}."]);
            }
            // Last units take the remaining line value so rounding never leaves a cent behind.
            $value = $qty === $left
                ? round((float) $item->line_total - (float) SaleReturnItem::where('invoice_item_id', $item->id)->sum('total'), 2)
                : round($qty * (float) $item->line_total / max(1, (int) $item->qty), 2);
            $return->items()->create([
                'invoice_item_id' => $item->id, 'product_variant_id' => $item->product_variant_id, 'qty' => $qty,
                'unit_price' => round($value / $qty, 2), 'total' => $value, 'condition' => $cond,
            ]);
            if ($item->variant) {
                $ref = ['sale_return', $return->id];
                $cond === 'restock'
                    ? $this->inventory->move($item->variant, 'sale_return', $qty, $ref, (float) $item->cost_snapshot ?: null, "Return {$return->number}", $wh)
                    : $this->inventory->addDamaged($item->variant, $qty, $ref, "Return {$return->number}", $wh);
            }
            $total += $value;
        }

        return round($total, 2);
    }

    private function fullyReturned(Invoice $invoice, float $net): bool
    {
        return $net <= 0.001 && ($this->isRefundOnly($invoice) || $invoice->items->every(fn ($i) => $this->returnable($i) === 0));
    }

    private function payOut(Invoice $invoice, SaleReturn $return, string $method, float $amount, ?CashAccount $account): void
    {
        if ($amount <= 0 || $method === 'none' || $method === 'exchange') {
            return;
        }
        $invoice->payments()->create(['type' => 'refund', 'amount' => $amount, 'cash_account_id' => $account?->id, 'method' => $method === 'cash_account' ? 'cash' : 'credit', 'ref' => $return->number, 'paid_at' => now(), 'user_id' => auth()->id()]);
        if ($account) {
            $this->ledger->post($account, CashLedgerEntry::SOURCE_SALE_RETURN, $return->id, -$amount);
        } else {
            Customer::whereKey($invoice->customer_id)->increment('credit_balance', $amount);
        }
        if ($return->refund_method === 'exchange') { // surplus of an exchange: remember where it went
            $return->update(['cash_account_id' => $account?->id]);
        }
    }

    /**
     * Mirror the return on the customer ledger: the returned value reduces what they owe, a cash refund pays money out
     * (customer-credit refunds just leave the negative balance). Skipped when the invoice was never posted to the ledger
     * (legacy invoices), otherwise the return would create credit out of nothing.
     */
    private function postCustomerLedger(Invoice $invoice, SaleReturn $return, string $method, float $total, float $refund): void
    {
        $customer = $invoice->customer;
        if (! $customer || $total <= 0 || ! CustomerLedgerEntry::where('customer_id', $customer->id)->where('type', 'sale')->where('ref_type', 'invoice')->where('ref_id', $invoice->id)->exists()) {
            return;
        }
        $this->customerLedger->postReturn($customer, $total, 'sale_return', $return->id, $return->number);
        if ($method === 'cash_account' && $refund > 0) {
            $this->customerLedger->post($customer, 'adjustment', $refund, 0, 'sale_return', $return->id, $return->number.' refund');
        }
    }
}
