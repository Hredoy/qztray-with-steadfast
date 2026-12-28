<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_and_brands_take_replace_and_drop_an_image(): void
    {
        Storage::fake('public');
        $this->actingAs($this->superAdmin());

        foreach (['categories' => Category::class, 'brands' => Brand::class] as $url => $model) {
            $this->post("/$url", ['name' => 'Tint', 'image' => UploadedFile::fake()->image('a.jpg')])->assertSessionHasNoErrors();
            $row = $model::firstWhere('name', 'Tint');
            Storage::disk('public')->assertExists($first = $row->image_path);

            $this->put("/$url/{$row->id}", ['name' => 'Tints'])->assertSessionHasNoErrors();
            $this->assertSame($first, $row->refresh()->image_path);
            $this->put("/$url/{$row->id}", ['name' => 'Tints', 'image' => UploadedFile::fake()->image('b.png')])->assertSessionHasNoErrors();
            Storage::disk('public')->assertMissing($first);

            $second = $row->refresh()->image_path;
            $this->put("/$url/{$row->id}", ['name' => 'Tints', 'remove_image' => true]);
            $this->assertNull($row->refresh()->image_path);
            Storage::disk('public')->assertMissing($second);

            $this->put("/$url/{$row->id}", ['name' => 'Tints', 'image' => UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')])->assertSessionHasErrors('image');
        }
    }
}
