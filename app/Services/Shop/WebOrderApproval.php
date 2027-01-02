<?php

namespace App\Services\Shop;

use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PreorderDemand;
use App\Models\Promotion;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Models\WebOrder;
use App\Models\WebPaymentProof;
use App\Services\CustomerLedgerService;
use App\Services\IdGenerateService;
use App\Services\Preorder\PreorderDeposits;
use App\Services\Push\Notify;
use App\Services\Sales\InvoiceFulfillment;
use App\Services\Sales\SaleCreator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Staff's decision on a pending web order. Approval is the first moment it touches stock, money or the customer ledger. */
class WebOrderApproval
{
    public function __construct(
        private SaleCreator $sales,
        private IdGenerateService $ids,
        private PreorderDeposits $deposits,
        private CustomerLedgerService $customerLedger,
    ) {}

    public function approve(WebOrder $order, float $amount, ?int $cashAccountId): Invoice
    {
        $invoice = DB::transaction(function () use ($order, $amount, $cashAccountId) {
            $order = $this->lockPending($order);
            if ($amount <= 0 && $order->payment_method !== 'cod') {
                throw ValidationException::withMessages(['amount' => __('Enter the amount you received. If nothing arrived, reject the order.')]);
            }
            $preorder = $order->type === 'preorder';
            // A pre-order waits for goods that are not here yet.
            $preorder || $this->assertStock($order);
            $this->assertCoupons($order);

            $customer = Customer::matchingPhone($order->phone) ?? Customer::create(['name' => $order->name, 'phone' => $order->phone]);
            $proof = $order->proofs()->latest('id')->first();
            $pricing = $order->pricing;

            $invoice = $this->sales->create([
                'invoice_id' => $this->ids->generateNextSaleInvoiceNo(),
                'customer_id' => $customer->id,
                'name' => $order->name,
                'phone' => $order->phone,
                'address' => implode(', ', array_filter([$order->address, $order->thana, $order->district])),
                'delivery_type' => 2,
                'wgt' => '0.1',
                'notes' => "Web order {$order->number}",
            ], [
                'sale_type' => $order->type,
                'items' => array_map(fn ($l) => ['product_variant_id' => $l['variant_id'], 'qty' => $l['qty']], $pricing['lines']),
                'payments' => $amount > 0 ? [['amount' => $amount, 'method' => $order->payment_method === 'cod' ? 'cash' : $order->payment_method, 'cash_account_id' => $cashAccountId]] : [],
            ], $pricing + ['payment_ref' => $proof?->trx_id]);

            // First paid, first served: the queue counts from when the customer paid, not when staff got to it.
            $preorder && $amount > 0 && PreorderDemand::where('invoice_id', $invoice->id)->update(['deposit_at' => $order->created_at]);
            $proof?->update(['status' => 'approved', 'verified_amount' => $amount, 'verified_by' => auth()->id(), 'verified_at' => now()]);
            $order->update(['status' => 'approved', 'invoice_id' => $invoice->id]);

            return $invoice;
        });

        $order->refresh();
        Notify::order($order, 'order_approved');
        $due = (float) $invoice->fresh()->due_amount;
        // Cash on delivery is paid to the courier; nothing to ask for.
        $due > 0 && $order->payment_method !== 'cod' && Notify::order($order, 'balance_due', ['amount' => round($due, 2)]);

        return $invoice;
    }

    public function reject(WebOrder $order, string $reason): void
    {
        DB::transaction(function () use ($order, $reason) {
            $order = $this->lockPending($order);
            $order->proofs()->where('status', 'pending')->update(['status' => 'rejected', 'verified_by' => auth()->id(), 'verified_at' => now()]);
            $order->update(['status' => 'rejected', 'reject_reason' => $reason]);
        });
        Notify::order($order->refresh(), 'order_rejected', ['reason' => $reason]);
    }

