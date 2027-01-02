<?php

namespace App\Services\Sales;

use App\Exceptions\InsufficientStock;
use App\Exceptions\NoPriceDefined;
use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PreorderDemand;
use App\Models\PromotionRedemption;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Services\CashLedgerService;
use App\Services\Customers\LoyaltyService;
use App\Services\CustomerLedgerService;
use App\Services\InventoryService;
use App\Services\PriceResolver;
use App\Support\Erp\DiscountLimits;
use App\Support\Erp\PreorderSettings;
use App\Support\Feature;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Day 45: the one place a line-based sale is created (web + mobile). One transaction covers totals,
 * stock reservation, invoice lines, payments + cash ledger and the audit event, so one bad line rejects the whole sale.
 */
class SaleCreator
{
    public function __construct(
        private SalePricing $pricing,
        private InventoryService $inventory,
        private PriceResolver $prices,
        private CashLedgerService $ledger,
        private CustomerLedgerService $customerLedger,
        private LoyaltyService $loyalty,
    ) {}

    /** True when the payload uses the line shape (items[].qty) rather than the legacy stock-guard-only items. */
    public static function isLinePayload(array $data): bool
    {
        return collect($data['items'] ?? [])->contains(fn ($i) => isset($i['qty']));
    }

    /** Validation rules for the line payload (merged into the web + mobile controllers). */
    public static function rules(): array
    {
        return [
            'items.*.qty' => ['nullable', 'integer', 'min:1'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_type' => ['nullable', 'in:fixed,percent'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0'],
            'order_discount' => ['nullable', 'numeric', 'min:0'],
            'order_discount_type' => ['nullable', 'in:fixed,percent'],
            'delivery_charge' => ['nullable', 'numeric', 'min:0'],
            'redeem_points' => ['nullable', 'integer', 'min:1'],
            'coupons' => ['nullable', 'array', 'max:5'],
            'coupons.*' => ['string', 'max:40'],
            'sale_type' => ['nullable', 'in:normal,preorder'],
            'items.*.new_product' => ['nullable', 'array'],
            'items.*.new_product.name' => ['required_with:items.*.new_product', 'string', 'max:255'],
            'items.*.new_product.variant_name' => ['nullable', 'string', 'max:255'],
            'items.*.new_product.options' => ['nullable', 'array'],
            'items.*.new_product.expected_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.new_product.price' => ['required_with:items.*.new_product', 'numeric', 'min:0'],
            'payments' => ['nullable', 'array'],
            'payments.*.amount' => ['required', 'numeric', 'min:0'],
            'payments.*.method' => ['nullable', 'in:cash,bkash,nagad,bank'],
            'payments.*.cash_account_id' => ['nullable', 'exists:cash_accounts,id'],
        ];
    }

