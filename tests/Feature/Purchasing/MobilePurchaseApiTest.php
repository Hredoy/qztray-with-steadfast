<?php

namespace Tests\Feature\Purchasing;

use App\Models\ApiToken;
use App\Models\Product;
use App\Models\PurchaseImport;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobilePurchaseApiTest extends TestCase
{
    use RefreshDatabase;

    private $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        ApiToken::create(['user_id' => $user->id, 'name' => 't', 'token_hash' => hash('sha256', 'tok')]);
        $this->variant = Product::create(['name' => 'Bag'])->variants()->create(['sku' => 'BAG', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
    }

    private function create()
    {
        $s = Supplier::create(['name' => 'Acme']);

        return $this->withToken('tok')->postJson('/api/mobile/purchase-imports/manual', [
            'supplier_id' => $s->id, 'status' => 'ordered',
            'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 10, 'unit_cost' => 5]],
        ]);
    }

    public function test_create_list_show_with_legacy_status_vocabulary(): void
    {
        $id = $this->create()->assertCreated()->assertJsonPath('data.source', 'manual')->assertJsonPath('data.status', 'ordered')->json('data.id');
        $this->withToken('tok')->getJson('/api/mobile/purchase-imports')->assertOk()->assertJsonPath('data.0.id', $id);
        PurchaseImport::create(['original_filename' => 'x.pdf', 'status' => 'received']);
        $this->withToken('tok')->getJson('/api/mobile/purchase-imports')->assertJsonPath('data.0.status', 'confirmed');
        $this->withToken('tok')->getJson("/api/mobile/purchase-imports/$id")->assertJsonPath('data.items.0.received', 0);
    }

    public function test_scan_partial_then_full_receive_with_idempotency(): void
    {
        $id = $this->create()->json('data.id');
        $this->withToken('tok')->getJson('/api/mobile/products/lookup?code=BAG')->assertJsonPath('0.sku', 'BAG');
        $item = PurchaseImport::find($id)->items()->first()->id;
        $url = "/api/mobile/purchase-imports/$id/receive";

        $body = ['idempotency_key' => 'k1', 'lines' => [['item_id' => $item, 'quantity' => 4]]];
        $this->withToken('tok')->postJson($url, $body)->assertOk()->assertJsonPath('data.status', 'partial')->assertJsonPath('data.items.0.received', 4);
        $this->withToken('tok')->postJson($url, $body)->assertOk()->assertJsonPath('data.items.0.received', 4); // retry: no double stock
        $this->withToken('tok')->postJson($url, ['lines' => [['item_id' => $item, 'quantity' => 7]]])->assertStatus(422);
        $this->withToken('tok')->postJson($url, ['lines' => [['item_id' => $item, 'quantity' => 6]]])->assertJsonPath('data.status', 'confirmed');
        $this->assertSame(10, (int) $this->variant->fresh()->stock);
    }

    public function test_requires_token(): void
    {
        $this->postJson('/api/mobile/purchase-imports/manual', [])->assertUnauthorized();
    }
}
