<?php

namespace Tests\Feature\Shop;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Services\Shop\ShopCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.preorder_enabled' => true]);
    }

    private function product(array $attrs = [], int $price = 100, int $onHand = 0, bool $active = true): Product
    {
        $p = Product::create($attrs + ['name' => 'Drop', 'show_online' => true]);
        $this->variant($p, $price, $onHand, 0, $active);

        return $p;
    }

    private function variant(Product $p, int $price, int $onHand = 0, int $reserved = 0, bool $active = true): ProductVariant
    {
        $v = $p->variants()->create(['sale_price' => $price, 'cost_price' => 40, 'last_cost' => 40, 'stock' => $onHand, 'is_active' => $active]);
        StockLevel::lockFor($v->id, Warehouse::default()->id);
        StockLevel::where('product_variant_id', $v->id)->update(['on_hand' => $onHand, 'reserved' => $reserved]);

        return $v;
    }

    private function catalog(): ShopCatalog
    {
        return app(ShopCatalog::class);
    }

    public function test_only_online_sellable_priced_products_are_listed(): void
    {
        $shown = $this->product();
        $hidden = [
            $this->product(['show_online' => false]),
            $this->product(['status' => 'inactive']),
            $this->product(active: false),
            $this->product(price: 0),
        ];

        $this->assertSame(1, $this->catalog()->list()->total());
        $this->assertSame($shown->id, $this->catalog()->find($shown->id)['id']);
        foreach ($hidden as $p) {
            $this->assertNull($this->catalog()->find($p->id));
        }
    }

    public function test_variant_state_follows_stock_and_preorder_settings(): void
    {
        $p = Product::create(['name' => 'Drop', 'show_online' => true, 'online_preorder' => true]);
        $v = $this->variant($p, 100, 2, 2);
        $state = fn () => $this->catalog()->find($p->id)['variants'][0]['state'];

        $this->assertSame('preorder', $state());
        config(['features.preorder_enabled' => false]);
        $this->assertSame('out', $state());
        StockLevel::where('product_variant_id', $v->id)->update(['on_hand' => 3]);
        $this->assertSame('in_stock', $state());
    }

    public function test_card_shows_lowest_price_and_best_state(): void
    {
        $p = Product::create(['name' => 'Drop', 'show_online' => true]);
        $this->variant($p, 150, 5);
        $this->variant($p, 100, 0);

        $card = $this->catalog()->list()->items()[0];
        $this->assertSame(100.0, $card['price']);
        $this->assertTrue($card['from']);
        $this->assertSame('in_stock', $card['state']);
    }

    public function test_search_treats_wildcards_literally(): void
    {
        $this->product(['name' => '100% Cotton']);
        $this->product(['name' => 'Silk']);

        $this->assertSame(['100% Cotton'], array_column($this->catalog()->list('%')->items(), 'name'));
        $this->assertSame(0, $this->catalog()->list('_')->total());
        $this->assertSame(1, $this->catalog()->list('sil')->total());
    }

    public function test_category_filter_and_category_list(): void
    {
        $shirts = Category::create(['name' => 'Shirts']);
        Category::create(['name' => 'Empty']);
        $this->product(['category_id' => $shirts->id]);
        $this->product();

        $this->assertSame(1, $this->catalog()->list(categoryId: $shirts->id)->total());
        $this->assertSame([['id' => $shirts->id, 'name' => 'Shirts', 'image' => null]], $this->catalog()->categories());
    }

    public function test_image_falls_back_to_the_gallery(): void
    {
        $p = $this->product();
        $this->assertNull($this->catalog()->find($p->id)['image']);

        ProductImage::create(['product_id' => $p->id, 'path' => 'products/a.jpg']);
        $this->assertStringEndsWith('/storage/products/a.jpg', $this->catalog()->find($p->id)['image']);
    }

    public function test_no_internal_fields_leak(): void
    {
        $data = $this->catalog()->find($this->product(onHand: 3)->id);
        $keys = [];
        array_walk_recursive($data, function ($value, $key) use (&$keys) {
            $keys[] = (string) $key;
        });

        foreach ($keys as $key) {
            $this->assertDoesNotMatchRegularExpression('/cost|stock|funder|on_hand|reserved|sku|barcode/', $key);
        }
    }
}
