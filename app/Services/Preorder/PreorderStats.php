<?php

namespace App\Services\Preorder;

use App\Models\Invoice;
use App\Models\PreorderDemand;
use App\Services\Sales\InvoiceFulfillment;

/** Day 64: the numbers behind the dashboard card (and, later, the pre-order reports). Deposits are a customer liability, not revenue. */
class PreorderStats
{
    /** @return array{deposits_held: float, open_preorders: int, awaiting_purchase: int, awaiting_arrival: int, ready_to_ship: int, oldest_days: ?int} */
    public function summary(): array
    {
        $open = Invoice::where('sale_type', 'preorder')->whereIn('fulfillment_status', InvoiceFulfillment::PREORDER_STATES);
        $units = fn (array $statuses) => (int) PreorderDemand::whereIn('status', $statuses)->selectRaw('COALESCE(SUM(qty - qty_allocated), 0) as n')->value('n');
        $oldest = (clone $open)->min('created_at');

        return [
            'deposits_held' => round((float) (clone $open)->sum('paid_amount'), 2),
            'open_preorders' => (clone $open)->count(),
            'awaiting_purchase' => $units([PreorderDemand::OPEN, PreorderDemand::QUOTED]),
            'awaiting_arrival' => $units([PreorderDemand::ORDERED, PreorderDemand::PARTIAL]),
            'ready_to_ship' => (clone $open)->where('fulfillment_status', InvoiceFulfillment::READY)->count(),
            'oldest_days' => $oldest ? (int) now()->diffInDays($oldest, true) : null,
        ];
    }
}
