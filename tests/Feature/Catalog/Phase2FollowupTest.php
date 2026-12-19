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

        $this->withToken('tok')->getJson('/api/mobile/products')->assertJsonCount(1, 'data')->assertJsonCount(0, 'data.0.variants');
        $this->withToken('tok')->getJson('/api/mobile/products/lookup?code=OLD')->assertExactJson([]);
    }

    private function pendingHat(): array
    {
        $v = ProductVariant::create(['product_id' => Product::create(['name' => 'Hat'])->id, 'stock' => 0, 'avg_cost' => 40, 'last_cost' => 40, 'cost_price' => 40]);
        app(\App\Services\InventoryService::class)->move($v, 'purchase', 10); // earlier purchase: manual stock would be replaced on receipt, not averaged
        $pi = \App\Models\PurchaseImport::create(['original_filename' => 'x.pdf', 'status' => 'draft']);
        $item = $pi->items()->create(['product_name' => 'Hat', 'quantity' => 10, 'unit_cost' => 50, 'total_cost' => 500]);
        \App\Models\PurchaseCost::create(['purchase_import_id' => $pi->id, 'type' => 'freight', 'amount' => 100]);

        return [$v, $pi, [['id' => $item->id, 'product_name' => 'Hat', 'quantity' => 10, 'unit_cost' => 50, 'total_cost' => 500]]];
    }

    public function test_web_confirm_one_history_row_with_weighted_landed_avg(): void
    {
        [$v, $pi, $items] = $this->pendingHat();
        $this->actingAs(\App\Models\User::factory()->create())->post(route('purchase-imports.confirm', $pi), ['items' => $items])->assertRedirect();

        $v->refresh();
        $this->assertCount(1, $v->costHistory);
        $this->assertEquals(60, (float) $v->last_cost); // 50 + 100/10
        $this->assertEquals(50, (float) $v->avg_cost); // (40*10 + 60*10) / 20 on pre-receipt stock
        $this->assertSame(20, (int) $v->stock);
    }

    public function test_mobile_confirm_ignores_landed_costs_single_row(): void
    {
        [$v, $pi, $items] = $this->pendingHat();
        $u = \App\Models\User::factory()->create();
        \App\Models\ApiToken::create(['user_id' => $u->id, 'name' => 't', 'token_hash' => hash('sha256', 'tok')]);
        $this->withToken('tok')->postJson("/api/mobile/purchase-imports/{$pi->id}/confirm", ['items' => $items])->assertOk();

        $v->refresh();
        $this->assertCount(1, $v->costHistory);
        $this->assertEquals(50, (float) $v->last_cost); // documented: no landed share on mobile
        $this->assertEquals(45, (float) $v->avg_cost);
    }

    public function test_duplicate_barcode_message_is_translated(): void
    {
        ProductVariant::create(['product_id' => Product::create(['name' => 'A'])->id, 'barcode' => '999', 'sku' => 'A']);
        $post = fn ($u) => $this->actingAs($u)->post('/products', ['name' => 'B', 'type' => 'variable', 'status' => 'active', 'force_create' => true,
            'options' => [['name' => 'Size', 'values' => ['S']]], 'variants' => [['option_values' => ['Size' => 'S'], 'barcode' => '999']]]);

        $post(\App\Models\User::factory()->create(['locale' => 'en']))
            ->assertSessionHasErrors(['variants.0.barcode' => 'The barcode 999 is already used by another variant.']);
        $post(\App\Models\User::factory()->create(['locale' => 'bn']));
        $this->assertStringContainsString("\u{09AC}\u{09BE}\u{09B0}\u{0995}\u{09CB}\u{09A1}", session('errors')->first('variants.0.barcode')); // "barcode" in Bangla
    }

    public function test_editing_existing_variant_cost_goes_through_cost_service(): void
    {
        $u = \App\Models\User::factory()->create();
        $p = $this->twoSizes();
        $m = ProductVariant::where('sku', 'TEE-M')->firstOrFail();
        $m->update(['cost_price' => 40]);
        $put = fn ($cost) => $this->actingAs($u)->put("/products/{$p->id}", ['name' => 'Tee', 'type' => 'variable', 'status' => 'active',
            'options' => [['name' => 'Size', 'values' => ['S', 'M']]], 'variants' => [['id' => $m->id, 'option_values' => ['Size' => 'M'], 'cost_price' => $cost]]])->assertRedirect();

        $put(40); // unchanged: no history
        $this->assertCount(0, $m->costHistory);
        $put(70);

        $m->refresh();
        $this->assertEquals(70, (float) $m->last_cost);
        $this->assertSame(['manual'], $m->costHistory()->pluck('source')->all());
        $this->assertSame($u->id, $m->costHistory()->first()->user_id);
    }
}
