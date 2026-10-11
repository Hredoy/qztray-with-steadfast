<?php

namespace App\Services\Customers;

use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;

/**
 * Day 72: WhatsApp payment reminders for customers with open dues. The app builds the wa.me link and records that a
 * reminder was prepared (so staff can see who was nudged and when); the message is sent from the staff member's own
 * WhatsApp, there is no API integration.
 */
class DueReminders
{
    public const KEY = 'receivables.reminder';

    public const DEFAULT_TEMPLATE = "Hello {name}, this is a friendly reminder that ৳{due} is still due on {invoices}. Please pay at your earliest convenience. Thank you!";

    public static function template(): string
    {
        $v = BusinessSetting::firstWhere('key', self::KEY)?->value;

        return is_array($v) && ! empty($v['template']) ? (string) $v['template'] : self::DEFAULT_TEMPLATE;
    }

    public static function saveTemplate(string $template): void
    {
        BusinessSetting::updateOrCreate(['key' => self::KEY], ['value' => ['template' => $template]]);
    }

    /** Open invoices with a balance (same rules as the receivables list: not cancelled / returned / legacy). */
    public function openInvoices(Customer $customer)
    {
        return Invoice::where('customer_id', $customer->id)->where('due_amount', '>', 0)->where('stock_state', '!=', 'legacy')
            ->whereNotIn('fulfillment_status', ['cancelled', 'returned'])->orderBy('id')->get(['id', 'invoice_id', 'due_amount']);
    }

    /** @return array{message: string, link: string, due: float} */
    public function prepare(Customer $customer): array
    {
        $open = $this->openInvoices($customer);
        $due = round((float) $open->sum('due_amount'), 2);
        $message = strtr(self::template(), [
            '{name}' => $customer->name, '{due}' => number_format($due, 2, '.', ''),
            '{invoices}' => $open->pluck('invoice_id')->filter()->take(5)->implode(', ') ?: 'your account',
        ]);

        return ['message' => $message, 'link' => $this->link($customer->phone, $message), 'due' => $due];
    }

    /** Records the reminder; returns the link to open. Refuses when nothing is due. */
    public function send(Customer $customer, ?int $userId = null): ?array
    {
        $p = $this->prepare($customer);
        if ($p['due'] <= 0) {
            return null;
        }
        DB::table('customer_reminders')->insert(['customer_id' => $customer->id, 'channel' => 'whatsapp', 'amount_due' => $p['due'], 'message' => $p['message'], 'user_id' => $userId, 'created_at' => now()]);

        return $p;
    }

    /** @return array<int, string> customer id => last reminder timestamp */
    public function lastReminded(array $customerIds): array
    {
        return DB::table('customer_reminders')->whereIn('customer_id', $customerIds)->groupBy('customer_id')->selectRaw('customer_id, MAX(created_at) as at')->pluck('at', 'customer_id')->all();
    }

    private function link(string $phone, string $message): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        if (str_starts_with($digits, '01')) {
            $digits = '88'.$digits;
        }

        return "https://wa.me/{$digits}?text=".rawurlencode($message);
    }
}
