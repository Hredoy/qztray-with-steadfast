<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\User;
use App\Models\VariantPrice;
use App\Support\Images;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ImagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_upload_is_kept_as_a_smaller_webp(): void
    {
        Storage::fake('public');

        $path = Images::store(UploadedFile::fake()->image('big.jpg', 3000, 1500), 'products');

        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame([1600, 800, IMAGETYPE_WEBP], array_slice(getimagesizefromstring(Storage::disk('public')->get($path)), 0, 3));
    }

    public function test_a_picture_is_served_at_the_width_asked_for(): void
    {
        Storage::fake('public');
        $path = Images::store(UploadedFile::fake()->image('a.png', 800, 800), 'products');

        $response = $this->get("/img/256/$path")->assertOk()->assertHeader('Content-Type', 'image/webp');

        $this->assertSame(256, getimagesize($response->baseResponse->getFile()->getPathname())[0]);
        $this->assertEmpty($response->headers->getCookies());
        $this->get("/img/256/$path?jpg=1")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_only_listed_widths_and_public_pictures_are_served(): void
    {
        Storage::fake('public');
        $path = Images::store(UploadedFile::fake()->image('a.png', 300, 300), 'products');

        $this->get("/img/257/$path")->assertNotFound();
        $this->get('/img/256/logo/../../.env.png')->assertNotFound();
        $this->get('/img/256/nothing.jpg')->assertNotFound();
    }

    public function test_old_pictures_are_converted_and_the_originals_made_private(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Storage::disk('public')->put('brands/old.png', UploadedFile::fake()->image('old.png', 100, 100)->getContent());
        $brand = \App\Models\Brand::create(['name' => 'Acme']);
        $brand->forceFill(['image_path' => 'brands/old.png'])->save();

        Storage::disk('public')->put('products/orphan.jpg', 'left behind');

        $this->artisan('images:webp')->assertSuccessful();

        $this->assertSame('brands/old.webp', $brand->fresh()->image_path);
        Storage::disk('public')->assertExists('brands/old.webp');
        Storage::disk('public')->assertMissing('brands/old.png');
        Storage::disk('local')->assertExists(['pre-webp/brands/old.png', 'pre-webp/products/orphan.jpg']);
        Storage::disk('public')->assertMissing('products/orphan.jpg');
    }

    public function test_a_picture_claiming_a_huge_size_is_not_opened(): void
    {
        $header = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 10000, 10000)."\x08\x02\0\0\0\0\0\0\0";

        $this->assertNull(Images::encode($header, 100, 100));
        $this->expectException(ValidationException::class);
        Images::store(UploadedFile::fake()->createWithContent('huge.png', $header), 'products');
    }

    public function test_a_line_can_ask_for_its_products_picture_and_visitors_only_see_published_ones(): void
    {
        $product = Product::create(['name' => 'Mirror', 'sku' => 'M-1']);
        $product->forceFill(['image_path' => 'products/a.webp', 'show_online' => false])->save();
        $variant = $product->variants()->first() ?? $product->variants()->create(['variant_name' => 'Pink', 'sku' => 'M-1-P']);

        $this->get("/photo/96?variant={$variant->id}")->assertNotFound();

        // Published means what the catalogue means: priced, active, and the shop switched on.
        config(['features.storefront' => true]);
        $product->forceFill(['show_online' => true])->save();
        $this->get("/photo/96?variant={$variant->id}")->assertNotFound();
        $variant->forceFill(['sale_price' => 100])->save();
        VariantPrice::updateOrCreate(['product_variant_id' => $variant->id, 'price_list_id' => PriceList::default()->id, 'min_qty' => 1], ['price' => 100]);
        $this->get("/photo/96?variant={$variant->id}")->assertRedirect('/img/96/products/a.webp');
        $variant->forceFill(['is_active' => false])->save();
        $this->get("/photo/96?variant={$variant->id}")->assertNotFound();

        // An app token works until it has sat unused for 60 days.
        $token = ApiToken::create(['user_id' => User::factory()->create()->id, 'name' => 'phone', 'token_hash' => hash('sha256', 'abc'), 'last_used_at' => now()->subDays(61)]);
        $this->withToken('abc')->get("/photo/96?variant={$variant->id}")->assertNotFound();
        $token->update(['last_used_at' => now()]);
        $this->withToken('abc')->get("/photo/96?variant={$variant->id}")->assertRedirect('/img/96/products/a.webp');
        $this->withoutToken();

        $this->actingAs(User::factory()->create());
        $this->get("/photo/96?variant={$variant->id}")->assertRedirect('/img/96/products/a.webp');
        $this->get('/photo/96?sku=M-1')->assertRedirect('/img/96/products/a.webp');
        $this->get('/photo/96?sku=nothing')->assertNotFound();
    }
}
