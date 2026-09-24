<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

class MoveDropService
{
    public function configured(): bool
    {
        return filled(config('services.movedrop.base_url'));
    }

    public function categories(int $page = 1, int $perPage = 100): array
    {
        if (! $this->configured()) {
            return [];
        }

        return $this->request()
            ->get('/categories', ['page' => $page, 'per_page' => $perPage])
            ->throw()
            ->json();
    }

    public function products(?string $categoryId = null, int $page = 1, int $perPage = 24): array
    {
        if (! $this->configured()) {
            return [];
        }

        $query = array_filter([
            'category_id' => $categoryId,
            'category' => $categoryId,
            'page' => $page,
            'per_page' => $perPage,
        ], fn ($value) => filled($value));

        return $this->request()
            ->get('/products', $query)
            ->throw()
            ->json();
    }

    public function markedUpProducts(?string $categoryId = null): array
    {
        $rawProducts = $this->extractList($this->products($categoryId));

        return collect($rawProducts)
            ->map(fn (array $product) => $this->normalizeProduct($product))
            ->values()
            ->all();
    }

    public function normalizedCategories(): array
    {
        return collect($this->extractList($this->categories()))
            ->map(fn (array $category) => [
                'id' => (string) Arr::get($category, 'id', Arr::get($category, 'slug', Arr::get($category, 'name'))),
                'name' => (string) Arr::get($category, 'name', 'Untitled category'),
            ])
            ->filter(fn (array $category) => filled($category['id']))
            ->values()
            ->all();
    }

    public function markupPercent(float $price): float
    {
        if ($price >= (float) config('services.movedrop.high_price_threshold')) {
            return (float) config('services.movedrop.markup_high');
        }

        if ($price >= (float) config('services.movedrop.mid_price_threshold')) {
            return (float) config('services.movedrop.markup_mid');
        }

        return (float) config('services.movedrop.markup_low');
    }

    public function applyMarkup(float $value, float $productPrice): float
    {
        $percent = $this->markupPercent($productPrice);

        return round($value * (1 + ($percent / 100)), 2);
    }

    private function normalizeProduct(array $product): array
    {
        $basePrice = (float) Arr::get($product, 'sale_price', Arr::get($product, 'price', Arr::get($product, 'regular_price', 0)));
        $delivery = (float) Arr::get($product, 'delivery_charge', Arr::get($product, 'shipping_charge', 0));
        $localDelivery = (float) Arr::get($product, 'local_delivery_charge', Arr::get($product, 'local_delivery', 0));
        $markup = $this->markupPercent($basePrice);

        $variations = collect(Arr::get($product, 'variations', []))
            ->map(function (array $variation) use ($basePrice) {
                $variationPrice = (float) Arr::get($variation, 'sale_price', Arr::get($variation, 'price', Arr::get($variation, 'regular_price', $basePrice)));

                return [
                    'id' => (string) Arr::get($variation, 'id', Arr::get($variation, 'variation_id', Arr::get($variation, 'sku'))),
                    'sku' => Arr::get($variation, 'sku'),
                    'name' => Arr::get($variation, 'name', Arr::get($variation, 'variant_name')),
                    'stock' => (int) Arr::get($variation, 'stock_quantity', Arr::get($variation, 'stock', 0)),
                    'movedrop_price' => $variationPrice,
                    'customer_price' => $this->applyMarkup($variationPrice, $variationPrice),
                ];
            })
            ->values()
            ->all();

        $image = Arr::get($product, 'image', Arr::get($product, 'images.0'));

        if (is_array($image)) {
            $image = Arr::get($image, 'src', Arr::get($image, 'url'));
        }

        return [
            'id' => (string) Arr::get($product, 'id', Arr::get($product, 'product_id', Arr::get($product, 'sku'))),
            'sku' => Arr::get($product, 'sku'),
            'title' => (string) Arr::get($product, 'title', Arr::get($product, 'name', 'Untitled product')),
            'description' => Arr::get($product, 'description'),
            'image' => is_string($image) ? $image : null,
            'stock' => (int) Arr::get($product, 'stock_quantity', Arr::get($product, 'stock', 0)),
            'movedrop_price' => $basePrice,
            'customer_price' => $this->applyMarkup($basePrice, $basePrice),
            'delivery_charge' => $this->applyMarkup($delivery, $basePrice),
            'local_delivery_charge' => $this->applyMarkup($localDelivery, $basePrice),
            'markup_percent' => $markup,
            'variations' => $variations,
        ];
    }

    private function extractList(array $payload): array
    {
        $list = Arr::get($payload, 'data', $payload);

        if (isset($list['data']) && is_array($list['data'])) {
            $list = $list['data'];
        }

        if (isset($list['categories']) && is_array($list['categories'])) {
            $list = $list['categories'];
        }

        if (isset($list['products']) && is_array($list['products'])) {
            $list = $list['products'];
        }

        return is_array($list) ? array_values($list) : [];
    }

    private function request(): PendingRequest
    {
        $request = Http::acceptJson()
            ->baseUrl(rtrim((string) config('services.movedrop.base_url'), '/'))
            ->timeout(20);

        if (filled(config('services.movedrop.api_token'))) {
            $request = $request->withToken((string) config('services.movedrop.api_token'));
        }

        return $request;
    }
}
