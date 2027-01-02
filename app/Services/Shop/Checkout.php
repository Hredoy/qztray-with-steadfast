<?php

namespace App\Services\Shop;

use App\Http\Controllers\InboxController;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Models\WebOrder;
use App\Services\Push\Notify;
use App\Services\Sales\SaleCreator;
use App\Support\Erp\CheckoutSettings;
use App\Support\Erp\PreorderSettings;
use App\Support\Erp\TaxSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Turns a cart into a pending web order. The browser only says which variants and how many;
 * every price comes from the same preview the staff sale form uses, so approval matches it.
 */
class Checkout
{
    private const MAX_OPEN_ORDERS = 3;

    private const MAX_OPEN_ORDERS_PER_IP = 10;

    private const SCREENSHOT = ['image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=8000,max_height=8000', 'max:5120'];

    public function __construct(private ShopCatalog $catalog, private SaleCreator $sales) {}

    /** One rule set for the website and the customer app. */
    public static function itemRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.variant_id' => ['required', 'integer', 'distinct'],
            'items.*.qty' => ['required', 'integer', 'between:1,10'],
            'zone' => ['required', 'in:inside,outside'],
            'coupon' => ['nullable', 'string', 'max:40'],
        ];
    }

    public static function orderRules(): array
    {
        return self::itemRules() + [
            'client_key' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => self::phoneRules(),
            // Together these must fit the invoice's 255-character address.
            'address' => ['required', 'string', 'max:150'],
            'thana' => ['nullable', 'string', 'max:50'],
            'district' => ['nullable', 'string', 'max:50'],
            'payment_method' => ['required', Rule::in(CheckoutSettings::methods())],
            'trx_id' => ['nullable', 'string', 'max:40'],
            'sender' => ['nullable', 'string', 'max:20'],
            'screenshot' => ['nullable', ...self::SCREENSHOT],
        ];
    }

    public static function paymentRules(): array
    {
        return [
            'payment_method' => ['required', Rule::in(array_diff(CheckoutSettings::methods(), ['cod']))],
            'trx_id' => ['nullable', 'string', 'max:40'],
            'sender' => ['nullable', 'string', 'max:20'],
            'screenshot' => ['required', ...self::SCREENSHOT],
        ];
    }

    public static function phoneRules(): array
    {
        return ['bail', 'required', 'string', 'max:20', fn ($a, $v, $fail) => InboxController::canonicalPhone((string) $v) !== null ?: $fail(__('Enter a phone number with 10 to 15 digits.'))];
    }

    /** @param array<int, array{variant_id: int|string, qty: int|string}> $items */
    public function quote(array $items, string $zone, ?string $coupon = null): array
    {
        $items = array_values($items);
        $lines = [];
        $errors = [];
        $type = null;
        foreach ($items as $i => $item) {
            $found = $this->catalog->orderable((int) $item['variant_id']);
            $kind = match (true) {
                ! $found => null,
                $found['available'] > 0 => 'normal',
                $found['preorder'] => 'preorder',
                default => null,
            };
            if (! $kind) {
                $errors["items.$i.qty"] = $found ? __('Out of stock.') : __('This item is not available.');
            } elseif ($kind === 'normal' && (int) $item['qty'] > $found['available']) {
                $errors["items.$i.qty"] = __('Only :n left.', ['n' => $found['available']]);
            } elseif ($type && $type !== $kind) {
                // An invoice is either a sale or a pre-order, never both.
                $errors["items.$i.qty"] = __('Order pre-order items separately from in-stock items.');
            } else {
                $type = $kind;
                $lines[] = ['variant_id' => (int) $item['variant_id'], 'product_id' => $found['product_id'], 'name' => $found['name'], 'qty' => (int) $item['qty']];
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $settings = CheckoutSettings::get();
        $priced = $this->sales->preview([
            'items' => array_map(fn ($l) => ['product_variant_id' => $l['variant_id'], 'qty' => $l['qty']], $lines),
            'delivery_charge' => $settings[$zone === 'inside' ? 'delivery_inside' : 'delivery_outside'],
            'coupons' => $coupon ? [$coupon] : [],
        ], null);
        if ($coupon && collect($priced['promotions']['coupons'])->contains('valid', false)) {
            throw ValidationException::withMessages(['coupon' => __('This coupon cannot be used.')]);
        }

        $totals = $priced['totals'];
        foreach ($lines as $i => &$line) {
            $line['unit_price'] = (float) $totals['lines'][$i]['unit_price'];
            $line['line_total'] = (float) $totals['lines'][$i]['total'];
        }
        unset($line);

        $grand = (float) $totals['grand_total'];
        $percent = PreorderSettings::get()['deposit_min_percent'];
        // Whole taka, so it can be sent from a phone. No minimum set means the customer pays in full.
        $deposit = $type === 'preorder' ? ($percent > 0 ? min($grand, ceil(round($grand * $percent / 100, 2))) : $grand) : null;

        return [
            'type' => $type,
            'deposit' => $deposit,
            'preorder_cod' => $type === 'preorder' && PreorderSettings::get()['allow_cod'],
            'lines' => $lines,
            'subtotal' => (float) $totals['subtotal'],
            'discount_total' => (float) $totals['discount_total'],
            'tax_total' => (float) $totals['tax_total'],
            'delivery_charge' => (float) $totals['delivery_charge'],
            'total' => (float) $totals['grand_total'],
            'pricing' => [
                'lines' => array_map(fn ($l, $out) => ['variant_id' => $l['variant_id'], 'qty' => $l['qty'], 'unit_price' => $out['unit_price'], 'discount' => $out['discount']], $lines, $totals['lines']),
                'order_discount' => round(array_sum(array_column($totals['lines'], 'order_discount')), 2),
                'delivery_charge' => $totals['delivery_charge'],
                'tax' => TaxSettings::default(),
                'promotions' => $priced['promotions']['applied'],
                'deposit' => $deposit,
            ],
        ];
    }

    private function assertOpenOrderLimit(string $phone, ?string $ip): void
    {
        if (WebOrder::holding()->where('phone_key', self::phoneKey($phone))->count() >= self::MAX_OPEN_ORDERS) {
            throw ValidationException::withMessages(['phone' => __('You already have :n orders waiting. Please wait until we check them.', ['n' => self::MAX_OPEN_ORDERS])]);
        }
        // Higher than the phone limit: mobile networks put many shoppers behind one address.
        if ($ip && WebOrder::holding()->where('ip', $ip)->count() >= self::MAX_OPEN_ORDERS_PER_IP) {
            throw ValidationException::withMessages(['phone' => __('Too many orders are waiting from your connection. Please try again later.')]);
        }
    }

    /** The last ten digits, so +880, 00880, 0 and no prefix are all one number. */
    public static function phoneKey(string $phone): string
    {
        return substr(preg_replace('/\D/', '', $phone), -10);
    }

    /** The secret link is derived from the browser's one-off key, so a repeated submit finds the same order. */
    public static function token(string $clientKey): string
    {
        return substr(hash_hmac('sha256', $clientKey, config('app.key')), 0, 40);
    }

    public function place(array $data, ?UploadedFile $screenshot): string
    {
        $token = self::token($data['client_key']);
        if (WebOrder::where('client_key', $data['client_key'])->exists()) {
            return $token;
        }

        // Read these before the transaction: MySQL freezes its view at the first plain read, so the locks must come first inside it.
        $warehouse = Warehouse::default()->id;
        $ids = ProductVariant::whereKey(collect($data['items'])->pluck('variant_id')->all())->orderBy('id')->pluck('id');

        $created = null;
        try {
            // One checkout at a time per number, or parallel submits would all pass the open-order limit.
            Cache::lock('checkout-phone:'.self::phoneKey($data['phone']), 30)->block(10, function () use ($data, $screenshot, $token, $warehouse, $ids, &$created) {
                // A retry that waited here for the first request must not fail the stock or open-order checks.
                if (WebOrder::where('client_key', $data['client_key'])->exists()) {
                    return;
                }
                DB::transaction(function () use ($data, $screenshot, $token, $warehouse, $ids, &$created) {
                    // Lock the stock rows first so two checkouts cannot both take the last piece.
                    $ids->each(fn ($id) => StockLevel::lockFor($id, $warehouse));
                    // Likewise, two checkouts must not both take the last use of a limited coupon.
                    Promotion::whereNotNull('usage_limit')->orderBy('id')->lockForUpdate()->get();
                    $this->assertOpenOrderLimit($data['phone'], $data['ip'] ?? null);
                    $quote = $this->quote($data['items'], $data['zone'], $data['coupon'] ?? null);

                    if ($quote['type'] === 'preorder' && $data['payment_method'] === 'cod') {
                        if (! $quote['preorder_cod']) {
                            throw ValidationException::withMessages(['payment_method' => __('Pre-orders need a deposit, so cash on delivery is not available.')]);
                        }
                        $quote['deposit'] = $quote['pricing']['deposit'] = 0;
                    }

                    $order = WebOrder::create([
                        'type' => $quote['type'],
                        'client_key' => $data['client_key'], 'token_hash' => hash('sha256', $token),
                        'name' => $data['name'], 'phone' => $data['phone'], 'address' => $data['address'], 'thana' => $data['thana'] ?? '', 'district' => $data['district'] ?? '',
                        'zone' => $data['zone'], 'payment_method' => $data['payment_method'], 'coupon' => $data['coupon'] ?? null,
                        'subtotal' => $quote['subtotal'], 'discount_total' => $quote['discount_total'], 'tax_total' => $quote['tax_total'],
                        'delivery_charge' => $quote['delivery_charge'], 'total' => $quote['total'], 'pricing' => $quote['pricing'],
                        'hold_expires_at' => now()->addHours(WebOrder::HOLD_HOURS),
                        'phone_key' => self::phoneKey($data['phone']), 'ip' => $data['ip'] ?? null, 'account_id' => $data['account_id'] ?? null,
                    ]);
                    $order->update(['number' => sprintf('WEB-%06d', $order->id)]);
                    $created = $order;
                    foreach ($quote['lines'] as $l) {
                        $order->items()->create(['product_variant_id' => $l['variant_id'], 'name' => $l['name'], 'qty' => $l['qty'], 'unit_price' => $l['unit_price'], 'line_total' => $l['line_total']]);
                    }

                    if ($screenshot && $data['payment_method'] !== 'cod') {
                        // Private disk: only staff may ever see a payment screenshot.
                        $path = \App\Support\Images::store($screenshot, 'payment-proofs', 'local', 2000, 88, 'screenshot');
                        $order->proofs()->create([
                            'path' => $path, 'file_hash' => hash_file('sha256', $screenshot->getRealPath()), 'method' => $data['payment_method'],
                            'trx_id' => $data['trx_id'] ?? null, 'sender' => $data['sender'] ?? null, 'claimed_amount' => $quote['deposit'] ?? $quote['total'],
                        ]);
                    }
                });
            });
        } catch (UniqueConstraintViolationException) {
            // The same submit arrived twice at once; the other one made the order.
            $created = null;
        }

        if ($created) {
            Notify::order($created, 'order_received');
            Notify::staffOrder($created, 'web_order');
            $created->proofs()->exists() && Notify::staffOrder($created, 'payment_proof');
        }

        return $token;
    }
}
