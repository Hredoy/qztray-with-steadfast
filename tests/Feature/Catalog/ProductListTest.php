<?php

namespace Tests\Feature\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductListTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name, int $stock, array $over = [], int $reorder = 0): Product
    {
        $p = Product::create(array_merge(['name' => $name, 'status' => 'active'], $over));
        $p->variants()->delete();
        ProductVariant::create(['product_id' => $p->id, 'variant_name' => null, 'sku' => 'SKU-'.$name,
            'cost_price' => 1, 'sale_price' => 2, 'stock' => $stock, 'reorder_level' => $reorder]);

        return $p;
    }

    private function names($response): array
    {
        return collect($response->viewData('page')['props']['products']['data'])->pluck('name')->sort()->values()->all();
    }

    public function test_filters_by_category_brand_status_and_search(): void
    {
        $c = Category::create(['name' => 'Tops']);
        $b = Brand::create(['name' => 'Acme']);
        $this->product('Tee', 5, ['category_id' => $c->id, 'brand_id' => $b->id]);
        $this->product('Hat', 5, ['status' => 'inactive']);
        $u = User::factory()->create();

        $this->assertSame(['Tee'], $this->names($this->actingAs($u)->get('/products?category_id='.$c->id)));
        $this->assertSame(['Tee'], $this->names($this->actingAs($u)->get('/products?brand_id='.$b->id)));
        $this->assertSame(['Hat'], $this->names($this->actingAs($u)->get('/products?status=inactive')));
        $this->assertSame(['Hat'], $this->names($this->actingAs($u)->get('/products?search=SKU-Hat&status=all')));
        $this->assertSame(['Tee'], $this->names($this->actingAs($u)->get('/products')));
        $this->assertSame(['Hat', 'Tee'], $this->names($this->actingAs($u)->get('/products?status=all')));
    }

    public function test_filters_by_stock_state(): void
    {
        $this->product('Full', 50, [], 5);
        $this->product('Low', 3, [], 5);
        $this->product('Empty', 0, [], 5);
        $u = User::factory()->create();

        $this->assertSame(['Empty'], $this->names($this->actingAs($u)->get('/products?stock=out')));
        $this->assertSame(['Full', 'Low'], $this->names($this->actingAs($u)->get('/products?stock=in')));
        $this->assertSame(['Low'], $this->names($this->actingAs($u)->get('/products?stock=low')));
    }

    public function test_paginates_server_side(): void
    {
        foreach (range(1, 25) as $i) {
            Product::create(['name' => "P$i", 'status' => 'active']);
        }
        $r = $this->actingAs(User::factory()->create())->get('/products?page=2');
        $this->assertCount(5, $r->viewData('page')['props']['products']['data']);
        $this->assertSame(25, $r->viewData('page')['props']['products']['total']);
    }

    public function test_bulk_set_status_and_category(): void
    {
        $c = Category::create(['name' => 'Tops']);
        $a = $this->product('A', 1);
        $b = $this->product('B', 1);
        $keep = $this->product('C', 1);
        $u = User::factory()->create();

        $this->actingAs($u)->post('/products/bulk', ['ids' => [$a->id, $b->id], 'action' => 'status', 'status' => 'inactive'])->assertRedirect();
        $this->assertSame('inactive', $a->fresh()->status);
        $this->assertSame('active', $keep->fresh()->status);

        $this->actingAs($u)->post('/products/bulk', ['ids' => [$a->id, $b->id], 'action' => 'category', 'category_id' => $c->id])->assertRedirect();
        $this->assertSame($c->id, $b->fresh()->category_id);
        $this->assertNull($keep->fresh()->category_id);
    }

    public function test_bulk_validates_input(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->post('/products/bulk', ['ids' => [], 'action' => 'status'])->assertSessionHasErrors('ids');
        $p = $this->product('A', 1);
        $this->actingAs($u)->post('/products/bulk', ['ids' => [$p->id], 'action' => 'status', 'status' => 'bogus'])->assertSessionHasErrors('status');
        $this->actingAs($u)->post('/products/bulk', ['ids' => [$p->id], 'action' => 'category'])->assertSessionHasErrors('category_id');
    }

    public function test_sorts_by_whitelisted_key(): void
    {
        $b = $this->product('B', 5);
        $a = $this->product('A', 9);
        $c = $this->product('C', 1);
        $b->variants()->update(['sale_price' => 30]);
        $a->variants()->update(['sale_price' => 20]);
        $c->variants()->update(['sale_price' => 10]);
        $u = User::factory()->create();
        $order = fn ($sort) => collect($this->actingAs($u)->get('/products?sort='.$sort)->viewData('page')['props']['products']['data'])->pluck('name')->all();

        $this->assertSame(['A', 'B', 'C'], $order('name'));
        $this->assertSame(['A', 'B', 'C'], $order('stock'));
        $this->assertSame(['C', 'A', 'B'], $order('price'));
        $this->assertSame(['C', 'A', 'B'], $order('newest'));
        $this->actingAs($u)->get('/products?sort=password;drop')->assertSessionHasErrors('sort');
    }

    public function test_search_finds_a_product_by_scanned_barcode(): void
    {
        $this->product('Tee', 5)->variants()->first()->update(['barcode' => '8901234567890']);
        $this->product('Hat', 5);
        $u = User::factory()->create();

        $this->assertSame(['Tee'], $this->names($this->actingAs($u)->get('/products?search=8901234567890')));
    }
}
