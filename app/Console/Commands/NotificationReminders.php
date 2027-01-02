<?php

namespace App\Console\Commands;

use App\Models\WebOrder;
use App\Services\Push\Notify;
use Illuminate\Console\Command;

class NotificationReminders extends Command
{
    /** How long before an order expires the reminder goes. */
    private const WARN_HOURS = 3;

    protected $signature = 'notifications:reminders';

    protected $description = 'Remind shoppers whose payment time is ending, and staff of orders about to expire unchecked';

    public function handle(): int
    {
        $ending = fn () => WebOrder::holding()->where('hold_expires_at', '<=', now()->addHours(self::WARN_HOURS));

        // Unpaid: the shopper still owes a screenshot. Everything else waits for staff.
        $unpaid = fn ($q) => $q->where('payment_method', '!=', 'cod')->whereDoesntHave('proofs');

        foreach ($ending()->whereNull('shopper_reminded_at')->where($unpaid)->get() as $order) {
            $order->update(['shopper_reminded_at' => now()]);
            Notify::order($order, 'pay_window');
        }
        foreach ($ending()->whereNull('staff_reminded_at')->whereNot($unpaid)->get() as $order) {
            $order->update(['staff_reminded_at' => now()]);
            Notify::staffOrder($order, 'order_expiring');
        }

        return self::SUCCESS;
    }
}
