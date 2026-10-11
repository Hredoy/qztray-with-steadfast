<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\Invoice;

/**
 * Day 69: the cached order stats on a customer (orders_count, total_spent, first/last order). They are derived data:
 * Invoice saves call refresh(), and erp:backfill-customers rebuilds them from scratch.
 * An order counts unless it was cancelled or returned; money counts only once recognised (a pre-order's deposit
 * is not spend until it is delivered).
 */
class CustomerStats
{
    public function refresh(int|Customer|null $customer): void
    {
        $id = $customer instanceof Customer ? $customer->id : $customer;
        if (! $id) {
            return;
        }
        $orders = Invoice::where('customer_id', $id)->countsAsOrder();

        Customer::whereKey($id)->update([
            'orders_count' => (clone $orders)->count(),
            'total_spent' => round((float) (clone $orders)->revenueRecognised()->sum('grand_total'), 2),
            'first_order_at' => (clone $orders)->min('created_at'),
            'last_order_at' => (clone $orders)->max('created_at'),
        ]);
    }
}
