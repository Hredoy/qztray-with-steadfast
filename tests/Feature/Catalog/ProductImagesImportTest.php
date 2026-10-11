<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ProductImagesImportTest extends TestCase
{
    use RefreshDatabase;

    private const H = ['sku', 'name', 'sale_price', 'cost_price', 'reorder_level'];

    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pi').'.xlsx';
        $w = new Writer;
        $w->openToFile($path);
        foreach ($rows as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->close();

        return new UploadedFile($path, 'p.xlsx', null, null, true);
    }

    public function test_multi_image_upload_with_variant_mapping_and_validation(): void
    {
        Storage::fake('public');
        $u = User::factory()->create();
        $v = ProductVariant::factory()->create();
        $p = $v->product;

        $this->actingAs($u)->post("/products/{$p->id}/images", [
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')],
            'product_variant_id' => $v->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, ProductImage::where('product_id', $p->id)->where('product_variant_id', $v->id)->count());
        Storage::disk('public')->assertExists(ProductImage::first()->path);

        $this->actingAs($u)->post("/products/{$p->id}/images", ['images' => [UploadedFile::fake()->create('x.pdf', 10)]])
            ->assertSessionHasErrors('images.0');
        $other = ProductVariant::factory()->create();
        $this->actingAs($u)->post("/products/{$p->id}/images", ['images' => [UploadedFile::fake()->image('c.jpg')], 'product_variant_id' => $other->id])
            ->assertSessionHasErrors('product_variant_id');

        $img = ProductImage::first();
        $this->actingAs($u)->delete("/products/{$p->id}/images/{$img->id}")->assertRedirect();
        $this->assertDatabaseMissing('product_images', ['id' => $img->id]);
        Storage::disk('public')->assertMissing($img->path);
    }

    public function test_export_downloads_xlsx(): void
    {
        ProductVariant::factory()->create(['sku' => 'EX-1']);
        $this->actingAs(User::factory()->create())->get('/products/export')->assertOk();
    }

    public function test_good_file_previews_then_applies_create_and_update_by_sku(): void
    {
        $u = User::factory()->create();
        $v = ProductVariant::factory()->create(['sku' => 'OLD-1', 'sale_price' => 100]);
        $file = $this->xlsx([self::H, ['OLD-1', 'Renamed', 150, 60, 3], ['NEW-1', 'বাংলা পণ্য', 200, 80, 0]]);

        $this->actingAs($u)->post('/products/import/preview', ['file' => $file])->assertRedirect();
        $preview = session('preview');
        $this->assertSame([], $preview['errors']);
        $this->assertSame(1, $preview['create']);
        $this->assertSame(1, $preview['update']);
        $this->assertDatabaseMissing('product_variants', ['sku' => 'NEW-1']);

        $this->actingAs($u)->post('/products/import/apply', ['token' => $preview['token']])->assertRedirect();
        $this->assertEquals(150, $v->fresh()->sale_price);
        $this->assertSame('Renamed', $v->product->fresh()->name);
        $this->assertSame('বাংলা পণ্য', ProductVariant::firstWhere('sku', 'NEW-1')->product->name);
    }

    public function test_bad_rows_reject_whole_file_and_write_nothing(): void
    {
        $u = User::factory()->create();
        $v = ProductVariant::factory()->create(['sku' => 'OLD-1', 'sale_price' => 100]);
        $cases = [
            'wrong headers' => [['sku', 'title'], ['A', 'B']],
            'duplicate sku' => [self::H, ['D-1', 'A', 1, 1, 1], ['D-1', 'B', 1, 1, 1]],
            'blank qty' => [self::H, ['OLD-1', 'X', 999, 1, ''], ['N-2', 'Y', 1, 1, 1]],
            'decimal qty' => [self::H, ['N-3', 'Y', 1, 1, 1.5]],
            'bad price' => [self::H, ['N-4', 'Y', 'abc', 1, 1]],
        ];
        foreach ($cases as $label => $rows) {
            $this->actingAs($u)->post('/products/import/preview', ['file' => $this->xlsx($rows)]);
            $preview = session('preview');
            $this->assertNotEmpty($preview['errors'], $label);
            $this->assertNull($preview['token'], $label);
        }
        $this->actingAs($u)->post('/products/import/apply', ['token' => 'nope'])->assertSessionHasErrors('token');
        $this->assertEquals(100, $v->fresh()->sale_price);
        $this->assertSame(1, ProductVariant::count());
    }

    public function test_five_thousand_rows_import(): void
    {
        $u = User::factory()->create();
        $rows = [self::H];
        for ($i = 0; $i < 5000; $i++) {
            $rows[] = ["BULK-$i", "P $i", 10, 5, 1];
        }
        $this->actingAs($u)->post('/products/import/preview', ['file' => $this->xlsx($rows)]);
        $preview = session('preview');
        $this->assertSame([], $preview['errors']);
        $this->actingAs($u)->post('/products/import/apply', ['token' => $preview['token']]);
        $this->assertSame(5000, ProductVariant::count());
        $this->assertSame(5000, Product::count());
    }
}
