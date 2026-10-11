<?php

namespace App\Services\Customers;

use App\Models\Customer;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Days 70 and 72: a simple, explainable RFM badge from the cached stats (recency of last order, order count).
 * It reads only columns on the customer row, so a segment over thousands of customers is one query. `for()` (one
 * customer) and `scope()` (a whole list) use the same cut-offs; tests assert they never disagree.
 *
 *  none     never ordered
 *  lost     last order over a year ago
 *  champion 5+ orders, ordered in the last 60 days
 *  loyal    3+ orders, ordered in the last 120 days
 *  new      exactly one order, placed in the last 30 days
 *  at_risk  2+ orders but quiet for over 120 days (and under a year)
 *  regular  everyone else
 * The first matching rule wins, in that order.
 */
class CustomerSegments
{
    public const ALL = ['champion', 'loyal', 'new', 'regular', 'at_risk', 'lost', 'none'];

    public function for(Customer $c, ?CarbonInterface $now = null): string
    {
        $now ??= now();
        $orders = (int) $c->orders_count;
        if ($orders === 0 || ! $c->last_order_at) {
            return 'none';
        }
        $last = $c->last_order_at;

        return match (true) {
            $last->lt($now->copy()->subDays(365)) => 'lost',
            $orders >= 5 && $last->gte($now->copy()->subDays(60)) => 'champion',
            $orders >= 3 && $last->gte($now->copy()->subDays(120)) => 'loyal',
            $orders === 1 && $c->first_order_at && $c->first_order_at->gte($now->copy()->subDays(30)) => 'new',
            $orders >= 2 && $last->lt($now->copy()->subDays(120)) => 'at_risk',
            default => 'regular',
        };
    }

    /** Restricts a customer query to one segment. @param  Builder<Customer>  $q */
    public function scope(Builder $q, string $segment, ?CarbonInterface $now = null): Builder
    {
        $now ??= now();
        $has = fn (Builder $b) => $b->where('orders_count', '>', 0)->whereNotNull('last_order_at');
        $rules = [
            'lost' => fn (Builder $b) => $has($b)->where('last_order_at', '<', $now->copy()->subDays(365)),
            'champion' => fn (Builder $b) => $has($b)->where('orders_count', '>=', 5)->where('last_order_at', '>=', $now->copy()->subDays(60)),
            'loyal' => fn (Builder $b) => $has($b)->where('orders_count', '>=', 3)->where('last_order_at', '>=', $now->copy()->subDays(120)),
            'new' => fn (Builder $b) => $has($b)->where('orders_count', 1)->where('first_order_at', '>=', $now->copy()->subDays(30)),
            'at_risk' => fn (Builder $b) => $has($b)->where('orders_count', '>=', 2)->where('last_order_at', '<', $now->copy()->subDays(120)),
        ];

        return match (true) {
            $segment === 'none' => $q->where(fn ($b) => $b->where('orders_count', 0)->orWhereNull('last_order_at')),
            isset($rules[$segment]) => $this->exclusive($q, $segment, $rules, $has),
            $segment === 'regular' => $q->where(function ($b) use ($rules, $has) {
                $b->where(fn ($x) => $has($x)); // has orders, and none of the named segments
                foreach (self::ALL as $name) {
                    isset($rules[$name]) && $b->whereNot(fn ($x) => $rules[$name]($x));
                }
            }),
            default => $q->whereRaw('1 = 0'),
        };
    }

    /** A segment is "its rule and none of the rules that come before it in priority order". */
    private function exclusive(Builder $q, string $segment, array $rules, \Closure $has): Builder
    {
        $order = ['lost', 'champion', 'loyal', 'new', 'at_risk'];
        $q->where(fn ($b) => $rules[$segment]($b));
        foreach (array_slice($order, 0, array_search($segment, $order, true)) as $earlier) {
            $q->whereNot(fn ($b) => $rules[$earlier]($b));
        }

        return $q;
    }

    /** @return array<string,int> customers per segment */
    public function counts(?CarbonInterface $now = null): array
    {
        return collect(self::ALL)->mapWithKeys(fn ($s) => [$s => $this->scope(Customer::query(), $s, $now)->count()])->all();
    }
}
