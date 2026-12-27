<?php

namespace App\Support\Erp;

use App\Models\BusinessSetting;

/** What the shop charges for delivery and where customers send money. A method with no number is not offered. */
class CheckoutSettings
{
    private const KEY = 'storefront.checkout';

    public const ONLINE_METHODS = ['bkash', 'nagad', 'bank'];

    /** @return array{bkash: string, nagad: string, bank: string, delivery_inside: float, delivery_outside: float, cod_enabled: bool} */
    public static function get(): array
    {
        $v = BusinessSetting::firstWhere('key', self::KEY)?->value ?? [];

        return [
            'bkash' => (string) ($v['bkash'] ?? ''),
            'nagad' => (string) ($v['nagad'] ?? ''),
            'bank' => (string) ($v['bank'] ?? ''),
            'delivery_inside' => (float) ($v['delivery_inside'] ?? 0),
            'delivery_outside' => (float) ($v['delivery_outside'] ?? 0),
            'cod_enabled' => (bool) ($v['cod_enabled'] ?? true),
        ];
    }

    public static function save(array $values): void
    {
        BusinessSetting::updateOrCreate(['key' => self::KEY], ['value' => array_merge(self::get(), array_map(fn ($x) => $x ?? '', $values))]);
    }

    /** @return string[] */
    public static function methods(): array
    {
        $s = self::get();

        return array_values(array_filter(['cod', ...self::ONLINE_METHODS], fn ($m) => $m === 'cod' ? $s['cod_enabled'] : trim($s[$m]) !== ''));
    }
}
