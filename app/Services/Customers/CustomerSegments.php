<?php

namespace App\Services\Customers;

use App\Models\Customer;
use Carbon\CarbonInterface;

/**
 * Days 70 and 72: a simple, explainable RFM badge from the cached stats (recency of last order, order count, spend).
 * It reads only columns on the customer row, so segments over thousands of customers stay one query.
 *
 *  none     never ordered
 *  new      first order within 30 days
 *  champion 5+ orders, ordered in the last 60 days
 *  loyal    3+ orders, ordered in the last 120 days
 *  at_risk  2+ orders but quiet for 121-365 days
 *  lost     no order for over a year
 *  regular  everyone else
 */
class CustomerSegments
{
    public const ALL = ['champion', 'loyal', 'new', 'regular', 'at_risk', 'lost', 'none'];

    public function for(Customer $c, ?CarbonInterface $now = null): string
    {
        $now ??= now();
        if ((int) $c->orders_count === 0 || ! $c->last_order_at) {
            return 'none';
        }
        $recency = (int) $c->last_order_at->diffInDays($now, true);
        $orders = (int) $c->orders_count;

        return match (true) {
            $recency > 365 => 'lost',
            $orders >= 5 && $recency <= 60 => 'champion',
            $orders >= 3 && $recency <= 120 => 'loyal',
            $orders === 1 && $c->first_order_at && $c->first_order_at->diffInDays($now, true) <= 30 => 'new',
            $orders >= 2 && $recency > 120 => 'at_risk',
            default => 'regular',
        };
    }
}