    /**
     * @param  array  $invoiceData  legacy invoice columns (name, phone, address, delivery_type, cod, notes, customer_id, ...)
     * @param  array  $in  items[], order_discount?, order_discount_type?, delivery_charge?, payments?[], sale_type?
     * @param  array|null  $locked  prices already agreed with the customer (web orders): lines, order_discount, delivery_charge,
     *                              tax, promotions, payment_ref. Server-side only, never built from a request.
     */
    public function create(array $invoiceData, array $in, ?array $locked = null): Invoice
    {
        $preorder = ($in['sale_type'] ?? 'normal') === 'preorder';
        if ($preorder && ! PreorderSettings::enabled()) {
            throw ValidationException::withMessages(['sale_type' => 'Pre-orders are not enabled.']);
        }

        $customer = ! empty($invoiceData['customer_id']) ? Customer::with('group.priceList')->find($invoiceData['customer_id']) : null;
        $isWalkIn = (int) ($invoiceData['delivery_type'] ?? 2) === 1;
        $enforce = Feature::on('inventory_enforce');

        return DB::transaction(function () use ($invoiceData, $in, $customer, $isWalkIn, $enforce, $preorder, $locked) {
            $preorder && $in['items'] = $this->materializeNewProducts($in['items']);
            [$variants, $lines, $priced] = $locked ? $this->lockedPricing($locked) : $this->unlockedPricing($in, $customer, $preorder);
            $totals = $priced['totals'];
            $grand = (float) $totals['grand_total'];

            $payments = $this->payments($in['payments'] ?? [], $invoiceData, $isWalkIn && ! $preorder, $grand);
            // Day 71: loyalty points pay part of the order like a payment that needs no cash account.
            $redeemPts = (int) ($in['redeem_points'] ?? 0);
            if ($redeemPts > 0) {
                $payments[] = ['amount' => $this->loyalty->quote($customer, $redeemPts, $grand), 'method' => 'loyalty', 'cash_account_id' => null];
            }
            $paid = round(array_sum(array_column($payments, 'amount')), 2);
            // A web pre-order placed as cash on delivery was promised that nothing is due up front.
            $nothingAgreed = isset($locked['deposit']) && (float) $locked['deposit'] === 0.0;
            $preorder && ! $nothingAgreed && $this->assertMinimumDeposit($paid, $grand);
            if ($paid > $grand + 0.001) {
                throw ValidationException::withMessages(['payments' => 'Payments exceed the invoice total.']);
            }
            $due = round($grand - $paid, 2);
            $creditWarning = null;
            $mode = $customer ? CustomerLedgerService::creditLimitMode() : 'off';
            if ($mode !== 'off' && ($creditWarning = $this->customerLedger->creditLimitBreach($customer, $due)) && $mode === 'block') {
                throw ValidationException::withMessages(['customer_id' => $creditWarning]);
            }
            $wh = Warehouse::default();
            $first = $payments[0] ?? null;

            $invoice = Invoice::create(array_merge($invoiceData, [
                'total' => $totals['grand_total'],
                'instruction' => $this->instruction($variants, $lines, $in['items']),
            ]));
            $invoice->forceFill([
                'cod' => $isWalkIn ? 0 : ($invoiceData['cod'] ?? $due),
                'payment_method' => $first['method'] ?? ($isWalkIn ? ($invoiceData['payment_method'] ?? null) : 'cod'),
                'cash_account_id' => $first['cash_account_id'] ?? null,
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'delivery_charge' => $totals['delivery_charge'],
                'grand_total' => $totals['grand_total'],
                'paid_amount' => $paid,
                'due_amount' => $due,
                'payment_status' => $due <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
                'sale_type' => $preorder ? 'preorder' : 'normal',
                'stock_state' => $preorder ? 'none' : 'reserved',
                'fulfillment_status' => $preorder ? 'pre_ordered' : 'confirmed',
                'price_list_id' => ($customer?->group?->priceList ?? PriceList::default())->id,
                'warehouse_id' => $wh->id,
            ])->save();

            $events = [];
            $errors = [];
            foreach (array_values($in['items']) as $i => $it) {
                $v = $variants[$it['product_variant_id']];
                $out = $totals['lines'][$i];
                $item = $invoice->items()->create([
                    'product_variant_id' => $v->id,
                    'name' => $this->label($v),
                    'sku' => $v->sku,
                    'qty' => $out['qty'],
                    'unit_price' => $out['unit_price'],
                    'discount' => $out['discount'],
                    'tax_rate' => $lines[$i]['tax_rate'] ?? \App\Support\Erp\TaxSettings::default()['rate'],
                    'tax_amount' => $out['tax'],
                    'line_total' => $out['total'],
                    'cost_snapshot' => $v->last_cost ?? 0,
                ]);

                if ($preorder) {
                    // No stock check or reservation: the line becomes demand, allocated when the goods arrive (Day 61).
                    PreorderDemand::create([
                        'invoice_id' => $invoice->id, 'invoice_item_id' => $item->id, 'variant_id' => $v->id,
                        'customer_id' => $customer?->id, 'qty' => $out['qty'], 'deposit_at' => $paid > 0 ? now() : null,
                    ]);

                    continue;
                }
                try {
                    $events[] = $this->reserveLine($v, $out['qty'], $invoice, $wh, $enforce);
                } catch (InsufficientStock $e) {
                    $errors["items.$i.qty"] = "Only {$e->available} in stock for {$this->label($v)} (requested {$e->requested}).";
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors); // rolls back every reservation and the invoice
            }

            $customer && $this->customerLedger->postSale($invoice);
            foreach ($payments as $p) {
                $payment = $invoice->payments()->create([
                    'type' => $preorder ? 'deposit' : 'payment', 'amount' => $p['amount'], 'cash_account_id' => $p['cash_account_id'],
                    'method' => $p['method'], 'ref' => $locked['payment_ref'] ?? null, 'paid_at' => now(), 'user_id' => auth()->id(),
                ]);
                $customer && $this->customerLedger->postPayment($invoice, $payment);
                if ($p['cash_account_id']) {
                    $this->ledger->post(CashAccount::findOrFail($p['cash_account_id']), CashLedgerEntry::SOURCE_SALE, $invoice->id, $p['amount']);
                }
            }

            $redeemPts > 0 && $this->loyalty->redeem($customer, $redeemPts, $invoice);
            foreach ($priced['promotions']['applied'] as $a) {
                PromotionRedemption::create(['promotion_id' => $a['promotion_id'], 'invoice_id' => $invoice->id, 'customer_id' => $customer?->id, 'amount' => $a['amount']]);
            }
            $invoice->events()->create(['type' => 'created', 'to_state' => $preorder ? 'pre_ordered' : 'confirmed', 'user_id' => auth()->id(),
                'payload' => ['grand_total' => $totals['grand_total'], 'lines' => count($lines), 'enforce' => $enforce]]);
            $creditWarning && $invoice->events()->create(['type' => 'credit_limit_warning', 'user_id' => auth()->id(), 'payload' => ['message' => $creditWarning]]);
            foreach (array_filter($events) as $e) {
                $invoice->events()->create(['type' => 'oversold', 'user_id' => auth()->id(), 'payload' => $e]);
            }

            return $invoice;
        });
    }

