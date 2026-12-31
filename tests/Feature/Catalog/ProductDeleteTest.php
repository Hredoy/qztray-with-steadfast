<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function make(User $u, array $extra = []): Product
    {
        $name = 'P'.uniqid();
        $this->actingAs($u)->post('/products', ['name' => $name, 'cost_price' => 5, 'sale_price' => 9, 'force_create' => true] + $extra);

        return Product::firstWhere('name', $name);
    }

    public function test_unused_product_is_deleted_with_its_photos_and_used_one_is_archived(): void
    {
        Storage::fake('public');
        $admin = $this->superAdmin();
        $unused = $this->make($admin, ['images' => [UploadedFile::fake()->image('a.jpg')]]);
        $used = $this->make($admin, ['opening_stock' => 3]);
        $this->assertNotEmpty(Storage::disk('public')->allFiles('products'));

        $this->actingAs($admin)->post('/products/bulk', ['ids' => [$unused->id, $used->id], 'action' => 'delete'])->assertRedirect();

        $this->assertNull(Product::find($unused->id));
        $this->assertSame([], Storage::disk('public')->allFiles('products'));
        $this->assertSame('inactive', $used->fresh()->status);
        $this->assertSame(3, (int) $used->variants()->first()->stock);
    }

    public function test_a_product_with_price_history_is_archived(): void
    {
        $admin = $this->superAdmin();
        $p = $this->make($admin);
        DB::table('price_changes')->insert([
            'product_variant_id' => $p->variants()->value('id'), 'price_list_id' => DB::table('price_lists')->value('id'),
            'old_price' => 9, 'new_price' => 10, 'source' => 'manual', 'created_at' => now(),
        ]);

        $this->actingAs($admin)->post('/products/bulk', ['ids' => [$p->id], 'action' => 'delete']);

        $this->assertSame('inactive', $p->fresh()->status);
    }

    public function test_staff_without_catalog_permission_cannot_delete(): void
    {
        $p = $this->make($this->superAdmin());

        $this->actingAs(User::factory()->create())
            ->post('/products/bulk', ['ids' => [$p->id], 'action' => 'delete'])->assertForbidden();

        $this->assertNotNull($p->fresh());
    }
}
