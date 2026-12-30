<?php

namespace App\Services\Shop;

use App\Exceptions\NoPriceDefined;
use App\Models\Category;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\VariantPrice;
use App\Models\Warehouse;
use App\Models\WebOrder;
use App\Services\PriceResolver;
use App\Support\Erp\PreorderSettings;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * What the public may see of a product. Every array is built field by field, so cost, stock counts
 * and funder data cannot slip into a shop page.
 * shortcut: a few queries per variant on each page; batch them if the catalogue reaches hundreds of products.
 */
class ShopCatalog
{
    private const STATE_RANK = ['in_stock' => 2, 'preorder' => 1, 'out' => 0];

    public function __construct(private PriceResolver $prices) {}

    public function list(?string $search = null, ?int $categoryId = null): LengthAwarePaginator
    {
        return $this->visible()
            // '!' as the escape character behaves the same on SQLite and MySQL.
            ->when($search !== null && $search !== '', fn ($q) => $q->whereRaw("name like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%']))
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->latest('id')
            ->paginate(24)
            ->withQueryString()
            ->through(fn (Product $p) => $this->card($p, $this->variants($p)));
    }

    public function find(int $productId): ?array
    {
        $p = $this->visible()->find($productId);
        if (! $p) {
            return null;
        }
        $variants = $this->variants($p);
        $photos = ProductImage::where('product_id', $p->id)->orderBy('position')->get(['path', 'product_variant_id']);
        $paths = collect([$p->image_path])->concat($photos->pluck('path'))->filter()->unique()->values();
        $owner = $photos->pluck('product_variant_id', 'path');

        return $this->card($p, $variants) + [
            'description' => $p->description,
            'video' => $p->video_path ? $this->url($p->video_path) : null,
            'arrival_note' => $p->arrival_note,
            'images' => $paths->map(fn ($path) => $this->url($path))->all(),
            // Which variant each picture shows, so choosing one can bring its picture forward.
            'gallery' => $paths->map(fn ($path) => ['url' => $this->url($path), 'variant_id' => $owner[$path] ?? null])->all(),
            'variants' => $variants->all(),
        ];
    }

    /** Newest visible products, for a section of an owner-arranged page. */
    public function latest(?int $categoryId, int $limit): array
    {
        return $this->visible()->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->latest('id')->limit($limit)->get()->map(fn (Product $p) => $this->card($p, $this->variants($p)))->all();
    }

    /** Cards for the ids a visitor may still open. @param int[] $ids */
    public function cards(array $ids): array
    {
        return $this->visible()->whereKey($ids)->latest('id')->get()->map(fn (Product $p) => $this->card($p, $this->variants($p)))->all();
    }

    /** @return int[] every product a visitor can open */
    public function ids(): array
    {
        return $this->visible()->orderBy('id')->pluck('id')->all();
    }

    /** Categories that have at least one visible product. */
    public function categories(): array
    {
        return Category::whereIn('id', $this->visible()->whereNotNull('category_id')->select('category_id'))
            ->orderBy('name')->get()->map(function ($c) {
                // Without an uploaded picture, a product photo stands in.
                $image = $c->image_path ?: $this->visible()->where('category_id', $c->id)->latest('id')->value('image_path');

                return ['id' => $c->id, 'name' => $c->name, 'image' => $image ? $this->url($image) : null];
            })->all();
    }

    /** A variant a shopper may see and order: how many are in stock, and whether it can be pre-ordered. Null when hidden. */
    public function orderable(int $variantId): ?array
    {
        $variant = ProductVariant::sellable()->find($variantId);
        $product = $variant ? $this->visible()->find($variant->product_id) : null;
        if (! $product) {
            return null;
        }
        $price = $this->variants($product)->firstWhere('id', $variantId);

        return $price ? [
            'product_id' => $product->id,
            'name' => trim($product->name.' '.$variant->variant_name),
            'available' => max(0, $this->available($variant, Warehouse::default())),
            'preorder' => $product->online_preorder && PreorderSettings::enabled(),
        ] : null;
    }

    /** Stock on hand less what staff sales reserved and what pending web orders are waiting for. */
    private function available(ProductVariant $v, Warehouse $warehouse): int
    {
        return StockLevel::forVariant($v, $warehouse)->available() - WebOrder::heldQty($v->id);
    }

    /** Whether a visitor may see this product, and this variant of it, in the shop. */
    public function publishes(Product $product, ?ProductVariant $variant = null): bool
    {
        return ($variant === null || $variant->is_active) && $this->visible()->whereKey($product->id)->exists();
    }

    private function visible(): Builder
    {
        return Product::query()
            ->where('show_online', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'inactive'))
            ->whereHas('variants', fn ($q) => $q->where('is_active', true)->whereIn('id', VariantPrice::query()
                ->where('price_list_id', PriceList::default()?->id)->where('min_qty', '<=', 1)->where('price', '>', 0)
                ->select('product_variant_id')));
    }

    /** Active variants that have a price above zero. */
    private function variants(Product $p): Collection
    {
        $warehouse = Warehouse::default();

        return $p->variants()->sellable()->orderBy('id')->get()->map(function (ProductVariant $v) use ($p, $warehouse) {
            try {
                $price = $this->prices->resolve($v);
            } catch (NoPriceDefined) {
                return null;
            }
            if ((float) $price['unit_price'] <= 0) {
                return null;
            }

            return [
                'id' => $v->id,
                'name' => $v->variant_name,
                'price' => (float) $price['unit_price'],
                'compare_at' => (float) $price['compare_at'] > (float) $price['unit_price'] ? (float) $price['compare_at'] : null,
                'state' => match (true) {
                    $this->available($v, $warehouse) > 0 => 'in_stock',
                    $p->online_preorder && PreorderSettings::enabled() => 'preorder',
                    default => 'out',
                },
            ];
        })->filter()->values();
    }

    private function card(Product $p, Collection $variants): array
    {
        $image = $p->image_path ?: ProductImage::where('product_id', $p->id)->orderBy('position')->value('path');

        return [
            'id' => $p->id,
            'name' => $p->name,
            'image' => $image ? $this->url($image) : null,
            'price' => (float) $variants->min('price'),
            'from' => $variants->pluck('price')->unique()->count() > 1,
            // Set when there is nothing to choose, so a card can add it to the cart directly.
            'variant_id' => $variants->count() === 1 ? $variants->first()['id'] : null,
            'state' => $variants->pluck('state')->sortByDesc(fn ($s) => self::STATE_RANK[$s])->first() ?? 'out',
        ];
    }

    private function url(string $path): string
    {
        return Storage::disk('public')->url($path);
    }
}
