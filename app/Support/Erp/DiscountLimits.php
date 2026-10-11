<?php

namespace App\Support\Erp;

use App\Models\BusinessSetting;
use App\Models\User;

/**
 * Day 68: how much manual discount a role may give on a sale, as a percentage of the line (or of the order for the
 * order discount). A user takes the highest limit among their roles; roles without an entry use the default; a super
 * admin is unlimited. The default of 100 means "no limit", so nothing changes until the owner sets one.
 */
class DiscountLimits
{
    private const KEY = 'sales.discount_limits';

    /** @return array{default_max_percent: float, roles: array<string, float>} role name => max percent */
    public static function get(): array
    {
        $v = BusinessSetting::firstWhere('key', self::KEY)?->value ?? [];

        return [
            'default_max_percent' => (float) ($v['default_max_percent'] ?? 100),
            'roles' => collect($v['roles'] ?? [])->map(fn ($p) => (float) $p)->all(),
        ];
    }

    /** @param  array<string, float|int|string>  $roles */
    public static function save(float $default, array $roles): void
    {
        BusinessSetting::updateOrCreate(['key' => self::KEY], ['value' => [
            'default_max_percent' => $default,
            'roles' => collect($roles)->filter(fn ($p) => $p !== null && $p !== '')->map(fn ($p) => (float) $p)->all(),
        ]]);
    }

    public static function maxPercentFor(?User $user): float
    {
        if (! $user || $user->isSuperAdmin()) {
            return 100.0;
        }
        $limits = self::get();
        $names = $user->roles()->pluck('name');
        if ($names->isEmpty()) {
            return $limits['default_max_percent'];
        }

        return (float) $names->map(fn ($n) => $limits['roles'][$n] ?? $limits['default_max_percent'])->max();
    }
}
