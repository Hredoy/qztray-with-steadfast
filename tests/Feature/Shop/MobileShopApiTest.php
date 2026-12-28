<?php

namespace Tests\Feature\Shop;

use App\Models\Product;
use App\Support\Erp\ShopPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileShopApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.storefront' => true]);
        $this->superAdmin()->apiTokens()->create(['name' => 't', 'token_hash' => hash('sha256', 'tok')]);
    }

    public function test_the_app_can_edit_a_product_and_its_price_reaches_the_shop(): void
    {
        $product = Product::create(['name' => 'Tint']);
        $v = $product->variants()->create(['sale_price' => 100, 'stock' => 1]);

        $this->withToken('tok')->getJson("/api/mobile/products/{$product->id}")->assertOk()->assertJsonPath('data.variants.0.sale_price', 100);
        $this->withToken('tok')->putJson("/api/mobile/products/{$product->id}", ['name' => 'Lip Tint', 'show_online' => true, 'variants' => [['id' => $v->id, 'sale_price' => 250]]])
            ->assertOk()->assertJsonPath('data.name', 'Lip Tint');
        $this->get("/shop/p/{$product->id}")->assertInertia(fn ($p) => $p->where('product.price', 250));
    }

    public function test_the_app_can_rearrange_the_shop(): void
    {
        $site = $this->withToken('tok')->getJson('/api/mobile/shop-editor')->assertOk()->json('site');
        $site['home'] = array_reverse($site['home']);
        $this->withToken('tok')->putJson('/api/mobile/shop-editor', $site)->assertOk();
        $this->assertSame('products', ShopPages::get()['home'][0]['type']);
    }
}
