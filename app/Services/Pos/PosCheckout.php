<?php

namespace App\Services\Pos;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\ProductVariant;
use App\Models\RegisterSession;
use App\Models\StockLevel;
use App\Services\IdGenerateService;
use App\Services\Sales\InvoiceFulfillment;
use App\Services\Sales\SaleCreator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Day 80: one action turns a POS cart into a finished sale: create it through SaleCreator (same pricing, promotions,
 * stock rules and ledgers as every other sale), attach it to the cashier's register shift, then confirm + fulfil + deliver it
 * immediately because the customer walks out with the goods. Without a customer the sale must be paid in full on the spot.
 */
class PosCheckout
{
    public function __construct(private SaleCreator $sales, private InvoiceFulfillment $fulfillment, private IdGenerateService $ids) {}

    /**
     * Unlike an order for later delivery, a POS sale hands the goods over right now, so the shelf must really hold them
     * (whatever the "block oversell" setting says). A wrong count is fixed with a stock adjustment, not by overselling.
     */
    private function assertGoodsInHand(array $items): void
    {
        $need = collect($items)->groupBy('product_variant_id')->map(fn ($rows) => (int) $rows->sum('qty'));
        $errors = [];
        foreach ($need as $variantId => $qty) {
            $v = ProductVariant::with('product')->find($variantId);
            $available = $v ? StockLevel::forVariant($v)->available() : 0;
            if ($qty > $available) {
                $errors['items'][] = 'Only '.max(0, $available).' of '.trim(($v?->product?->name ?? '#'.$variantId).' '.($v?->variant_name ?? '')).' in stock (selling '.$qty.').';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages(['items' => implode(' ', $errors['items'])]);
        }
    }

    /**
     * @param  array  $in  items[], payments[] (amount, method, cash_account_id?), customer_id?, coupons?, redeem_points?, order_discount?, order_discount_type?, note?
     * @return array{invoice: Invoice, change: float}
     */
    public function checkout(RegisterSession $session, array $in, float $cashTendered = 0): array
    {
        $customer = ! empty($in['customer_id']) ? Customer::find($in['customer_id']) : null;
        $in['sale_type'] = 'normal';
        // Cash always lands in this shift's drawer; other methods keep whatever account the cashier picked.
        $in['payments'] = collect($in['payments'] ?? [])->map(fn ($p) => $p + ['cash_account_id' => null])
            ->map(fn ($p) => ($p['method'] ?? 'cash') === 'cash' ? array_merge($p, ['cash_account_id' => $session->cash_account_id]) : $p)->all();

        $this->assertGoodsInHand($in['items']);
        $preview = $this->sales->preview($in, $customer);
        $grand = (float) $preview['totals']['grand_total'];
        $paid = round(collect($in['payments'])->sum(fn ($p) => (float) $p['amount']), 2);
        $redeem = (int) ($in['redeem_points'] ?? 0) > 0 ? (float) (\App\Services\Customers\LoyaltyService::settings()['redeem_value'] * (int) $in['redeem_points']) : 0.0;
        if (! $customer && $paid + $redeem + 0.005 < $grand) {
            throw ValidationException::withMessages(['payments' => 'A sale without a customer must be paid in full ('.number_format($grand - $redeem, 2).' due).']);
        }

        return DB::transaction(function () use ($session, $in, $customer, $cashTendered, $paid) {
            $data = [
                'invoice_id' => $this->ids->generateNextSaleInvoiceNo(),
                'name' => $customer?->name ?? 'Walk-in customer', 'phone' => $customer?->phone, 'address' => 'Point of sale', 'delivery_type' => 1,
                'customer_id' => $customer?->id, 'notes' => $in['note'] ?? null, 'cod' => 0,
            ];
            $invoice = $this->sales->create($data, $in);
            $invoice->forceFill(['register_session_id' => $session->id])->save();

            // The customer leaves with the goods: reserved -> deducted -> delivered in one go (events are logged for each step).
            $this->fulfillment->startFulfilling($invoice);
            $this->fulfillment->ship($invoice->fresh(), ['pos' => true]);
            $invoice = $this->fulfillment->deliver($invoice->fresh());

            $cashPaid = round(collect($in['payments'])->where('method', 'cash')->sum(fn ($p) => (float) $p['amount']), 2);

            return ['invoice' => $invoice->load('payments'), 'change' => $cashTendered > 0 ? max(0.0, round($cashTendered - $cashPaid, 2)) : 0.0];
        });
    }
}
