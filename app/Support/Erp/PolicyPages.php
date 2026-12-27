<?php

namespace App\Support\Erp;

use App\Models\BusinessSetting;

/** The shop's own wording for its rules. A page exists only once the owner has written it. */
class PolicyPages
{
    public const PAGES = ['terms', 'refund', 'delivery'];

    public static function get(string $page): string
    {
        return (string) (BusinessSetting::firstWhere('key', "storefront.policy.$page")?->value['text'] ?? '');
    }

    public static function save(string $page, string $text): void
    {
        BusinessSetting::updateOrCreate(['key' => "storefront.policy.$page"], ['value' => ['text' => $text]]);
    }

    /** @return string[] */
    public static function published(): array
    {
        return array_values(array_filter(self::PAGES, fn ($p) => trim(self::get($p)) !== ''));
    }
}
