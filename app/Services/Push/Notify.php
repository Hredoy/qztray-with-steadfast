<?php

namespace App\Services\Push;

use App\Models\User;
use App\Models\WebOrder;
use App\Notifications\Notice;
use App\Services\Shop\Checkout;
use Illuminate\Support\Facades\Notification;

/** Who hears about what. Every entry point swallows its own errors. */
class Notify
{
    /** channel => label, per audience. */
    public const SHOPPER_CHANNELS = ['orders' => 'Orders and delivery', 'payments' => 'Payments', 'stock' => 'Back in stock and pre-orders', 'offers' => 'Offers and news'];

    public const STAFF_CHANNELS = ['web_orders' => 'Web orders', 'payments' => 'Payments to check', 'inbox' => 'Inbox messages', 'followups' => 'Follow-ups and stock'];

    /** type => permission a staff member needs to be told. */
    private const STAFF_PERMISSIONS = [
        'web_order' => 'web_orders.manage', 'order_expiring' => 'web_orders.manage', 'courier_return' => 'web_orders.manage', 'payment_proof' => 'web_orders.manage',
        'inbox_message' => 'inbox.use', 'followups' => 'inbox.use', 'low_stock' => 'inventory.manage',
    ];

    /** Marketing is off until the shopper turns it on; everything else is on until turned off. */
    public static function on(?array $prefs, string $channel): bool
    {
        return (bool) ($prefs[$channel] ?? $channel !== 'offers');
    }

    public static function orderData(WebOrder $order): array
    {
        return ['url' => '/o/'.Checkout::token($order->client_key)];
    }

    /** The shopper who placed the order: their account, plus any guest device holding the order's link. */
    public static function order(WebOrder $order, string $type, array $params = []): void
    {
        rescue(function () use ($order, $type, $params) {
            $account = $order->account_id ? \App\Models\CustomerAccount::where('active', true)->find($order->account_id) : null;
            $devices = $order->pushTokens()->whereNull('user_id')
                ->when($account, fn ($q) => $q->where(fn ($w) => $w->whereNull('customer_account_id')->orWhere('customer_account_id', '!=', $account->id)))->get();
            Notification::send($devices->when($account, fn ($c) => collect([$account])->concat($c)),
                new Notice($type, ['number' => $order->number] + $params, self::orderData($order)));
        });
    }

    public static function staff(string $type, array $params = [], array $data = []): void
    {
        rescue(function () use ($type, $params, $data) {
            $users = User::all()->filter(fn (User $u) => $u->can(self::STAFF_PERMISSIONS[$type]))->values();
            Notification::send($users, new Notice($type, $params, $data));
        });
    }

    public static function staffOrder(WebOrder $order, string $type): void
    {
        self::staff($type, ['number' => $order->number], ['url' => "/web-orders/{$order->id}", 'orderId' => $order->id]);
    }

    /** Called from the models: delivery, return, arrival and booking happen in many places. */
    public static function invoice(int $invoiceId, string $type): void
    {
        // After commit: a rolled back change must not use up the once-a-day mark.
        \Illuminate\Support\Facades\DB::afterCommit(fn () => rescue(function () use ($invoiceId, $type) {
            $order = WebOrder::where('invoice_id', $invoiceId)->first();
            if (! $order) {
                return;
            }
            // Webhooks repeat, and a booking touches both the shipment and the invoice.
            if (! \Illuminate\Support\Facades\Cache::add("notice:$type:$invoiceId", 1, 86400)) {
                return;
            }
            self::order($order, $type);
            $type === 'returned' && self::staffOrder($order, 'courier_return');
        }));
    }
}
