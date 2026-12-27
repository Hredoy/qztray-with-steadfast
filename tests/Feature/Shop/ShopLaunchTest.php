<?php

namespace Tests\Feature\Shop;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopLaunchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.storefront' => true]);
    }

    public function test_a_policy_page_exists_only_once_the_owner_writes_it(): void
    {
        $this->get('/policy/refund')->assertNotFound();
        $this->get('/')->assertInertia(fn ($p) => $p->where('shopPolicies', []));

        $this->actingAs($this->superAdmin())->put('/settings/storefront', [
            'delivery_inside' => 60, 'delivery_outside' => 120, 'cod_enabled' => true,
            'policies' => ['refund' => 'Seven days.', 'terms' => '', 'other' => 'x'],
        ])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/policy/refund')->assertInertia(fn ($p) => $p->component('shop/Policy')->where('text', 'Seven days.')->where('shopPolicies', ['refund']));
        $this->get('/policy/terms')->assertNotFound();
    }

    public function test_sharing_and_search_see_only_visible_products(): void
    {
        $shown = Product::create(['name' => 'Red "Panjabi"', 'show_online' => true, 'description' => 'Soft cotton']);
        $shown->variants()->create(['sale_price' => 100, 'stock' => 1]);
        $hidden = Product::create(['name' => 'Secret']);
        $hidden->variants()->create(['sale_price' => 100, 'stock' => 1]);

        $this->get("/shop/p/{$shown->id}")->assertSee('<meta property="og:title" content="Red &quot;Panjabi&quot;">', false)->assertSee('content="Soft cotton"', false);
        $this->get('/sitemap.xml')->assertOk()->assertSee(route('shop.product', $shown->id))->assertDontSee(route('shop.product', $hidden->id));
    }
}
