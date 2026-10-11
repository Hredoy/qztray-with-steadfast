<?php

namespace Tests\Feature\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Catalog\CollectionRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoriesCollectionsTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name, ?int $brand, int $stock, float $price = 100): Product
    {
        $p = Product::create(['name' => $name, 'sku' => $name, 'brand_id' => $brand]);
        $p->variants()->create(['variant_name' => 'd', 'sku' => $name.'-v', 'cost_price' => 1, 'sale_price' => $price, 'stock' => $stock]);

        return $p;
    }

    public function test_rule_brand_and_in_stock(): void
    {
        $x = Brand::create(['name' => 'X']);
        $y = Brand::create(['name' => 'Y']);
        $hit = $this->product('a', $x->id, 5);
        $this->product('b', $x->id, 0);
        $this->product('c', $y->id, 5);

        $ids = CollectionRules::query(['brand_id' => $x->id, 'in_stock' => true])->pluck('id')->all();

        $this->assertSame([$hit->id], $ids);
    }

    public function test_price_range_and_preview_endpoint(): void
    {
        $this->product('a', null, 1, 50);
        $this->product('b', null, 1, 500);
        $r = $this->actingAs(User::factory()->create())
            ->postJson('/collections/preview', ['name' => 'n', 'rules' => ['price_min' => 100]]);
        $r->assertOk()->assertJson(['count' => 1]);
    }

    public function test_collection_crud(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->post('/collections', ['name' => 'C', 'rules' => ['in_stock' => true]])->assertRedirect();
        $c = \App\Models\Collection::first();
        $this->assertTrue($c->rules['in_stock']);
        $this->actingAs($u)->get('/collections')->assertOk();
        $this->actingAs($u)->delete("/collections/{$c->id}");
        $this->assertDatabaseCount('collections', 0);
    }

    public function test_category_tree_cycle_and_delete_guards(): void
    {
        $u = User::factory()->create();
        $a = Category::create(['name' => 'A']);
        $b = Category::create(['name' => 'B', 'parent_id' => $a->id]);

        $this->actingAs($u)->get('/categories')->assertOk();
        $this->actingAs($u)->put("/categories/{$a->id}", ['name' => 'A', 'parent_id' => $b->id])->assertSessionHasErrors('parent_id');
        $this->actingAs($u)->put("/categories/{$a->id}", ['name' => 'A', 'parent_id' => $a->id])->assertSessionHasErrors('parent_id');

        $this->actingAs($u)->delete("/categories/{$a->id}")->assertSessionHasErrors('category');
        Product::create(['name' => 'p', 'sku' => 'p', 'category_id' => $b->id]);
        $this->actingAs($u)->delete("/categories/{$b->id}")->assertSessionHasErrors('category');
        Product::query()->delete();
        $this->actingAs($u)->delete("/categories/{$b->id}");
        $this->actingAs($u)->delete("/categories/{$a->id}");
        $this->assertDatabaseCount('categories', 0);
    }
}
