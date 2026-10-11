<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\ProductVariantSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2FollowupTest extends TestCase
{
    use RefreshDatabase;

    private function twoSizes(): Product
    {
        $p = Product::create(['name' => 'Tee']);
        (new ProductVariantSync)->sync($p, [['name' => 'Size', 'values' => ['S', 'M']]], [['option_values' => ['Size' => 'M'], 'sku' => 'TEE-M']]);

        return $p;
    }

    public function test_variant_sold_in_invoice_text_is_disabled_not_deleted(): void
    {
        $p = $this->twoSizes();
        \App\Models\Invoice::create(['invoice_id' => 'INV-1', 'name' => 'a', 'phone' => '1', 'address' => 'x', 'total' => 10, 'instruction' => '2x TEE-M please']);

        (new ProductVariantSync)->sync($p, [['name' => 'Size', 'values' => ['S']]]);

        $m = ProductVariant::where('sku', 'TEE-M')->firstOrFail();
        $this->assertFalse($m->is_active);
    }

    public function test_unreferenced_variant_is_deleted(): void
    {
        $p = $this->twoSizes();
        (new ProductVariantSync)->sync($p, [['name' => 'Size', 'values' => ['S']]]);

        $this->assertNull(ProductVariant::where('sku', 'TEE-M')->first());
    }
}