    /** Line-based, non-preorder sales that are confirmed, fulfilling or shipped (stock reserved or already deducted) and have no returns can have their lines edited. */
    public static function isLineEditable(Invoice $invoice): bool
    {
        return $invoice->sale_type !== 'preorder'
            && in_array($invoice->stock_state, ['reserved', 'deducted'], true)
            && in_array(strtolower((string) $invoice->fulfillment_status), ['confirmed', 'fulfilling', 'shipped'], true)
            && $invoice->items()->exists()
            && ! \App\Models\SaleReturnItem::whereIn('invoice_item_id', $invoice->items()->pluck('id'))->exists();
    }

    /**
     * Edit an existing line-based sale: reservations of the old lines are released, the new lines are priced and reserved
     * exactly as on create, totals/payment status are recomputed, and the customer ledger gets the difference.
     * Existing payments are kept; $in['payments'] are extra payments taken now.
     */
    public function update(Invoice $invoice, array $invoiceData, array $in): Invoice
    {
        $enforce = Feature::on('inventory_enforce');

        return DB::transaction(function () use ($invoice, $invoiceData, $in, $enforce) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! self::isLineEditable($invoice)) {
                throw ValidationException::withMessages(['items' => 'This invoice can no longer have its products edited.']);
            }
            $customer = $invoice->customer_id ? Customer::with('group.priceList')->find($invoice->customer_id) : null;
            $isWalkIn = (int) ($invoiceData['delivery_type'] ?? $invoice->delivery_type) === 1;
            $wh = $invoice->warehouse_id ? Warehouse::find($invoice->warehouse_id) : Warehouse::default();
            $ref = ['invoice', $invoice->id];

            // 1. Give the old stock back: release reservations, or restock units already shipped out.
            $deducted = $invoice->stock_state === 'deducted';
            foreach ($invoice->items()->with('variant')->get() as $old) {
                if (! $old->variant) {
                    continue;
                }
                $deducted
                    ? $this->inventory->move($old->variant, 'adjust', (int) $old->qty, $ref, (float) $old->cost_snapshot ?: null, 'invoice edit: line removed/changed', $wh)
                    : $this->inventory->release($old->variant, (int) $old->qty, $ref, $wh);
            }
            $oldGrand = (float) $invoice->grand_total;

            // 2. Price the new lines.
            [$variants, $lines] = $this->lines($in['items'], $customer, false);
            $priced = $this->priceSale($lines, $in, $customer, strict: true);
            $totals = $priced['totals'];
            $grand = (float) $totals['grand_total'];

            $extra = $this->payments($in['payments'] ?? [], $invoiceData, false, $grand);
            $paid = round((float) $invoice->paid_amount + array_sum(array_column($extra, 'amount')), 2);
            if ($paid > $grand + 0.001) {
                throw ValidationException::withMessages(['payments' => "Already paid {$paid} is more than the new total {$grand}. Refund or remove payments first."]);
            }
            $due = round($grand - $paid, 2);

            // 3. Replace the lines and reserve the new ones.
            $invoice->items()->delete();
            PromotionRedemption::where('invoice_id', $invoice->id)->delete();
            $events = [];
            $errors = [];
            foreach (array_values($in['items']) as $i => $it) {
                $v = $variants[$it['product_variant_id']];
                $out = $totals['lines'][$i];
                $invoice->items()->create([
                    'product_variant_id' => $v->id, 'name' => $this->label($v), 'sku' => $v->sku, 'qty' => $out['qty'],
                    'unit_price' => $out['unit_price'], 'discount' => $out['discount'],
                    'tax_rate' => $lines[$i]['tax_rate'] ?? \App\Support\Erp\TaxSettings::default()['rate'],
                    'tax_amount' => $out['tax'], 'line_total' => $out['total'], 'cost_snapshot' => $v->last_cost ?? 0,
                ]);
                try {
                    $events[] = $ev = $this->reserveLine($v, $out['qty'], $invoice, $wh, $enforce);
                    // Already-shipped invoice: the units go straight out again.
                    $deducted && ($take = $ev['reserved'] ?? $out['qty']) > 0 && $this->inventory->deduct($v, $take, $ref, (float) $v->last_cost ?: null, $wh);
                } catch (InsufficientStock $e) {
                    $errors["items.$i.qty"] = "Only {$e->available} in stock for {$this->label($v)} (requested {$e->requested}).";
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors); // rolls back the release and every change above
            }

            // 4. Extra payments + ledgers.
            foreach ($extra as $p) {
                $payment = $invoice->payments()->create([
                    'type' => 'payment', 'amount' => $p['amount'], 'cash_account_id' => $p['cash_account_id'],
                    'method' => $p['method'], 'paid_at' => now(), 'user_id' => auth()->id(),
                ]);
                $customer && $this->customerLedger->postPayment($invoice, $payment);
                $p['cash_account_id'] && $this->ledger->post(CashAccount::findOrFail($p['cash_account_id']), CashLedgerEntry::SOURCE_SALE, $invoice->id, $p['amount']);
            }
            $delta = round($grand - $oldGrand, 2);
            if ($customer && $delta > 0) {
                $this->customerLedger->post($customer, 'sale', $delta, 0, 'invoice_edit', $invoice->id, $invoice->invoice_id.' edited');
            } elseif ($customer && $delta < 0) {
                $this->customerLedger->postReturn($customer, -$delta, 'invoice_edit', $invoice->id, $invoice->invoice_id.' edited');
            }
            foreach ($priced['promotions']['applied'] as $a) {
                PromotionRedemption::create(['promotion_id' => $a['promotion_id'], 'invoice_id' => $invoice->id, 'customer_id' => $customer?->id, 'amount' => $a['amount']]);
            }

            // 5. Header.
            $invoice->fill(\Illuminate\Support\Arr::only($invoiceData, ['name', 'phone', 'address', 'delivery_type', 'notes', 'wgt']));
            $invoice->forceFill([
                'total' => $totals['grand_total'],
                'instruction' => $this->instruction($variants, $lines, $in['items']),
                'cod' => $isWalkIn ? 0 : ($invoiceData['cod'] ?? $due),
                'subtotal' => $totals['subtotal'], 'discount_total' => $totals['discount_total'], 'tax_total' => $totals['tax_total'],
                'delivery_charge' => $totals['delivery_charge'], 'grand_total' => $totals['grand_total'],
                'paid_amount' => $paid, 'due_amount' => $due,
                'payment_status' => $due <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
            ])->save();
            $invoice->events()->create(['type' => 'edited', 'user_id' => auth()->id(), 'payload' => ['old_total' => $oldGrand, 'grand_total' => $totals['grand_total'], 'lines' => count($lines)]]);
            foreach (array_filter($events) as $e) {
                $invoice->events()->create(['type' => 'oversold', 'user_id' => auth()->id(), 'payload' => $e]);
            }

            return $invoice;
        });
    }

    /** Reserves what stock allows; with enforcement off the shortfall is returned (logged as 'oversold'), never negative stock. */
    private function reserveLine(ProductVariant $v, int $qty, Invoice $invoice, Warehouse $wh, bool $enforce): ?array
    {
        $ref = ['invoice', $invoice->id];
        if ($enforce) {
            $this->inventory->reserve($v, $qty, $ref, $wh);

            return null;
        }
        $lvl = StockLevel::lockFor($v->id, $wh->id); // row lock held until the sale commits
        $take = max(0, min($qty, $lvl->on_hand - $lvl->reserved));
        $take > 0 && $this->inventory->reserve($v, $take, $ref, $wh);

        return $take < $qty ? ['product_variant_id' => $v->id, 'requested' => $qty, 'reserved' => $take, 'shortfall' => $qty - $take] : null;
    }

    /**
     * Day 68: the form's live preview. Same lines(), same pricing, no writes, so what staff see is what gets stored.
     * Lines without a variant yet (inline new pre-order products) are left out; the caller keeps its own total for them.
     *
     * @return array{totals: array, promotions: array, manual: array}
     */
    public function preview(array $in, ?Customer $customer): array
    {
        $items = array_values(array_filter($in['items'] ?? [], fn ($i) => ! empty($i['product_variant_id']) && ! empty($i['qty'])));
        if (! $items) {
            throw ValidationException::withMessages(['items' => 'Add at least one line.']);
        }
        [, $lines] = $this->lines($items, $customer, (($in['sale_type'] ?? 'normal') === 'preorder'));

        return $this->priceSale($lines, $in, $customer, strict: false);
    }

    private function unlockedPricing(array $in, ?Customer $customer, bool $preorder): array
    {
        [$variants, $lines] = $this->lines($in['items'], $customer, $preorder);

        return [$variants, $lines, $this->priceSale($lines, $in, $customer, strict: true)];
    }

    /** No price lookup, price-override or discount-limit check: the figures were fixed by the server when the customer ordered. */
    private function lockedPricing(array $locked): array
    {
        $variants = ProductVariant::with('product')->findMany(array_column($locked['lines'], 'variant_id'))->keyBy('id');
        $lines = array_map(fn ($l) => [
            'variant_id' => $l['variant_id'], 'qty' => $l['qty'], 'unit_price' => $l['unit_price'],
            'discount' => ['type' => 'fixed', 'value' => $l['discount']], 'tax_rate' => $locked['tax']['rate'],
        ], $locked['lines']);
        $totals = SaleTotalsCalculator::compute([
            'lines' => $lines, 'order_discount' => ['type' => 'fixed', 'value' => $locked['order_discount']], 'delivery_charge' => $locked['delivery_charge'],
        ], $locked['tax']);

        return [$variants, $lines, ['totals' => $totals, 'promotions' => ['applied' => $locked['promotions']]]];
    }

    /** Promotions + totals for resolved lines; enforces the role's manual-discount limit; strict mode refuses unusable coupons. */
    private function priceSale(array $lines, array $in, ?Customer $customer, bool $strict): array
    {
        $orderManual = ! empty($in['order_discount']) ? ['type' => $in['order_discount_type'] ?? 'fixed', 'value' => $in['order_discount']] : null;
        $priced = $this->pricing->price($lines, $orderManual, $in['delivery_charge'] ?? 0, $customer, $in['coupons'] ?? []);
        $this->assertDiscountLimit($lines, $priced, $orderManual);
        if ($strict) {
            $bad = collect($priced['promotions']['coupons'])->where('valid', false);
            if ($bad->isNotEmpty()) {
                throw ValidationException::withMessages(['coupons' => $bad->map(fn ($c) => "Coupon {$c['code']}: ".str_replace('_', ' ', $c['reason']))->implode('; ')]);
            }
        }

        return $priced;
    }

    /** Manual discounts (not promotions) may not exceed the user's role limit: per line as % of the line, order as % of what the lines leave. */
    private function assertDiscountLimit(array $lines, array $priced, ?array $orderManual): void
    {
        $max = DiscountLimits::maxPercentFor(auth()->user());
        if ($max >= 100) {
            return;
        }
        $errors = [];
        $net = 0.0;
        foreach ($lines as $i => $l) {
            $gross = (float) $l['unit_price'] * (int) $l['qty'];
            $disc = (float) $priced['manual']['lines'][$i];
            $net += $gross - $disc;
            if ($gross > 0 && $disc / $gross * 100 > $max + 0.005) {
                $errors["items.$i.discount"] = "Your role may give at most {$max}% discount on a line.";
            }
        }
        if ($orderManual && $net > 0 && $this->pricing->orderMoney($orderManual, $net) / $net * 100 > $max + 0.005) {
            $errors['order_discount'] = "Your role may give at most {$max}% order discount.";
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Minimum deposit (settings, % of grand total) a pre-order must carry. */
    private function assertMinimumDeposit(float $paid, float $grand): void
    {
        $min = round($grand * PreorderSettings::get()['deposit_min_percent'] / 100, 2);
        if ($paid + 0.001 < $min) {
            throw ValidationException::withMessages(['payments' => "A deposit of at least {$min} is required for a pre-order."]);
        }
    }

    /** Inline new products: a preorder_only product + variant with zero stock; the line then points at the new variant. */
    private function materializeNewProducts(array $items): array
    {
        return array_map(function ($it) {
            $np = $it['new_product'] ?? null;
            if (! $np) {
                return $it;
            }
            $product = Product::create(['name' => $np['name'], 'status' => Product::STATUS_PREORDER_ONLY]);
            $variant = $product->variants()->create([
                'variant_name' => $np['variant_name'] ?? null,
                'sku' => 'PRE-'.strtoupper(substr(uniqid(), -8)),
                'option_values' => $np['options'] ?? null,
                'cost_price' => $np['expected_cost'] ?? 0,
                'last_cost' => $np['expected_cost'] ?? null,
                'sale_price' => $np['price'],
                'stock' => 0,
            ]);
            unset($it['new_product']);

            return $it + ['product_variant_id' => $variant->id];
        }, array_values($items));
    }

    private function lines(array $items, ?Customer $customer, bool $preorder = false): array
    {
        $variants = ProductVariant::with('product')->findMany(collect($items)->pluck('product_variant_id'))->keyBy('id');
        $canOverride = Gate::allows('prices.edit');
        $lines = [];
        $errors = [];
        foreach (array_values($items) as $i => $it) {
            $v = $variants[$it['product_variant_id']];
            $qty = (int) $it['qty'];
            try {
                $resolved = $this->prices->resolve($v, $qty, $customer)['unit_price'];
            } catch (NoPriceDefined) {
                if (! ($preorder && isset($it['unit_price']))) {
                    $errors["items.$i.product_variant_id"] = "No price defined for {$this->label($v)}.";

                    continue;
                }
                $resolved = $it['unit_price']; // a pre-order for a variant with no list price takes the quoted price
            }
            $unit = $it['unit_price'] ?? $resolved;
            if (abs((float) $unit - (float) $resolved) > 0.001 && ! $canOverride) {
                $errors["items.$i.unit_price"] = 'You do not have permission to change prices.';

                continue;
            }
            $disc = isset($it['discount']) && (float) $it['discount'] > 0 ? ['type' => $it['discount_type'] ?? 'fixed', 'value' => $it['discount']] : null;
            $lines[] = ['variant_id' => $v->id, 'unit_price' => $unit, 'qty' => $qty, 'discount' => $disc, 'tax_rate' => $it['tax_rate'] ?? null];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [$variants, $lines];
    }

    /** Walk-in with no explicit payments settles in full via the legacy payment_method/cash_account fields. */
    private function payments(array $payments, array $invoiceData, bool $isWalkIn, float $grand): array
    {
        if (! $payments && $isWalkIn && ($invoiceData['payment_method'] ?? 'cod') !== 'cod' && $grand > 0) {
            $payments = [['amount' => $grand, 'method' => $invoiceData['payment_method'], 'cash_account_id' => $invoiceData['cash_account_id'] ?? null]];
        }

        return collect($payments)->filter(fn ($p) => (float) ($p['amount'] ?? 0) > 0)->map(fn ($p) => [
            'amount' => round((float) $p['amount'], 2),
            'method' => $p['method'] ?? null,
            'cash_account_id' => $p['cash_account_id'] ?? null,
        ])->values()->all();
    }

    private function instruction($variants, array $lines, array $items): string
    {
        return collect(array_values($items))->map(fn ($it, $i) => $this->label($variants[$it['product_variant_id']]).' x '.$lines[$i]['qty'])->implode("\n");
    }

    private function label(ProductVariant $v): string
    {
        return trim(($v->product?->name ?? '').' '.($v->variant_name ?? '')) ?: ($v->sku ?: "#{$v->id}");
    }
}
