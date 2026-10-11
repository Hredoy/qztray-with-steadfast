<?php

namespace Tests\Feature\Mobile;

use App\Models\ApiToken;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SaleQuotation;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileQuotationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $u = User::factory()->create();
        ApiToken::create(['user_id' => $u->id, 'name' => 't', 'token_hash' => hash('sha256', 'tok')]);
        $this->withToken('tok');
    }

    private function variant(float $price = 100, int $stock = 10): ProductVariant
    {
        $v = ProductVariant::create(['product_id' => Product::create(['name' => 'Tee'.uniqid()])->id, 'sku' => 'T'.uniqid(), 'sale_price' => $price, 'stock' => 0]);
        $stock && app(InventoryService::class)->move($v, 'adjust', $stock);

        return $v;
    }

    private function body(ProductVariant $v, int $qty = 2): array
    {
        return ['name' => 'Rina', 'phone' => '01711111111', 'address' => 'Dhaka', 'items' => [['product_variant_id' => $v->id, 'name' => 'Tee', 'sku' => $v->sku, 'qty' => $qty, 'unit_price' => 100]]];
    }

    public function test_create_list_show_status_and_convert(): void
    {
        $v = $this->variant();

        $created = $this->postJson('/api/mobile/sale-quotations', $this->body($v))->assertCreated()->json('data');
        $this->assertEquals(['draft', 200.0, 1], [$created['status'], $created['grand_total'], $created['items_count']]);

        $this->getJson('/api/mobile/sale-quotations')->assertOk()->assertJsonPath('data.0.number', $created['number'])->assertJsonPath('meta.total', 1);
        $this->getJson('/api/mobile/sale-quotations?status=sent')->assertJsonCount(0, 'data');
        $this->getJson('/api/mobile/sale-quotations?q=0171')->assertJsonCount(1, 'data');

        $show = $this->getJson('/api/mobile/sale-quotations/'.$created['id'])->assertOk()->json();
        $this->assertSame([true, 2], [$show['can_convert'], $show['data']['items'][0]['qty']]);
        $this->assertContains('sent', $show['transitions']);
        $this->assertNotEmpty($show['share_text']);

        $this->postJson("/api/mobile/sale-quotations/{$created['id']}/status", ['status' => 'sent'])->assertOk()->assertJsonPath('data.status', 'sent');
        $this->postJson("/api/mobile/sale-quotations/{$created['id']}/status", ['status' => 'bogus'])->assertStatus(422);

        $inv = $this->postJson("/api/mobile/sale-quotations/{$created['id']}/convert")->assertOk()->json('data');
        $this->assertEquals(200.0, $inv['grand_total']);
        $this->assertSame('converted', SaleQuotation::firstOrFail()->status);
        $this->postJson("/api/mobile/sale-quotations/{$created['id']}/convert")->assertOk()->assertJsonPath('data.id', $inv['id']);   // idempotent
    }

    public function test_validation_and_auth(): void
    {
        $this->postJson('/api/mobile/sale-quotations', ['name' => 'x'])->assertStatus(422);
        $this->withToken('nope')->getJson('/api/mobile/sale-quotations')->assertStatus(401);
    }

    public function test_product_list_leaves_out_archived_products_and_dashboard_counts_quotations(): void
    {
        $this->variant();
        $old = $this->variant(100, 0);
        $old->product->update(['status' => 'inactive']);
        $this->postJson('/api/mobile/sale-quotations', $this->body($this->variant()))->assertCreated();

        $this->getJson('/api/mobile/products')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/mobile/products?archived=1')->assertJsonCount(3, 'data');
        $d = $this->getJson('/api/mobile/dashboard')->assertOk()->json();
        $this->assertSame([2 + 0, 1, 1], [$d['stats']['products'] - 0, $d['stats']['quotations'], $d['stats']['open_quotations']]);
        $this->assertSame('draft', $d['recent_quotations'][0]['status']);
    }
}
