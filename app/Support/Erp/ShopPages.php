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
        $slide = fn (int $n) => ['image' => "/banners/vamiro-campaign-$n.png", 'link' => '/', 'alt' => 'KawaiiCart campaign banner'];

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

            if ($b['type'] === 'banner' && ! empty($b['slides'])) {
                $titles = ['Little finds. Big smiles.', 'A little beauty, every day.', 'Cute finds for happy days.'];
                $titlesBn = ['ছোট্ট পছন্দ, বড় হাসি।', 'প্রতিদিনের সৌন্দর্য।', 'আনন্দের ছোট্ট খোঁজ।'];
                $b['slides'] = array_values(array_map(function ($slide, $index) use ($titles, $titlesBn) {
                    // Only the old placeholder art is swapped; pictures the owner uploaded stay.
                    if (str_starts_with((string) ($slide['image'] ?? ''), '/banners/banner-')) {
                        $slide['image'] = '/banners/vamiro-campaign-'.(($index % 3) + 1).'.png';
                    }
                    $slide['title'] = $slide['title'] ?? $titles[$index % 3];
                    $slide['title_bn'] = $slide['title_bn'] ?? $titlesBn[$index % 3];

                    return $slide;
                }, $b['slides'], array_keys($b['slides'])));
            }

            return $b + match ($b['type']) {
                'products' => ['products' => $catalog->latest($b['category'] ?? null, $limit)],
                'category_rows' => ['rows' => array_map(fn ($c) => $c + ['products' => $catalog->latest($c['id'], $limit)], $catalog->categories())],
                'categories' => ['categories' => $catalog->categories()],
                default => [],
            };
        })->values()->all();
    }
}
