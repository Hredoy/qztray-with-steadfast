<?php

namespace App\Services\Customers;

use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\LoyaltyEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Day 71: points. Earned when an invoice is delivered (on what the customer actually paid for, not on points they
 * redeemed), reversed if it is later returned or cancelled, spent as a payment on a new sale. loyalty_entries is
 * the ledger; customers.loyalty_points is its cached balance, only ever changed through post().
 * Every operation is idempotent per invoice, so a webhook or a retry cannot pay points twice.
 */
class LoyaltyService
{
    private const KEY = 'loyalty.settings';

    private const DELIVERED = ['delivered', 'partial_delivered'];

    /** @return array{enabled: bool, earn_per_100: float, redeem_value: float, min_redeem_points: int, max_redeem_percent: float, earn_history: bool, tiers: list<array{name: string, min_spent: float, multiplier: float}>} */
    public static function settings(): array
    {
        $v = BusinessSetting::firstWhere('key', self::KEY)?->value ?? [];

        return [
            'enabled' => (bool) ($v['enabled'] ?? false),
            'earn_per_100' => (float) ($v['earn_per_100'] ?? 1),
            'redeem_value' => (float) ($v['redeem_value'] ?? 1),
            'min_redeem_points' => (int) ($v['min_redeem_points'] ?? 0),
            'max_redeem_percent' => (float) ($v['max_redeem_percent'] ?? 100),
            'earn_history' => (bool) ($v['earn_history'] ?? false),
            'tiers' => collect($v['tiers'] ?? [])->map(fn ($t) => ['name' => (string) $t['name'], 'min_spent' => (float) $t['min_spent'], 'multiplier' => (float) ($t['multiplier'] ?? 1)])
                ->sortBy('min_spent')->values()->all(),
        ];
    }

    public static function save(array $s): void
    {
        BusinessSetting::updateOrCreate(['key' => self::KEY], ['value' => $s]);
    }

    public static function enabled(): bool
    {
        return self::settings()['enabled'];
    }

    /** Highest tier whose spend threshold the customer has reached, or null. */
    public function tierFor(float $spent): ?array
    {
        return collect(self::settings()['tiers'])->filter(fn ($t) => $spent >= $t['min_spent'])->last();
    }

    /** Idempotent: reacts to the invoice's current state. Called whenever an invoice's status changes. */
    public function sync(Invoice $invoice): void
    {
        if (! $invoice->customer_id || ! self::enabled()) {
            return;
        }
        $status = strtolower((string) $invoice->fulfillment_status);
        $delivered = $status === 'delivered' || ($status === '' && in_array(strtolower((string) $invoice->delivery_status), self::DELIVERED, true));
        if ($delivered) {
            $this->earnOnDelivery($invoice);
        } elseif (in_array($status, ['returned', 'cancelled'], true)) {
            $this->reverseEarn($invoice);
        }
    }

    public function earnOnDelivery(Invoice $invoice): ?LoyaltyEntry
    {
        $customer = Customer::find($invoice->customer_id);
        if (! $customer || LoyaltyEntry::where(['invoice_id' => $invoice->id, 'type' => 'earn'])->exists()) {
            return null;
        }
        $s = self::settings();
        $base = max(0, (float) $invoice->grand_total - $this->redeemedValue($invoice));
        $mult = $this->tierFor((float) $customer->total_spent)['multiplier'] ?? 1.0;
        $points = (int) floor($base / 100 * $s['earn_per_100'] * $mult + 1e-9);

        return $points > 0 ? $this->post($customer, 'earn', $points, $invoice, $invoice->invoice_id) : null;
    }

    /** Takes back what a delivered order earned if it was later returned / cancelled. */
    public function reverseEarn(Invoice $invoice): ?LoyaltyEntry
    {
        $earn = LoyaltyEntry::where(['invoice_id' => $invoice->id, 'type' => 'earn'])->first();
        if (! $earn || LoyaltyEntry::where(['invoice_id' => $invoice->id, 'type' => 'reverse'])->exists()) {
            return null;
        }

        return $this->post(Customer::findOrFail($invoice->customer_id), 'reverse', -$earn->points, $invoice, $invoice->invoice_id.' returned');
    }

    /** Most points that can pay for this order, bounded by balance and the order-percent cap. */
    public function maxRedeemablePoints(Customer $customer, float $grandTotal): int
    {
        $s = self::settings();
        if (! $s['enabled'] || $s['redeem_value'] <= 0) {
            return 0;
        }
        $byCap = (int) floor($grandTotal * $s['max_redeem_percent'] / 100 / $s['redeem_value'] + 1e-9);

        return max(0, min((int) $customer->loyalty_points, $byCap));
    }

    /** Money value of redeeming $points against an order of $grandTotal; throws a validation error when it is not allowed. */
    public function quote(?Customer $customer, int $points, float $grandTotal): float
    {
        $s = self::settings();
        $fail = fn (string $m) => throw ValidationException::withMessages(['redeem_points' => $m]);
        $s['enabled'] || $fail('Loyalty points are not enabled.');
        $customer || $fail('Pick a customer to redeem points.');
        $points >= max(1, $s['min_redeem_points']) || $fail("Redeem at least {$s['min_redeem_points']} points.");
        $points <= (int) $customer->loyalty_points || $fail("The customer only has {$customer->loyalty_points} points.");
        $points <= $this->maxRedeemablePoints($customer, $grandTotal) || $fail("At most {$s['max_redeem_percent']}% of the order can be paid with points.");

        return round($points * $s['redeem_value'], 2);
    }

    public function redeem(Customer $customer, int $points, Invoice $invoice): LoyaltyEntry
    {
        return $this->post($customer, 'redeem', -$points, $invoice, $invoice->invoice_id);
    }

    public function adjust(Customer $customer, int $points, string $note): LoyaltyEntry
    {
        if ($points === 0 || ($customer->loyalty_points + $points) < 0) {
            throw ValidationException::withMessages(['points' => 'The adjustment must be non-zero and cannot take the balance below zero.']);
        }

        return $this->post($customer, 'adjust', $points, null, $note);
    }

    /** Gives points for deliveries that happened before loyalty was switched on. Returns how many invoices earned. */
    public function backfillHistory(): int
    {
        $n = 0;
        Invoice::whereNotNull('customer_id')->countsAsOrder()->orderBy('id')->each(function (Invoice $i) use (&$n) {
            $status = strtolower((string) $i->fulfillment_status);
            $delivered = $status === 'delivered' || ($status === '' && in_array(strtolower((string) $i->delivery_status), self::DELIVERED, true));
            $delivered && $this->earnOnDelivery($i) && $n++;
        });

        return $n;
    }

    private function redeemedValue(Invoice $invoice): float
    {
        return (float) $invoice->payments()->where('method', 'loyalty')->sum('amount');
    }

    private function post(Customer $customer, string $type, int $points, ?Invoice $invoice, ?string $note): LoyaltyEntry
    {
        return DB::transaction(function () use ($customer, $type, $points, $invoice, $note) {
            $locked = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $balance = (int) $locked->loyalty_points + $points;
            $locked->forceFill(['loyalty_points' => $balance])->saveQuietly();
            $customer->loyalty_points = $balance;

            return LoyaltyEntry::create([
                'customer_id' => $customer->id, 'type' => $type, 'points' => $points, 'balance_after' => $balance,
                'invoice_id' => $invoice?->id, 'note' => $note, 'user_id' => auth()->id(), 'created_at' => now(),
            ]);
        });
    }
}
