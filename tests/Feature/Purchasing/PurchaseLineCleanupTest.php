<?php

namespace Tests\Feature\Purchasing;

use App\Models\Product;
use App\Models\PurchaseImport;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fixture mirrors docs/plans/data-migration-and-rollout.md: 3 delivery/shipping lines + carton + 1 real unlinked product. */
class PurchaseLineCleanupTest extends TestCase
{
    use RefreshDatabase;

    private PurchaseImport $import;

    private $variant;

    private int $realItemId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->variant = Product::create(['name' => 'Linked Tee'])->variants()->create(['sku' => 'LT', 'sale_price' => 0, 'stock' => 0, 'cost_price' => 10]);
        $target = Product::create(['name' => 'Real Mug'])->variants()->create(['sku' => 'RM', 'sale_price' => 0, 'stock' => 0, 'cost_price' => 0]);
        $this->variant->product_id; // keep reference
        $this->import = PurchaseImport::create(['original_filename' => 'x', 'total_amount' => 1000, 'amount_paid' => 200, 'due' => 800, 'status' => 'received', 'received_at' => now()]);
        $line = fn ($name, $qty, $unit, $v = null) => $this->import->items()->create([
            'product_name' => $name, 'quantity' => $qty, 'unit_cost' => $unit, 'total_cost' => $qty * $unit,
            'product_id' => $v?->product_id, 'product_variant_id' => $v?->id,
        ]);
        $line('Linked Tee', 10, 50, $this->variant);
        $line('Local Delivery Charge', 1, 20);
        $line('Local Delivery Charge', 1, 30);
        $line('Shipping Price', 1, 50);
        $line('Carton', 1, 10);
        $this->realItemId = $line('Real Mug', 5, 40)->id;
        $this->realVariantId = $target->id;
    }

    public int $realVariantId;

    public function test_dry_run_changes_nothing_and_reports_before_after(): void
    {
        $this->artisan('erp:fix-purchase-lines', ['--dry-run' => true, '--link' => ["{$this->realItemId}:{$this->realVariantId}"], '--csv' => storage_path('app/fix-preview-test.csv')])->assertSuccessful();

        $this->assertSame(6, $this->import->items()->count());
        $this->assertSame(0, $this->import->purchaseCosts()->count());
        $csv = file_get_contents(storage_path('app/fix-preview-test.csv'));
        @unlink(storage_path('app/fix-preview-test.csv'));
        $this->assertStringContainsString('convert_to_cost', $csv);
        $this->assertStringContainsString('purchase_id,item_id,action', $csv);
    }

    public function test_apply_converts_links_keeps_totals_and_is_idempotent(): void
    {
        $this->artisan('erp:fix-purchase-lines', ['--apply' => true, '--link' => ["{$this->realItemId}:{$this->realVariantId}"]])->assertSuccessful();

        $this->assertSame(['bd_to_local_delivery' => 50.0, 'china_to_bd_freight' => 50.0, 'other' => 10.0],
            $this->import->purchaseCosts()->get()->groupBy('type')->map->sum('amount')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(2, $this->import->items()->count());
        $this->assertSame($this->realVariantId, (int) $this->import->items()->where('product_name', 'Real Mug')->value('product_variant_id'));
        $fresh = $this->import->fresh();
        $this->assertSame([1000.0, 200.0, 800.0], [(float) $fresh->total_amount, (float) $fresh->amount_paid, (float) $fresh->due]);
        // landed: Linked Tee 500 + Mug 200 = 700 items, extras 110 -> unit 50*(1+110/700)
        $this->assertEqualsWithDelta(57.86, (float) $this->variant->fresh()->last_cost, 0.01);

        $this->artisan('erp:fix-purchase-lines', ['--apply' => true])->assertSuccessful();
        $this->assertSame(4, $this->import->purchaseCosts()->count());
        $this->assertSame(2, $this->import->items()->count());
    }

    public function test_bad_link_rolls_back_everything(): void
    {
        $this->artisan('erp:fix-purchase-lines', ['--apply' => true, '--link' => ['99999:'.$this->realVariantId]])->assertFailed();
        $this->assertSame(6, $this->import->items()->count());
        $this->assertSame(0, $this->import->purchaseCosts()->count());
    }

    public function test_admin_page_is_super_admin_only(): void
    {
        $this->actingAs(User::factory()->create())->get(route('purchase-line-fix.index'))->assertForbidden();
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('name', 'super_admin')->first());
        $this->actingAs($admin)->get(route('purchase-line-fix.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('purchasing/LineFix')->has('rows', 7));
        $this->actingAs($admin)->post(route('purchase-line-fix.apply'))->assertRedirect();
        $this->assertSame(4, $this->import->purchaseCosts()->count());
    }
}
