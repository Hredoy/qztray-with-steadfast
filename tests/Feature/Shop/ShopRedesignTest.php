<?php

namespace Tests\Feature\Shop;

use App\Models\CustomerAccount;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopRedesignTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.storefront' => true]);
        $this->product = Product::create(['name' => 'Mirror', 'show_online' => true]);
        $this->product->variants()->create(['variant_name' => 'Pink', 'sale_price' => 100, 'stock' => 1]);
        $this->product->variants()->create(['variant_name' => 'Blue', 'sale_price' => 100, 'stock' => 1]);
    }

    public function test_quick_view_says_which_variant_each_photo_shows(): void
    {
        $blue = $this->product->variants()->where('variant_name', 'Blue')->value('id');
        $photo = ProductImage::create(['product_id' => $this->product->id, 'path' => 'products/a.jpg', 'position' => 0]);

        $this->actingAs($this->superAdmin())->put("/products/{$this->product->id}/images/{$photo->id}", ['product_variant_id' => $blue])->assertSessionHasNoErrors();

        $this->getJson("/shop/p/{$this->product->id}/quick")->assertOk()
            ->assertJsonPath('gallery.0.variant_id', $blue)->assertJsonPath('variant_id', null)->assertJsonMissingPath('variants.0.cost_price');
        $this->getJson('/shop/p/999/quick')->assertNotFound();
    }

    public function test_a_wish_made_before_signing_in_is_saved_at_sign_up(): void
    {
        $this->post("/account/favourites/{$this->product->id}")->assertRedirect('/account/login');
        $this->post('/account/register', ['name' => 'Buyer', 'phone' => '01712345678', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1']);

        $this->assertSame([$this->product->id], CustomerAccount::firstOrFail()->favourites()->pluck('products.id')->all());
        $this->get('/')->assertInertia(fn ($p) => $p->where('shop.wishlist', [$this->product->id]));
    }
}
