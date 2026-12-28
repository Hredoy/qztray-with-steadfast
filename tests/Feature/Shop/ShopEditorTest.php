<?php

namespace Tests\Feature\Shop;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopEditorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.storefront' => true]);
    }

    private function site(array $over = []): array
    {
        return $over + ['color' => '#880e4f', 'logo' => null, 'home' => [], 'product' => [], 'checkout' => [], 'order' => [], 'pages' => []];
    }

    public function test_the_default_front_page_has_banners_and_a_row_per_category(): void
    {
        $category = Category::create(['name' => 'Lips']);
        Product::create(['name' => 'Tint', 'show_online' => true, 'category_id' => $category->id])->variants()->create(['sale_price' => 100, 'stock' => 1]);

        $this->get('/')->assertInertia(fn ($p) => $p->where('blocks.0.type', 'banner')->where('blocks.0.slides.0.image', '/banners/vamiro-campaign-1.png')
            ->where('blocks.2.rows.0.products.0.name', 'Tint')->where('shop.color', '#c2246b'));
        $this->get("/?category={$category->id}")->assertInertia(fn ($p) => $p->where('blocks', [])->has('products.data', 1));
    }

    public function test_what_the_owner_arranges_is_what_visitors_see(): void
    {
        $text = ['type' => 'text', 'title' => 'Hello'];
        $this->actingAs($this->superAdmin())->put('/settings/shop-editor', $this->site([
            'home' => [['type' => 'text', 'title' => 'Secret', 'hidden' => true], $text],
            'checkout' => [['type' => 'text', 'title' => 'Read me']],
            'pages' => [['slug' => 'about', 'title' => 'About us', 'blocks' => [$text]]],
        ]))->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/')->assertInertia(fn ($p) => $p->has('blocks', 1)->where('blocks.0.title', 'Hello')->where('shop.pages.0.slug', 'about'));
        $this->get('/pages/about')->assertInertia(fn ($p) => $p->component('shop/Page')->where('blocks.0.title', 'Hello'));
        $this->get('/pages/missing')->assertNotFound();
        config(['features.storefront_checkout' => true]);
        $this->get('/checkout')->assertInertia(fn ($p) => $p->where('shop.zone.0.title', 'Read me'));
    }

    public function test_unsafe_links_pictures_and_pale_colours_are_refused(): void
    {
        $this->actingAs($this->superAdmin());
        foreach (['javascript:alert(1)', '//evil.example', '/\\evil.example', 'data:text/html,x'] as $link) {
            $this->put('/settings/shop-editor', $this->site(['home' => [['type' => 'text', 'link' => $link]]]))->assertSessionHasErrors('home.0.link');
        }
        $this->put('/settings/shop-editor', $this->site(['home' => [['type' => 'image', 'image' => 'https://evil.example/x.png']]]))->assertSessionHasErrors('home.0.image');
        $this->put('/settings/shop-editor', $this->site(['color' => '#ffee00']))->assertSessionHasErrors('color');

        Storage::fake('public');
        $this->postJson('/settings/shop-editor/image', ['image' => UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')])->assertStatus(422);
        $url = $this->postJson('/settings/shop-editor/image', ['image' => UploadedFile::fake()->image('b.jpg')])->assertOk()->json('url');
        $this->assertStringStartsWith('/storage/shop/', $url);
        $this->put('/settings/shop-editor', $this->site(['home' => [['type' => 'banner', 'slides' => [['image' => $url]]]]]))->assertSessionHasNoErrors();
    }

    public function test_only_staff_who_manage_settings_can_edit(): void
    {
        $this->get('/settings/shop-editor')->assertRedirect('/login');
    }
}
