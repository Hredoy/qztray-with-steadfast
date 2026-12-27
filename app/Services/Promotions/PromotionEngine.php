<?php

namespace App\Services\Promotions;

use App\Models\Customer;
use App\Models\Promotion;
use App\Models\WebOrder;
use App\Models\ProductVariant;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Days 65-66: the single place promotions turn into money. Server-only; the sale form previews through the same
 * code (SalePricing), so there is no client twin to drift. All math is in integer paisa.
 *
 * Phases, each in (priority asc, id asc) order:
 *  1. line and bxgy promotions, applied to what is left of a line after the manual discount and earlier promotions
 *  2. order promotions, on the subtotal that remains
 *  3. free-delivery promotions
 * A coupon promotion (it has a code) only runs when its code is entered. stackable=false means "applies alone":
 * it skips any line another promotion already discounted and locks that line against later ones (order level:
 * it needs a clean order and locks later order promotions).
 *
 * @phpstan-type Line array{variant_id:int, qty:int, unit_price:float|int|string, discount?:float|int|string}
 */
class PromotionEngine
{
    /**
     * @param  list<array>  $lines  variant_id, qty, unit_price (money), discount? (manual line discount, money)
     * @param  array{customer?: ?Customer, coupons?: string[], delivery_charge?: float|int|string, at?: ?CarbonInterface}  $opts
     * @return array{lines: array<int, array{discount: float, applied: list<array>}>, order_discount: float, free_delivery: bool, applied: list<array>, coupons: list<array{code:string, valid:bool, reason:?string}>}
     */
    public function apply(array $lines, array $opts = []): array
    {
        $now = $opts['at'] ?? now();
        $customer = $opts['customer'] ?? null;
        $delivery = self::cents($opts['delivery_charge'] ?? 0);
        $codes = collect($opts['coupons'] ?? [])->map(fn ($c) => strtoupper(trim((string) $c)))->filter()->unique()->values();

        $L = $this->lines($lines);
        $sub0 = array_sum(array_map(fn ($l) => max(0, $l['gross'] - $l['manual']), $L));
        $promos = Promotion::with('targets')->where('active', true)->orderBy('priority')->orderBy('id')->get();

        $coupons = $codes->mapWithKeys(fn ($c) => [$c => ['code' => $c, 'valid' => false, 'reason' => 'unknown']])->all();
        $applied = [];
        $orderDiscount = 0;
        $orderLocked = false;
        $free = false;

        foreach (['line' => ['line', 'bxgy'], 'order' => ['order'], 'free' => ['free_delivery']] as $phase => $kinds) {
            foreach ($promos->whereIn('kind', $kinds) as $p) {
                $code = $p->code ? strtoupper($p->code) : null;
                if ($code && ! $codes->contains($code)) {
                    continue; // coupon not entered: invisible
                }
                $reason = $this->ineligible($p, $now, $customer);
                $amount = 0;
                if ($reason === null) {
                    [$amount, $reason] = match ($p->kind) {
                        'line' => $this->applyLine($p, $L, $sub0),
                        'bxgy' => $this->applyBxgy($p, $L),
                        'order' => $this->applyOrder($p, $L, $orderDiscount, $orderLocked, $applied),
                        'free_delivery' => $this->applyFreeDelivery($p, $L, $orderDiscount, $delivery, $free),
                    };
                }
                $code && ($coupons[$code] = ['code' => $code, 'valid' => $reason === null, 'reason' => $reason]);
                if ($reason === null && $amount > 0) {
                    $applied[] = ['promotion_id' => $p->id, 'name' => $p->name, 'kind' => $p->kind, 'amount' => $amount / 100];
                }
            }
        }

        return [
            'lines' => array_map(fn ($l) => ['discount' => $l['promo'] / 100, 'applied' => $l['applied']], $L),
            'order_discount' => $orderDiscount / 100,
            'free_delivery' => $free,
            'applied' => $applied,
            'coupons' => array_values($coupons),
        ];
    }

    /** @return list<array> normalised lines in the caller's order (keys 0..n-1) */
    private function lines(array $lines): array
    {
        $variants = ProductVariant::with('product:id,category_id,brand_id')->findMany(collect($lines)->pluck('variant_id'))->keyBy('id');
        $out = [];
        foreach (array_values($lines) as $l) {
            $v = $variants[$l['variant_id']] ?? null;
            $qty = max(1, (int) $l['qty']);
            $unit = self::cents($l['unit_price']);
            $out[] = [
                'variant_id' => (int) $l['variant_id'], 'product_id' => $v?->product_id, 'category_id' => $v?->product?->category_id, 'brand_id' => $v?->product?->brand_id,
                'qty' => $qty, 'unit' => $unit, 'gross' => $unit * $qty, 'manual' => self::cents($l['discount'] ?? 0),
                'promo' => 0, 'locked' => false, 'applied' => [],
            ];
        }

        return $out;
    }

    /** Reason this promotion cannot run now (schedule, usage limits), or null. */
    private function ineligible(Promotion $p, CarbonInterface $now, ?Customer $customer): ?string
    {
        if ($p->starts_at && $p->starts_at->gt($now)) {
            return 'not_started';
        }
        if ($p->ends_at && $p->ends_at->lt($now)) {
            return 'expired';
        }
        if ($p->usage_limit !== null && $p->redemptions()->count() + $this->heldByWebOrders($p) >= $p->usage_limit) {
            return 'usage_limit';
        }
        if ($p->per_customer_limit !== null) {
            if (! $customer || $p->redemptions()->where('customer_id', $customer->id)->count() >= $p->per_customer_limit) {
                return 'customer_limit';
            }
        }

        return null;
    }

