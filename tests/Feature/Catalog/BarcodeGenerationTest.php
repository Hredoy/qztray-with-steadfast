<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\BarcodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarcodeGenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_ean13_check_digit(): void
    {
        $this->assertSame(1, BarcodeGenerator::checkDigit('400638133393')); // 4006381333931
        $this->assertSame(7, BarcodeGenerator::checkDigit('590123412345')); // 5901234123457
        $this->assertTrue(BarcodeGenerator::ean13Valid('4006381333931'));
        $this->assertFalse(BarcodeGenerator::ean13Valid('4006381333932'));
    }

    public function test_generate_endpoint_returns_valid_unique_codes(): void
    {
        $u = User::factory()->create();
        $code = $this->actingAs($u)->getJson(route('products.barcodes.generate'))->assertOk()->json('code');
        $this->assertTrue(BarcodeGenerator::ean13Valid($code));
        $this->assertStringStartsWith('200', $code);

        $this->actingAs($u)->getJson(route('products.barcodes.generate', ['type' => 'sku']))
            ->assertOk()->assertJsonPath('code', 'V000001');
        $this->actingAs($u)->getJson(route('products.barcodes.generate', ['type' => 'x']))->assertStatus(422);
    }

    public function test_duplicate_variant_barcode_rejected_and_lookup_matches_barcode(): void
    {
        $other = Product::create(['name' => 'Other']);
        ProductVariant::create(['product_id' => $other->id, 'sku' => 'S1', 'barcode' => '2000000000017', 'sale_price' => 5, 'cost_price' => 1, 'stock' => 1]);
        $u = User::factory()->create();

        $this->actingAs($u)->getJson(route('products.lookup', ['code' => '2000000000017']))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.barcode', '2000000000017');

        $payload = [
            'name' => 'Tee', 'type' => 'variable',
            'options' => [['name' => 'Size', 'values' => ['S', 'M']]],
            'variants' => [['option_values' => ['Size' => 'S'], 'barcode' => '2000000000017']],
        ];
        $this->actingAs($u)->post(route('products.store'), $payload)
            ->assertSessionHasErrors('variants.0.barcode');
        $this->assertDatabaseMissing('products', ['name' => 'Tee']);

        $payload['variants'][0]['barcode'] = '2000000000024';
        $this->actingAs($u)->post(route('products.store'), $payload)->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('product_variants', ['barcode' => '2000000000024']);
    }
}
