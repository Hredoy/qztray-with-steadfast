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

    private function invoicePayload(array $extra = []): array
    {
        return ['name' => 'a', 'phone' => '1', 'address' => 'x', 'delivery_type' => 2, 'cod' => 10, 'total' => '10'] + $extra;
    }

    public function test_disabled_variant_sale_blocked_web_and_mobile_unless_override(): void
    {
        $off = ProductVariant::create(['product_id' => Product::create(['name' => 'Old'])->id, 'sku' => 'OLD', 'stock' => 3, 'is_active' => false]);
        $items = [['product_variant_id' => $off->id]];
        $u = \App\Models\User::factory()->create();
        \App\Models\ApiToken::create(['user_id' => $u->id, 'name' => 't', 'token_hash' => hash('sha256', 'tok')]);

        $this->actingAs($u)->post(route('invoices.store'), $this->invoicePayload(['items' => $items]))->assertSessionHasErrors('items');
        $this->withToken('tok')->postJson('/api/mobile/invoices', $this->invoicePayload(['items' => $items]))->assertStatus(422)->assertJsonValidationErrors('items');
        $this->assertSame(0, \App\Models\Invoice::count());

        $this->withToken('tok')->postJson('/api/mobile/invoices', $this->invoicePayload(['items' => $items, 'allow_disabled' => true]))->assertCreated();
        $inv = \App\Models\Invoice::firstOrFail();
        $this->withToken('tok')->putJson("/api/mobile/invoices/{$inv->id}", $this->invoicePayload(['items' => $items]))->assertStatus(422);
        $this->actingAs($u)->put(route('invoices.update', $inv), $this->invoicePayload(['items' => $items]))->assertSessionHasErrors('items');
    }

    public function test_mobile_payload_marks_disabled_stocked_variant(): void
    {
        ProductVariant::create(['product_id' => Product::create(['name' => 'Old'])->id, 'sku' => 'OLD', 'stock' => 3, 'is_active' => false]);
        $u = \App\Models\User::factory()->create();
        \App\Models\ApiToken::create(['user_id' => $u->id, 'name' => 't', 'token_hash' => hash('sha256', 'tok')]);

        $this->withToken('tok')->getJson('/api/mobile/products')->assertJsonPath('data.0.variants.0.is_active', false);
        $this->withToken('tok')->getJson('/api/mobile/products/lookup?code=OLD')->assertJsonPath('0.is_active', false);
    }
}