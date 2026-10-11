<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductLookupTest extends TestCase
{
    use RefreshDatabase;

    private function variant(string $name, ?string $sku, int $stock): ProductVariant
    {
        $p = Product::create(['name' => $name]);

        return ProductVariant::create(['product_id' => $p->id, 'sku' => $sku, 'sale_price' => 100, 'cost_price' => 60, 'stock' => $stock]);
    }

    public function test_exact_code_match(): void
    {
        $this->variant('Shirt', '8901234567890', 5);
        $this->variant('Shirt Long', '8901234567891', 5);

        $r = $this->actingAs(User::factory()->create())->getJson(route('products.lookup', ['code' => '8901234567890']))->assertOk();

        $r->assertJsonCount(1)->assertJsonPath('0.name', 'Shirt')->assertJsonPath('0.barcode', '8901234567890')->assertJsonPath('0.price', 100)->assertJsonPath('0.last_cost', 60);
    }

    public function test_name_search_puts_exact_sku_first_and_flags_zero_stock(): void
    {
        $this->variant('Cap', 'CAP', 0);
        $this->variant('Cap Deluxe', 'CAP-2', 3);

        $r = $this->actingAs(User::factory()->create())->getJson(route('products.lookup', ['q' => 'CAP']))->assertOk();

        $r->assertJsonCount(2)->assertJsonPath('0.sku', 'CAP')->assertJsonPath('0.in_stock', false)->assertJsonPath('1.available', 3);
    }

    public function test_unknown_and_empty(): void
    {
        $this->actingAs(User::factory()->create());
        $this->getJson(route('products.lookup', ['code' => 'nope']))->assertOk()->assertExactJson([]);
        $this->getJson(route('products.lookup'))->assertOk()->assertExactJson([]);
    }

    public function test_requires_auth_and_mobile_twin(): void
    {
        $this->getJson(route('products.lookup', ['q' => 'x']))->assertUnauthorized();
        $this->variant('Bag', 'BAG', 2);
        $user = User::factory()->create();
        ApiToken::create(['user_id' => $user->id, 'name' => 't', 'token_hash' => hash('sha256', 'tok')]);
        $this->getJson('/api/mobile/products/lookup?code=BAG')->assertUnauthorized();
        $this->withToken('tok')->getJson('/api/mobile/products/lookup?code=BAG')->assertOk()->assertJsonPath('0.name', 'Bag');
    }
}
