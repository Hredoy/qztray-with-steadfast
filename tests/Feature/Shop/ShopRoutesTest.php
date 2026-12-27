<?php

namespace Tests\Feature\Shop;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopRoutesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.storefront' => true]);
    }

    private function product(array $attrs = []): Product
    {
        $p = Product::create($attrs + ['name' => 'Drop', 'show_online' => true]);
        $p->variants()->create(['sale_price' => 100, 'stock' => 0]);

        return $p;
    }

    public function test_flag_off_keeps_the_welcome_page_and_hides_the_shop(): void
    {
        config(['features.storefront' => false]);
        $p = $this->product();

        $this->get('/')->assertInertia(fn ($page) => $page->component('Welcome'));
        $this->get(route('shop.product', $p->id))->assertNotFound();
    }

    public function test_home_lists_products_and_filters(): void
    {
        $c = Category::create(['name' => 'Shirts']);
        $this->product(['name' => 'Silk', 'category_id' => $c->id]);
        $this->product(['name' => 'Cotton']);

        $this->get('/')->assertInertia(fn ($page) => $page->component('shop/Home')->has('products.data', 2)->has('categories', 1));
        $this->get('/?q=sil')->assertInertia(fn ($page) => $page->has('products.data', 1)->where('filters.q', 'sil'));
        $this->get('/?category='.$c->id)->assertInertia(fn ($page) => $page->has('products.data', 1));
    }

    public function test_product_page_shows_a_visible_product_only(): void
    {
        $shown = $this->product();
        $hidden = $this->product(['show_online' => false]);

        $this->get(route('shop.product', $shown->id))->assertInertia(fn ($page) => $page->component('shop/Product')->where('product.id', $shown->id));
        $this->get(route('shop.product', $hidden->id))->assertNotFound();
    }

    public function test_guest_can_switch_language(): void
    {
        $this->post(route('shop.locale'), ['locale' => 'bn'])->assertRedirect()->assertSessionHas('locale', 'bn');
    }

    public function test_bad_query_values_do_not_error(): void
    {
        $this->get('/?category=abc')->assertStatus(302);
        $this->get('/?q='.str_repeat('a', 500))->assertStatus(302);
        $this->get('/?q[]=a')->assertStatus(302);
    }

    public function test_shop_traffic_does_not_use_up_the_delivery_form_limit(): void
    {
        for ($i = 0; $i < 31; $i++) {
            $this->get('/?category=abc');
        }

        $this->get('/d/nope')->assertNotFound();
    }
}
