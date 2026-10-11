<?php

namespace App\Services\Sales;

use App\Models\Customer;
use App\Services\Promotions\PromotionEngine;

/**
 * Day 68: line prices -> promotions -> tax and totals, in one place so the sale form preview and the stored invoice
 * cannot disagree. With no promotion applying, the calculator receives exactly what the caller sent (identical to
 * the pre-promotion behaviour); otherwise promotion money is folded into the line and order discounts as fixed amounts.
 */
class SalePricing
{
    public function __construct(private SaleTotalsCalculator $calc, private PromotionEngine $promotions) {}

    /**
     * @param  list<array>  $lines  unit_price, qty, variant_id, discount?{type,value}, tax_rate?
     * @param  array{type?:string,value?:mixed}|null  $orderDiscount  the manual order discount
     * @param  string[]  $coupons
     * @return array{totals: array, promotions: array, manual: array{lines: list<string>, order: string}}
     */
    public function price(array $lines, ?array $orderDiscount, float|int|string $delivery, ?Customer $customer = null, array $coupons = [], ?array $tax = null): array
    {
        $tax ??= \App\Support\Erp\TaxSettings::default();
        // Pass A: the manual discounts as plain money (the calculator owns the rounding rules).
        $manual = SaleTotalsCalculator::compute(['lines' => $lines, 'order_discount' => null, 'delivery_charge' => 0], $tax);
        $promo = $this->promotions->apply(
            array_map(fn ($l, $i) => ['variant_id' => $l['variant_id'], 'qty' => $l['qty'], 'unit_price' => $l['unit_price'], 'discount' => $manual['lines'][$i]['discount']], $lines, array_keys($lines)),
            ['customer' => $customer, 'coupons' => $coupons, 'delivery_charge' => $delivery],
        );

        $touches = $promo['order_discount'] > 0 || $promo['free_delivery'] || collect($promo['lines'])->contains(fn ($l) => $l['discount'] > 0);
        if (! $touches) {
            $totals = SaleTotalsCalculator::compute(['lines' => $lines, 'order_discount' => $orderDiscount, 'delivery_charge' => $delivery], $tax);
        } else {
            $final = [];
            foreach ($lines as $i => $l) {
                $money = round((float) $manual['lines'][$i]['discount'] + $promo['lines'][$i]['discount'], 2);
                $final[] = ['discount' => $money > 0 ? ['type' => 'fixed', 'value' => $money] : null] + $l;
            }
            // Manual order discount keeps its meaning (a percentage is of what the lines leave), then promotion order money joins it.
            $afterLines = SaleTotalsCalculator::compute(['lines' => $final, 'order_discount' => null, 'delivery_charge' => 0], $tax);
            $afterNet = (float) $afterLines['subtotal'] - (float) $afterLines['discount_total'];
            $manualOrder = $this->orderMoney($orderDiscount, $afterNet);
            $order = round($manualOrder + $promo['order_discount'], 2);
            $totals = SaleTotalsCalculator::compute([
                'lines' => $final,
                'order_discount' => $order > 0 ? ['type' => 'fixed', 'value' => $order] : null,
                'delivery_charge' => $promo['free_delivery'] ? 0 : $delivery,
            ], $tax);
        }

        return ['totals' => $totals, 'promotions' => $promo, 'manual' => ['lines' => array_column($manual['lines'], 'discount'), 'order' => $orderDiscount ? (string) ($orderDiscount['value'] ?? 0) : '0']];
    }

    /** Money value of a manual order discount against a base amount. */
    public function orderMoney(?array $d, float $base): float
    {
        if (! $d || ! isset($d['value']) || (float) $d['value'] <= 0) {
            return 0.0;
        }
        $m = ($d['type'] ?? 'fixed') === 'percent' ? round($base * (float) $d['value'] / 100, 2) : (float) $d['value'];

        return min($m, max(0, $base));
    }
}