    /** Waiting web orders were promised this discount; they count as uses until decided or expired. */
    private function heldByWebOrders(Promotion $p): int
    {
        return WebOrder::holding()->pluck('pricing')
            ->filter(fn ($pricing) => collect($pricing['promotions'] ?? [])->contains('promotion_id', $p->id))
            ->count();
    }

    private function matches(Promotion $p, array $l): bool
    {
        if ($p->scope === 'all') {
            return true;
        }
        $col = ['product' => 'product_id', 'category' => 'category_id', 'brand' => 'brand_id'][$p->scope] ?? null;

        return $col && $l[$col] !== null && $p->targets->contains(fn ($t) => $t->target_type === $p->scope && (int) $t->target_id === (int) $l[$col]);
    }

    /** @return array{0:int, 1:?string} */
    private function applyLine(Promotion $p, array &$L, int $sub0): array
    {
        if ($p->min_order_amount !== null && $sub0 < self::cents($p->min_order_amount)) {
            return [0, 'min_order'];
        }
        $cap = $p->max_discount !== null ? self::cents($p->max_discount) : PHP_INT_MAX;
        $total = 0;
        foreach ($L as $i => &$l) {
            if (! $this->matches($p, $l) || ($p->min_qty !== null && $l['qty'] < $p->min_qty) || $l['locked'] || (! $p->stackable && $l['promo'] > 0)) {
                continue;
            }
            $base = max(0, $l['gross'] - $l['manual'] - $l['promo']);
            $d = $p->value_type === 'percent' ? (int) round($base * (float) $p->value / 100) : self::cents($p->value) * $l['qty'];
            $d = min($d, $base, $cap - $total);
            if ($d <= 0) {
                continue;
            }
            $this->credit($l, $p, $d);
            $total += $d;
        }

        return $total > 0 ? [$total, null] : [0, 'not_applicable'];
    }

    /** Buy X get Y: of every X+Y matching units the Y cheapest get `value`% off (100 = free). */
    private function applyBxgy(Promotion $p, array &$L): array
    {
        $buy = (int) $p->buy_qty;
        $get = (int) $p->get_qty;
        if ($buy < 1 || $get < 1) {
            return [0, 'not_applicable'];
        }
        $idx = array_keys(array_filter($L, fn ($l) => $this->matches($p, $l) && ! $l['locked']));
        if (! $p->stackable && array_filter($idx, fn ($i) => $L[$i]['promo'] > 0)) {
            return [0, 'not_applicable'];
        }
        $units = [];
        foreach ($idx as $i) {
            $net = max(0, $L[$i]['gross'] - $L[$i]['manual'] - $L[$i]['promo']);
            for ($u = 0; $u < $L[$i]['qty']; $u++) {
                $units[] = [$i, $net / $L[$i]['qty']];
            }
        }
        $free = intdiv(count($units), $buy + $get) * $get;
        if ($free < 1) {
            return [0, 'not_applicable'];
        }
        usort($units, fn ($a, $b) => $a[1] <=> $b[1]); // cheapest units are the free ones
        $pct = (float) $p->value > 0 ? (float) $p->value : 100.0;
        $cap = $p->max_discount !== null ? self::cents($p->max_discount) : PHP_INT_MAX;
        $per = [];
        $total = 0;
        foreach (array_slice($units, 0, $free) as [$i, $unitNet]) {
            $d = min((int) round($unitNet * $pct / 100), $cap - $total);
            $per[$i] = ($per[$i] ?? 0) + $d;
            $total += $d;
        }
        foreach ($per as $i => $d) {
            $d = min($d, max(0, $L[$i]['gross'] - $L[$i]['manual'] - $L[$i]['promo']));
            $d > 0 && $this->credit($L[$i], $p, $d);
            $L[$i]['locked'] = $L[$i]['locked'] || ! $p->stackable;
        }

        return $total > 0 ? [$total, null] : [0, 'not_applicable'];
    }

    private function applyOrder(Promotion $p, array $L, int &$orderDiscount, bool &$locked, array $applied): array
    {
        if ($locked || (! $p->stackable && ($orderDiscount > 0 || $applied))) {
            return [0, 'not_applicable'];
        }
        $sub = $this->subtotal($L) - $orderDiscount;
        if ($sub <= 0 || ($p->min_order_amount !== null && $sub < self::cents($p->min_order_amount))) {
            return [0, 'min_order'];
        }
        $d = $p->value_type === 'percent' ? (int) round($sub * (float) $p->value / 100) : self::cents($p->value);
        $d = min($d, $sub, $p->max_discount !== null ? self::cents($p->max_discount) : PHP_INT_MAX);
        if ($d <= 0) {
            return [0, 'not_applicable'];
        }
        $orderDiscount += $d;
        $locked = ! $p->stackable;

        return [$d, null];
    }

    private function applyFreeDelivery(Promotion $p, array $L, int $orderDiscount, int $delivery, bool &$free): array
    {
        $sub = $this->subtotal($L) - $orderDiscount;
        if ($p->min_order_amount !== null && $sub < self::cents($p->min_order_amount)) {
            return [0, 'min_order'];
        }
        if ($delivery <= 0 || $free) {
            return [0, $free ? null : 'not_applicable'];
        }
        $free = true;

        return [$delivery, null];
    }

    private function subtotal(array $L): int
    {
        return array_sum(array_map(fn ($l) => max(0, $l['gross'] - $l['manual'] - $l['promo']), $L));
    }

    private function credit(array &$l, Promotion $p, int $cents): void
    {
        $l['promo'] += $cents;
        $l['applied'][] = ['promotion_id' => $p->id, 'name' => $p->name, 'amount' => $cents / 100];
        $l['locked'] = $l['locked'] || ! $p->stackable;
    }

    private static function cents(mixed $v): int
    {
        return (int) round(((float) $v) * 100);
    }
}