    /** An order whose hold expired may find its limited coupon used by someone else. */
    private function assertCoupons(WebOrder $order): void
    {
        $ids = array_column($order->pricing['promotions'] ?? [], 'promotion_id');
        foreach (Promotion::whereIn('id', $ids)->whereNotNull('usage_limit')->orderBy('id')->lockForUpdate()->get() as $promo) {
            // A locking read: a plain count would use the view MySQL froze before we waited for the lock.
            if ($promo->redemptions()->lockForUpdate()->count() >= $promo->usage_limit) {
                throw ValidationException::withMessages(['order' => __('The coupon :name has been used up. Contact the customer.', ['name' => $promo->name])]);
            }
        }
    }

    /** Money the customer sent after approval: a deposit while the pre-order is open, an ordinary payment afterwards. */
    public function approveBalance(WebOrder $order, WebPaymentProof $proof, float $amount, int $cashAccountId): void
    {
        DB::transaction(function () use ($order, $proof, $amount, $cashAccountId) {
            $proof = $this->lockBalance($order, $proof);
            $invoice = Invoice::whereKey($order->invoice_id)->lockForUpdate()->firstOrFail();
            $method = $proof->method;

            if (in_array($invoice->fulfillment_status, InvoiceFulfillment::PREORDER_STATES, true)) {
                $this->deposits->add($invoice, $amount, $method, $cashAccountId, $proof->trx_id);
            } else {
                $this->customerLedger->payInvoice($invoice, $amount, CashAccount::findOrFail($cashAccountId), $method);
                $invoice->payments()->latest('id')->first()->update(['ref' => $proof->trx_id]);
            }

            $invoice->refresh();
            // The courier collects the invoice's COD figure: never more than is still owed.
            (float) $invoice->cod > (float) $invoice->due_amount && $invoice->forceFill(['cod' => $invoice->due_amount])->save();
            $proof->update(['status' => 'approved', 'verified_amount' => $amount, 'verified_by' => auth()->id(), 'verified_at' => now()]);
        });
        Notify::order($order, 'payment_accepted');
    }

    public function rejectBalance(WebOrder $order, WebPaymentProof $proof, string $reason): void
    {
        DB::transaction(function () use ($order, $proof, $reason) {
            $this->lockBalance($order, $proof)->update(['status' => 'rejected', 'reject_reason' => $reason, 'verified_by' => auth()->id(), 'verified_at' => now()]);
        });
        Notify::order($order, 'payment_rejected', ['reason' => $reason]);
    }

    private function lockBalance(WebOrder $order, WebPaymentProof $proof): WebPaymentProof
    {
        $proof = WebPaymentProof::whereKey($proof->id)->where('web_order_id', $order->id)->lockForUpdate()->firstOrFail();
        if ($proof->status !== 'pending' || $order->status !== 'approved' || ! $order->invoice_id) {
            throw ValidationException::withMessages(['order' => __('This payment has already been decided.')]);
        }

        return $proof;
    }

    /** Row lock, so two people (or two clicks) cannot decide the same order twice. */
    private function lockPending(WebOrder $order): WebOrder
    {
        $order = WebOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
        if ($order->status !== 'pending') {
            throw ValidationException::withMessages(['order' => __('This order has already been decided.')]);
        }

        return $order;
    }

    /** Refuses even while overselling is allowed for staff sales: a web customer was promised stock. */
    private function assertStock(WebOrder $order): void
    {
        $warehouse = Warehouse::default()->id;
        foreach ($order->items()->orderBy('product_variant_id')->get() as $item) {
            // An order whose hold ran out must not take pieces another waiting order now holds.
            $others = $order->isHolding() || ! $item->product_variant_id ? 0 : WebOrder::heldQty($item->product_variant_id);
            if (! $item->product_variant_id || StockLevel::lockFor($item->product_variant_id, $warehouse)->available() - $others < $item->qty) {
                throw ValidationException::withMessages(['order' => __('Not enough stock left for :name. Contact the customer.', ['name' => $item->name])]);
            }
        }
    }
}
