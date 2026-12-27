<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['services.gemini.api_key' => 'test-key', 'queue.default' => 'sync']);
    }

    private function product(): Product
    {
        $product = Product::create(['name' => 'Tint']);
        $product->variants()->create(['sale_price' => 100, 'stock' => 1]);

        return $product;
    }

    public function test_an_uploaded_photo_is_cleaned_and_the_original_can_be_put_back(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode('clean')]]]]]]])]);
        $product = $this->product();
        $this->actingAs($this->superAdmin())->post("/products/{$product->id}/images", ['images' => [UploadedFile::fake()->image('a.png')]])->assertSessionHasNoErrors();

        $image = ProductImage::firstOrFail();
        $original = $image->original_path;
        $this->assertSame('done', $image->bg_status);
        $this->assertSame('clean', Storage::disk('public')->get($image->path));
        Storage::disk('public')->assertExists($original);

        $this->post("/products/{$product->id}/images/{$image->id}/original");
        $this->assertSame($original, $image->refresh()->path);
    }

    public function test_the_photo_stays_when_the_cleanup_fails(): void
    {
        Http::fake(['*' => Http::response([], 500)]);
        $product = $this->product();
        $this->actingAs($this->superAdmin())->post("/products/{$product->id}/images", ['images' => [UploadedFile::fake()->image('a.png')]]);

        $image = ProductImage::firstOrFail();
        $this->assertSame('failed', $image->bg_status);
        Storage::disk('public')->assertExists($image->path);
    }

    public function test_limits_on_how_many_and_what_kind(): void
    {
        config(['services.gemini.api_key' => '']);
        $product = $this->product();
        $this->actingAs($this->superAdmin());
        $eight = array_map(fn ($n) => UploadedFile::fake()->image("$n.jpg"), range(1, 8));
        $this->post("/products/{$product->id}/images", ['images' => $eight])->assertSessionHasNoErrors();
        $this->post("/products/{$product->id}/images", ['images' => [UploadedFile::fake()->image('9.jpg')]])->assertSessionHasErrors('images');
        $this->post("/products/{$product->id}/video", ['video' => UploadedFile::fake()->create('x.html', 1, 'text/html')])->assertSessionHasErrors('video');
        $this->post("/products/{$product->id}/video", ['video' => UploadedFile::fake()->create('v.mp4', 100, 'video/mp4')])->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists($product->refresh()->video_path);
        $this->assertSame(8, ProductImage::count());
    }

    public function test_the_app_can_upload_and_visitors_cannot(): void
    {
        config(['services.gemini.api_key' => '']);
        $product = $this->product();
        $this->postJson("/api/mobile/products/{$product->id}/images", ['images' => [UploadedFile::fake()->image('a.jpg')]])->assertUnauthorized();
        $this->post("/products/{$product->id}/images", ['images' => [UploadedFile::fake()->image('a.jpg')]])->assertRedirect('/login');
        $this->assertSame(0, ProductImage::count());
    }
}
