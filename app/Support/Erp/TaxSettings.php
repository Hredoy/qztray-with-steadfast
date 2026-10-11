<?php

namespace App\Support\Erp;

use App\Models\BusinessSetting;

class TaxSettings
{
    private const KEY = 'tax.default';

    /** @return array{rate: float, inclusive: bool} */
    public static function default(): array
    {
        $v = BusinessSetting::firstWhere('key', self::KEY)?->value ?? [];

        return ['rate' => (float) ($v['rate'] ?? 0), 'inclusive' => (bool) ($v['inclusive'] ?? false)];
    }

    public static function save(float $rate, bool $inclusive): void
    {
        // value column is a string; the model's array cast JSON-encodes it.
        BusinessSetting::updateOrCreate(['key' => self::KEY], ['value' => compact('rate', 'inclusive')]);
    }
}
