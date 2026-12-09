<?php

namespace Tests\Feature\Purchasing;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseCost;
use App\Models\PurchaseImport;
use App\Models\Role;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Characterisation of purchase confirm (web + mobile): must stay identical through the service refactor. */
class PurchaseConfirmTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->roles()->attach(Role::where('name', 'super_admin')->first());
    }

    private function makeImport(array $items): PurchaseImport
    {
        $import = PurchaseImport::create(['original_filename' => 't.pdf', 'supplier' => 'S', 'total_amount' => 0, 'status' => 'draft']);
        foreach ($items as $i) {
            $import->items()->create($i);
        }

        return $import->load('items');
    }

    private function payload(PurchaseImport $import): array
    {
        return ['items' => $import->items->map(fn ($i) => [
            'id' => $i->id, 'product_name' => $i->product_name, 'variant_name' => $i->variant_name,
            'sku' => $i->sku, 'quantity' => $i->quantity, 'unit_cost' => $i->unit_cost, 'total_cost' => $i->total_cost,
        ])->all()];
    }

    private function confirmWeb(PurchaseImport $import, ?array $payload = null)
    {
        return $this->actingAs($this->user)->post(route('purchase-imports.confirm', $import), $payload ?? $this->payload($import));
    }

    private function confirmMobile(PurchaseImport $import, ?array $payload = null)
    {
        $token = $this->postJson('/api/mobile/auth/login', ['email' => $this->user->email, 'password' => 'password'])->json('token');

        return $this->withToken($token)->postJson("/api/mobile/purchase-imports/{$import->id}/confirm", $payload ?? $this->payload($import));
    }

    public function test_web_creates_product_variant_and_stock(): void
    {
        $import = $this->makeImport([['product_name' => 'New Thing', 'variant_name' => 'Red', 'sku' => 'NT-R', 'quantity' => 5, 'unit_cost' => 10, 'total_cost' => 50]]);
        $this->confirmWeb($import)->assertRedirect(route('purchase-imports.index'));

        $v = ProductVariant::where('sku', 'NT-R')->firstOrFail();
        $this->assertSame('New Thing', $v->product->name);
        $this->assertSame(5, (int) $v->stock);
        $this->assertSame(5, StockLevel::forVariant($v)->on_hand);
        $this->assertEquals(10, $v->last_cost);
        $this->assertEquals(10, $v->avg_cost);
        $this->assertSame(1, $v->costHistory()->count());
        $this->assertSame('received', $import->fresh()->status);
        $this->assertSame($v->id, $import->items->first()->fresh()->product_variant_id);
        $this->assertDatabaseHas('stock_movements', ['product_variant_id' => $v->id, 'type' => 'purchase', 'qty' => 5, 'ref_type' => 'purchase', 'ref_id' => $import->id]);
    }

    public function test_web_reuses_existing_product_and_variant_by_name_case_insensitive(): void
    {
        $p = Product::create(['name' => 'Widget']);
        $v = $p->variants()->create(['variant_name' => 'Blue', 'sku' => 'W-B', 'sale_price' => 9, 'stock' => 0, 'cost_price' => 1]);
        app(InventoryService::class)->move($v, 'adjust', 4);
        $import = $this->makeImport([['product_name' => 'WIDGET', 'variant_name' => 'blue', 'sku' => null, 'quantity' => 6, 'unit_cost' => 20, 'total_cost' => 120]]);
        $this->confirmWeb($import);

        $this->assertSame(1, Product::count());
        $v->refresh();
        $this->assertSame(6, (int) $v->stock); // the 4 manual units are replaced by the purchase, not added to it
        $this->assertEquals(20, $v->last_cost);
        $this->assertEquals(20, $v->cost_price);
    }

    public function test_web_applies_landed_cost_share(): void
    {
        $import = $this->makeImport([
            ['product_name' => 'A', 'variant_name' => null, 'sku' => 'A1', 'quantity' => 10, 'unit_cost' => 10, 'total_cost' => 100],
        ]);
        $import->purchaseCosts()->create(['type' => PurchaseCost::TYPES[0], 'amount' => 50]);
        $this->confirmWeb($import);

        $v = ProductVariant::where('sku', 'A1')->first();
        $this->assertEquals(15, $v->last_cost); // 10 + 50% share
        $this->assertSame(1, $v->costHistory()->count());
    }

    public function test_web_second_confirm_is_rejected_and_stock_unchanged(): void
    {
        $import = $this->makeImport([['product_name' => 'A', 'variant_name' => null, 'sku' => 'A1', 'quantity' => 3, 'unit_cost' => 2, 'total_cost' => 6]]);
        $this->confirmWeb($import);
        $this->confirmWeb($import)->assertSessionHasErrors('error');

        $this->assertSame(3, (int) ProductVariant::where('sku', 'A1')->value('stock'));
        $this->assertSame(1, StockMovement::where('type', 'purchase')->count());
    }

    public function test_service_is_idempotent_via_received_at(): void
    {
        $import = $this->makeImport([['product_name' => 'A', 'variant_name' => null, 'sku' => 'A1', 'quantity' => 3, 'unit_cost' => 2, 'total_cost' => 6]]);
        $svc = app(\App\Services\PurchaseReceivingService::class);
        $svc->receive($import, $this->payload($import)['items'], $this->user);
        $this->assertNotNull($import->fresh()->received_at);

        $this->expectException(\DomainException::class);
        $svc->receive($import->fresh(), $this->payload($import)['items'], $this->user);
    }

    public function test_web_new_manual_row_with_negative_id(): void
    {
        $import = $this->makeImport([['product_name' => 'A', 'variant_name' => null, 'sku' => 'A1', 'quantity' => 1, 'unit_cost' => 2, 'total_cost' => 2]]);
        $payload = $this->payload($import);
        $payload['items'][] = ['id' => -1, 'product_name' => 'B', 'variant_name' => null, 'sku' => 'B1', 'quantity' => 2, 'unit_cost' => 3, 'total_cost' => 6];
        $this->confirmWeb($import, $payload);

        $this->assertSame(2, $import->items()->count());
        $this->assertSame(2, (int) ProductVariant::where('sku', 'B1')->value('stock'));
    }

    public function test_mobile_uses_plain_unit_cost_and_updates_stock(): void
    {
        $import = $this->makeImport([['product_name' => 'M', 'variant_name' => null, 'sku' => 'M1', 'quantity' => 4, 'unit_cost' => 10, 'total_cost' => 40]]);
        $import->purchaseCosts()->create(['type' => PurchaseCost::TYPES[0], 'amount' => 40]);
        $this->confirmMobile($import)->assertOk();

        $v = ProductVariant::where('sku', 'M1')->first();
        $this->assertSame(4, (int) $v->stock);
        $this->assertSame(4, StockLevel::forVariant($v)->on_hand);
        $this->assertEquals(10, $v->last_cost); // no landed share on mobile
        $this->assertSame(1, $v->costHistory()->count());
        $this->assertSame('received', $import->fresh()->status);
    }

    public function test_mobile_second_confirm_is_422_and_no_double_stock(): void
    {
        $import = $this->makeImport([['product_name' => 'M', 'variant_name' => null, 'sku' => 'M1', 'quantity' => 4, 'unit_cost' => 10, 'total_cost' => 40]]);
        $this->confirmMobile($import)->assertOk();
        $this->confirmMobile($import)->assertStatus(422);

        $this->assertSame(4, (int) ProductVariant::where('sku', 'M1')->value('stock'));
    }
}
