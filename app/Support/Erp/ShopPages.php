<?php

namespace App\Support\Erp;

use App\Models\BusinessSetting;
use App\Services\Shop\ShopCatalog;

/** What the owner arranged in the shop editor: colour, logo, and the sections of each page. */
class ShopPages
{
    private const KEY = 'storefront.builder';

    /** Pages whose own working parts are fixed; sections go above or below them. */
    public const ZONES = ['product', 'checkout', 'order'];

    public static function defaults(): array
    {
        $slide = fn (int $n) => ['image' => "/banners/banner-$n.svg", 'link' => '/?page=1', 'alt' => 'KawaiiCart'];

        return [
            'color' => '#c2246b',
            'logo' => '/logo/kawaiicart-192.png',
            'home' => [
                ['type' => 'banner', 'slides' => [$slide(1), $slide(2), $slide(3)]],
                ['type' => 'categories'],
                ['type' => 'category_rows', 'limit' => 6],
                ['type' => 'products', 'title' => 'Latest products', 'title_bn' => 'নতুন পণ্য', 'category' => null, 'limit' => 12],
            ],
            'product' => [], 'checkout' => [], 'order' => [],
            'pages' => [],
        ];
    }

    public static function get(): array
    {
        return array_replace(self::defaults(), BusinessSetting::firstWhere('key', self::KEY)?->value ?? []);
    }

    public static function save(array $site): void
    {
        BusinessSetting::updateOrCreate(['key' => self::KEY], ['value' => $site]);
    }

    public static function page(string $slug): ?array
    {
        return collect(self::get()['pages'])->firstWhere('slug', $slug);
    }

    /** Drops hidden sections and fills the product sections with what a visitor may see. */
    public static function render(array $blocks, ShopCatalog $catalog): array
    {
        return collect($blocks)->reject(fn ($b) => $b['hidden'] ?? false)->map(function ($b) use ($catalog) {
            $limit = (int) ($b['limit'] ?? 12);

            return $b + match ($b['type']) {
                'products' => ['products' => $catalog->latest($b['category'] ?? null, $limit)],
                'category_rows' => ['rows' => array_map(fn ($c) => $c + ['products' => $catalog->latest($c['id'], $limit)], $catalog->categories())],
                'categories' => ['categories' => $catalog->categories()],
                default => [],
            };
        })->values()->all();
    }
}
