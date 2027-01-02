<?php

namespace App\Support\Erp;

use App\Models\BusinessSetting;

class PreorderSettings
{
    private const KEY = 'preorder.policy';

    public const REFUND_RULES = ['refund', 'credit', 'transfer'];

    /** @return array{refund_rule: string, deposit_min_percent: float, non_refundable_after_quotation: bool, allow_cod: bool} */
    public static function get(): array
    {
        $v = BusinessSetting::firstWhere('key', self::KEY)?->value ?? [];
        $rule = $v['refund_rule'] ?? 'refund';

        return [
            'refund_rule' => in_array($rule, self::REFUND_RULES, true) ? $rule : 'refund',
            'deposit_min_percent' => (float) ($v['deposit_min_percent'] ?? 0),
            'non_refundable_after_quotation' => (bool) ($v['non_refundable_after_quotation'] ?? false),
            // Online pre-orders may be placed with nothing paid now (cash on delivery).
            'allow_cod' => (bool) ($v['allow_cod'] ?? false),
        ];
    }

    public static function save(string $refundRule, float $depositMinPercent, bool $nonRefundableAfterQuotation, bool $allowCod = false): void
    {
        BusinessSetting::updateOrCreate(['key' => self::KEY], ['value' => [
            'refund_rule' => $refundRule,
            'deposit_min_percent' => $depositMinPercent,
            'non_refundable_after_quotation' => $nonRefundableAfterQuotation,
            'allow_cod' => $allowCod,
        ]]);
    }

    public static function enabled(): bool
    {
        return (bool) config('features.preorder_enabled');
    }
}
