<?php

namespace App\Services\Sales;

use App\Models\Customer;
use App\Models\ProductVariant;
use App\Services\PriceResolver;
use App\Support\Erp\TaxSettings;
use InvalidArgumentException;

/**
 * Single source of sale money. The TypeScript twin is resources/js/lib/saleTotals.ts; both are
 * asserted against tests/fixtures/sale-totals-cases.json, so keep the two algorithms identical.
 *
 * Pipeline (all math in integer paisa, so there is no float drift):
 *  1. unit price (explicit, or PriceResolver for variant_id) -> gross = unit * qty
 *  2. line discount (fixed or percent, capped at gross)
 *  3. order discount (fixed or percent of the post-line-discount sum, capped) allocated across lines
 *     proportionally (largest remainder, ties to the earlier line) so each line's tax stays correct
 *  4. tax per line on what is left: exclusive adds rate on top; inclusive extracts it (amount*r/(100+r)).
 *     Rate = line tax_rate override, else the default rate. Prices are tax-inclusive when inclusive.
 *  5. delivery added last (untaxed).
 * Rounding: each derived amount (percent discount, tax) is rounded half-up to 2 dp (0.005 -> 0.01) at
 * the line, then lines are summed; input money is rounded half-up to paisa. Output money = "12.34" strings.
 * line.total = net + tax, AFTER line and allocated order discount; grand_total = Σ line.total + delivery
 *  = subtotal - discount_total (+ tax_total when exclusive) + delivery_charge.
 */
class SaleTotalsCalculator
{
    /**
     * @param  array{lines: list<array>, order_discount?: ?array, delivery_charge?: float|int|string}  $input  line: variant_id|unit_price, qty, discount?{type,value}, tax_rate?
     * @param  array{rate: float, inclusive: bool}|null  $tax  defaults to TaxSettings::default()
     */
    public function calculate(array $input, ?Customer $customer = null, ?array $tax = null): array
    {
        foreach ($input['lines'] ?? [] as $i => $l) {
            if (! isset($l['unit_price'])) {
                $variant = ProductVariant::findOrFail($l['variant_id'] ?? 0);
                $input['lines'][$i]['unit_price'] = app(PriceResolver::class)->resolve($variant, (int) ($l['qty'] ?? 1), $customer)['unit_price'];
            }
        }

        return self::compute($input, $tax ?? TaxSettings::default());
    }

    /** Pure: every line already has unit_price. */
    public static function compute(array $input, array $tax): array
    {
        $raw = $input['lines'] ?? [];
        if ($raw === []) {
            throw new InvalidArgumentException('At least one line is required');
        }
        $inclusive = (bool) $tax['inclusive'];
        $delivery = self::cents($input['delivery_charge'] ?? 0);

        $lines = [];
        foreach ($raw as $l) {
            $qty = $l['qty'] ?? 0;
            if (! is_numeric($qty) || $qty < 1 || floor($qty) != $qty) {
                throw new InvalidArgumentException('qty must be a positive integer');
            }
            $qty = (int) $qty;
            $unit = self::cents($l['unit_price'] ?? null);
            $gross = $unit * $qty;
            $disc = self::discount($l['discount'] ?? null, $gross);
            $rate = $l['tax_rate'] ?? $tax['rate'];
            if (! is_numeric($rate) || $rate < 0) {
                throw new InvalidArgumentException('tax rate must be >= 0');
            }
            $lines[] = ['unit' => $unit, 'qty' => $qty, 'gross' => $gross, 'disc' => $disc, 'amt' => $gross - $disc, 'bp' => self::bp($rate)];
        }

        $sum = array_sum(array_column($lines, 'amt'));
        $orderDisc = self::discount($input['order_discount'] ?? null, $sum);
        $alloc = self::allocate($orderDisc, array_column($lines, 'amt'));

        $out = [];
        $t = ['subtotal' => 0, 'discount' => $orderDisc, 'tax' => 0, 'total' => 0];
        foreach ($lines as $i => $l) {
            $amt = $l['amt'] - $alloc[$i];
            if ($inclusive) {
                $tax1 = self::halfUp($amt * $l['bp'], 10000 + $l['bp']);
                $net = $amt - $tax1;
            } else {
                $tax1 = self::halfUp($amt * $l['bp'], 10000);
                $net = $amt;
            }
            $total = $net + $tax1;
            $t['subtotal'] += $l['gross'];
            $t['discount'] += $l['disc'];
            $t['tax'] += $tax1;
            $t['total'] += $total;
            $out[] = [
                'unit_price' => self::fmt($l['unit']), 'qty' => $l['qty'], 'discount' => self::fmt($l['disc']),
                'order_discount' => self::fmt($alloc[$i]), 'net' => self::fmt($net), 'tax' => self::fmt($tax1), 'total' => self::fmt($total),
            ];
        }

        return [
            'lines' => $out,
            'subtotal' => self::fmt($t['subtotal']),
            'discount_total' => self::fmt($t['discount']),
            'tax_total' => self::fmt($t['tax']),
            'delivery_charge' => self::fmt($delivery),
            'grand_total' => self::fmt($t['total'] + $delivery),
        ];
    }

    /** Half-up to paisa; the 1e-9 nudge makes 0.005*100 = 0.49999.. land on 1. Mirrors toCents() in saleTotals.ts. */
    private static function cents(mixed $v): int
    {
        if (! is_numeric($v) || $v < 0) {
            throw new InvalidArgumentException('amount must be a number >= 0');
        }

        return (int) floor($v * 100 + 0.5 + 1e-9);
    }

    private static function bp(float|int|string $pct): int
    {
        return (int) floor($pct * 100 + 0.5 + 1e-9);
    }

    private static function halfUp(int $n, int $d): int
    {
        return intdiv(2 * $n + $d, 2 * $d);
    }

    private static function discount(?array $d, int $base): int
    {
        if (! $d || ! isset($d['value'])) {
            return 0;
        }
        $amount = match ($d['type'] ?? null) {
            'fixed' => self::cents($d['value']),
            'percent' => self::halfUp($base * self::bp(is_numeric($d['value']) && $d['value'] >= 0 ? $d['value'] : throw new InvalidArgumentException('discount must be >= 0')), 10000),
            default => throw new InvalidArgumentException('discount type must be fixed or percent'),
        };

        return min($amount, $base);
    }

    /** Largest-remainder split of $total over $weights (sums exactly to $total; ties go to the earlier line). */
    private static function allocate(int $total, array $weights): array
    {
        $w = array_sum($weights);
        $res = array_fill(0, count($weights), 0);
        if ($total === 0 || $w === 0) {
            return $res;
        }
        $rem = [];
        foreach ($weights as $i => $x) {
            $res[$i] = intdiv($total * $x, $w);
            $rem[$i] = ($total * $x) % $w;
        }
        $left = $total - array_sum($res);
        $order = array_keys($rem);
        usort($order, fn ($a, $b) => $rem[$b] <=> $rem[$a] ?: $a <=> $b);
        foreach (array_slice($order, 0, $left) as $i) {
            $res[$i]++;
        }

        return $res;
    }

    private static function fmt(int $c): string
    {
        return intdiv($c, 100).'.'.str_pad((string) ($c % 100), 2, '0', STR_PAD_LEFT);
    }
}
