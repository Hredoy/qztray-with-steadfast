<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Every automatic notification: what happened (a type below) plus the values for its sentence.
 * No names, phone numbers or addresses: the text shows on lock screens.
 */
class Notice extends Notification implements ShouldQueue
{
    use Queueable;

    // One try: a repeated notification is worse than a missed one.
    public int $tries = 1;

    public bool $deleteWhenMissingModels = true;

    /** type => [channel, title, body, lock-screen body where it differs]. Bangla is in lang/bn.json. */
    public const TYPES = [
        // Shoppers
        'order_received' => ['orders', 'Order received', 'We got your order :number and will check it soon.'],
        'order_approved' => ['orders', 'Order confirmed', 'Your order :number is confirmed.'],
        'order_rejected' => ['orders', 'Order not accepted', 'Your order :number was not accepted. Reason: :reason', 'Your order :number was not accepted. Open it to see why.'],
        'booked' => ['orders', 'Parcel booked', 'Your order :number is booked with the courier.'],
        'delivered' => ['orders', 'Delivered', 'Your order :number was delivered.'],
        'returned' => ['orders', 'Parcel returned', 'The parcel for order :number was returned.'],
        'pay_window' => ['payments', 'Payment time is ending', 'Send the payment for order :number before it expires.'],
        'payment_accepted' => ['payments', 'Payment accepted', 'We accepted your payment for order :number.'],
        'payment_rejected' => ['payments', 'Payment not accepted', 'Your payment for order :number was not accepted. Reason: :reason', 'Your payment for order :number was not accepted. Open it to see why.'],
        'balance_due' => ['payments', 'Balance due', 'Order :number still has :amount Tk to pay.'],
        'preorder_ready' => ['stock', 'Your pre-order has arrived', 'Order :number is ready.'],
        'back_in_stock' => ['stock', 'Back in stock', ':name is back in stock.'],
        // Staff
        'web_order' => ['web_orders', 'New web order', ':number is waiting.'],
        'order_expiring' => ['web_orders', 'Order expiring soon', ':number has not been checked yet.'],
        'courier_return' => ['web_orders', 'Courier return', 'The parcel for :number came back.'],
        'payment_proof' => ['payments', 'Payment to check', 'New payment screenshot for :number.'],
        'inbox_message' => ['inbox', 'New inbox message', 'Open the inbox to read it.'],
        'followups' => ['followups', 'Inbox follow-ups', 'Follow-ups due today: :count'],
        'low_stock' => ['followups', 'Low stock', 'Items running low: :count'],
    ];

    /**
     * @param  array<string, scalar>  $params
     * @param  array<string, mixed>  $data  where a tap leads: url, and for staff orderId / conversationId
     */
    public function __construct(public string $type, public array $params = [], public array $data = [])
    {
        // Text a staff member typed may hold a phone number.
        isset($this->params['reason']) && $this->params['reason'] = preg_replace('/\+?\d[\d\s\-]{6,}\d/', '…', (string) $this->params['reason']);
        $this->afterCommit();
    }

    public function channel(): string
    {
        return self::TYPES[$this->type][0];
    }

    /** @return array{0: string, 1: string} */
    public function text(?string $locale = null, bool $push = false): array
    {
        return self::render($this->type, $this->params, $locale, $push);
    }

    public static function render(string $type, array $params, ?string $locale = null, bool $push = false): array
    {
        [, $title, $body] = self::TYPES[$type];
        // Typed by a person, a reason may hold anything: it stays behind the tap.
        $body = $push ? (self::TYPES[$type][3] ?? $body) : $body;

        return [__($title, [], $locale), __($body, $params, $locale)];
    }

    public function via(object $notifiable): array
    {
        // A guest device has no account to keep a list on.
        return $notifiable instanceof \App\Models\PushToken ? [FcmChannel::class] : ['database', FcmChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => $this->type, 'params' => $this->params, 'data' => $this->data];
    }
}
