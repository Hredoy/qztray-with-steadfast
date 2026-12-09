<?php

namespace Tests\Feature\Reports;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Reports\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryReportsTest extends TestCase
{
    use RefreshDatabase;

    private function variant(string $name, int $stock, array $over = []): ProductVariant
    {
        $v = ProductVariant::create($over + ['product_id' => Product::create(['name' => $name])->id, 'sku' => strtoupper(substr($name, 0, 3)), 'sale_price' => 100, 'cost_price' => 40, 'stock' => 0]);
        $stock && app(InventoryService::class)->move($v, 'adjust', $stock);

        return $v->fresh();
    }

    private function report(string $key, array $in = []): array
    {
        return app(ReportRegistry::class)->find($key)->run($in);
    }

    public function test_valuation_uses_the_ledger_stock_and_the_best_available_cost(): void
    {
        $a = $this->variant('Alpha', 10, ['avg_cost' => 5, 'last_cost' => 6, 'sale_price' => 8]);
        app(InventoryService::class)->reserve($a, 2);
        $this->variant('Beta', 4, ['last_cost' => 7, 'cost_price' => 3, 'sale_price' => 10]);   // no avg: last cost wins
        $this->variant('Gamma', 3, ['cost_price' => 9, 'sale_price' => 12]);                    // only the typed cost
        $this->variant('Delta', 0);

        $r = $this->report('inventory.valuation');

        $rows = collect($r['rows'])->keyBy('name');
        $this->assertEquals([10, 2, 8, 5.0, 50.0, 80.0], [$rows['Alpha']['on_hand'], $rows['Alpha']['reserved'], $rows['Alpha']['available'], $rows['Alpha']['unit_cost'], $rows['Alpha']['value'], $rows['Alpha']['retail']]);
        $this->assertEquals([7.0, 28.0], [$rows['Beta']['unit_cost'], $rows['Beta']['value']]);
        $this->assertEquals([9.0, 27.0], [$rows['Gamma']['unit_cost'], $rows['Gamma']['value']]);
        $this->assertEquals(105.0, $r['totals']['value']);
        $this->assertFalse($r['uses_dates']);
        $this->assertSame(['Delta'], array_column($this->report('inventory.valuation', ['stock' => 'out'])['rows'], 'name'));
        $this->assertCount(3, $this->report('inventory.valuation', ['stock' => 'in_stock'])['rows']);
    }

    public function test_valuation_filtered_by_purchases_shows_realized_and_expected_profit(): void
    {
        $v = $this->variant('Alpha', 0, ['sale_price' => 100]);
        $other = $this->variant('Other', 5);
        $po = PurchaseImport::create(['original_filename' => 'manual', 'supplier' => 'S', 'status' => 'received', 'invoice_date' => now()->subDay()->toDateString(), 'total_amount' => 600, 'amount_paid' => 600, 'due' => 0]);
        $po->items()->create(['product_id' => $v->product_id, 'product_variant_id' => $v->id, 'product_name' => 'Alpha', 'quantity' => 10, 'unit_cost' => 60, 'total_cost' => 600]);
        app(InventoryService::class)->move($v, 'purchase', 10, ['purchase', $po->id], 60);
        $inv = Invoice::create(['name' => 'C', 'total' => '0']);
        InvoiceItem::create(['invoice_id' => $inv->id, 'product_variant_id' => $v->id, 'name' => 'Alpha', 'sku' => 'ALP', 'qty' => 4, 'unit_price' => 120, 'discount' => 0, 'tax_rate' => 0, 'tax_amount' => 0, 'line_total' => 480, 'cost_snapshot' => 60]);
        app(InventoryService::class)->move($v, 'sale', -4);

        $r = $this->report('inventory.valuation', ['purchases' => (string) $po->id]);

        $this->assertTrue($r['batch']);
        $this->assertSame(['Alpha'], array_column($r['rows'], 'name'));   // the other product is not in the chosen purchase
        $row = $r['rows'][0];
        $this->assertEquals([10, 60.0, 4, 120.0, 480.0, 240.0, 6, 240.0, 480.0], [$row['purchased'], $row['unit_purchase'], $row['sold'], $row['unit_sale'], $row['revenue'], $row['realized'], $row['remaining'], $row['expected'], $row['total_profit']]);
        $this->assertEquals(240.0, $r['summary']['realized']);
        $this->assertEquals(240.0, $r['summary']['expected']);
        $this->assertEquals(480.0, $r['summary']['total_profit']);
        $this->assertSame(0, $r['summary']['no_cost']);
        $this->assertFalse($this->report('inventory.valuation')['batch']);
    }

    public function test_low_stock_lists_variants_at_or_under_their_reorder_level(): void
    {
        $this->variant('Low', 3, ['reorder_level' => 5, 'last_cost' => 12]);
        $this->variant('Edge', 5, ['reorder_level' => 5]);
        $this->variant('Fine', 20, ['reorder_level' => 5]);
        $this->variant('NoLevel', 0);
        $this->variant('Off', 0, ['reorder_level' => 5, 'is_active' => false]);
        $reserved = $this->variant('Held', 9, ['reorder_level' => 5]);
        app(InventoryService::class)->reserve($reserved, 6);   // available 3

        $r = $this->report('inventory.low_stock');

        $this->assertEqualsCanonicalizing(['Low', 'Edge', 'Held'], array_column($r['rows'], 'name'));
        $low = collect($r['rows'])->firstWhere('name', 'Low');
        $this->assertEquals([3, 7, 12.0], [$low['available'], $low['suggested'], $low['unit_cost']]);   // 2 x 5 - 3
        $this->assertSame(3, collect($r['rows'])->firstWhere('name', 'Held')['available']);
        $this->assertNotNull($low['variant_id']);
    }

    public function test_dead_stock_finds_unsold_stock_and_values_it(): void
    {
        $recent = $this->variant('Recent', 5, ['cost_price' => 10]);
        $never = $this->variant('Never', 4, ['cost_price' => 10]);
        $old = $this->variant('Old', 2, ['cost_price' => 50]);
        $this->variant('Empty', 0);
        foreach ([[$recent, 10], [$old, 200]] as [$v, $daysAgo]) {
            $m = app(InventoryService::class)->move($v, 'sale', -1);
            DB::table('stock_movements')->where('id', $m->id)->update(['created_at' => now()->subDays($daysAgo)]);
        }

        $r = $this->report('inventory.dead_stock');

        $this->assertSame(['Old', 'Never'], array_column($r['rows'], 'name'));            // by value: 1 x 50 vs 4 x 10
        $this->assertEquals([50.0, 40.0], array_column($r['rows'], 'value'));
        $this->assertEqualsCanonicalizing(['Old', 'Never', 'Recent'], array_column($this->report('inventory.dead_stock', ['days' => 5])['rows'], 'name'));
        $this->assertSame(['Never'], array_column($this->report('inventory.dead_stock', ['days' => 300])['rows'], 'name'));
        unset($recent);
    }

    public function test_abc_classes_by_cumulative_revenue(): void
    {
        $inv = Invoice::create(['name' => 'C', 'total' => '0']);
        $inv->forceFill(['fulfillment_status' => 'confirmed', 'created_at' => '2026-10-05 10:00:00'])->save();
        foreach ([['Big', 800], ['Mid', 150], ['Small', 40], ['Tiny', 10]] as [$name, $rev]) {
            InvoiceItem::create(['invoice_id' => $inv->id, 'product_variant_id' => null, 'name' => $name, 'sku' => $name, 'qty' => 1, 'unit_price' => $rev, 'discount' => 0, 'tax_rate' => 0, 'tax_amount' => 0, 'line_total' => $rev, 'cost_snapshot' => 0]);
        }

        $r = $this->report('inventory.abc', ['from' => '2026-10-01', 'to' => '2026-10-31']);

        $this->assertSame(['Big', 'Mid', 'Small', 'Tiny'], array_column($r['rows'], 'name'));
        $this->assertSame(['A', 'B', 'C', 'C'], array_column($r['rows'], 'class'));          // starts at 0%, 80%, 95%, 99%
        $this->assertEquals([80.0, 15.0, 4.0, 1.0], array_column($r['rows'], 'share'));
        $this->assertEquals([80.0, 95.0, 99.0, 100.0], array_column($r['rows'], 'cumulative'));
    }

    public function test_movement_ledger_filters_by_type_and_range(): void
    {
        $this->actingAs(User::factory()->create());
        $v = $this->variant('Led', 0);
        $svc = app(InventoryService::class);
        $svc->move($v, 'purchase', 10, ['purchase', 7], 5.0, 'receipt');
        $sale = $svc->move($v, 'sale', -2, ['invoice', 3]);
        $old = $svc->move($v, 'adjust', 1);
        DB::table('stock_movements')->where('id', $old->id)->update(['created_at' => '2026-01-01 08:00:00']);

        $all = $this->report('inventory.movements', ['from' => now()->subDay()->toDateString(), 'to' => now()->toDateString()]);
        $this->assertSame(['sale', 'purchase'], array_column($all['rows'], 'type'));          // newest first, the January row is out of range
        $this->assertEquals([-2, 8], [$all['rows'][0]['qty'], $all['rows'][0]['on_hand_after']]);
        $this->assertSame(['purchase #7', 'invoice #3'], [$all['rows'][1]['ref'], $all['rows'][0]['ref']]);
        $this->assertSame(['purchase'], array_column($this->report('inventory.movements', ['from' => now()->subDay()->toDateString(), 'to' => now()->toDateString(), 'type' => 'purchase'])['rows'], 'type'));
        $this->assertEquals(8.0, $all['totals']['qty']);
        unset($sale);
    }

    public function test_reorder_creates_a_draft_purchase_with_last_costs(): void
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('name', 'super_admin')->firstOrFail());
        $this->actingAs($admin);
        $a = $this->variant('Low', 1, ['reorder_level' => 5, 'last_cost' => 12]);
        $b = $this->variant('Cheap', 0, ['reorder_level' => 5, 'last_cost' => null, 'cost_price' => 3]);
        $s = Supplier::create(['name' => 'Acme']);

        $this->post(route('reports.reorder'), ['supplier_id' => $s->id, 'lines' => [['variant_id' => $a->id, 'quantity' => 9], ['variant_id' => $b->id, 'quantity' => 4]]])
            ->assertRedirect();

        $po = PurchaseImport::with('items')->firstOrFail();
        $this->assertSame(['draft', 'manual', $s->id], [$po->status, $po->source, $po->supplier_id]);
        $this->assertEquals([[$a->id, 9, 12.0], [$b->id, 4, 3.0]], $po->items->map(fn ($i) => [$i->product_variant_id, $i->quantity, (float) $i->unit_cost])->all());
        $this->assertEquals(120.0, $po->total_amount);
        $this->post(route('reports.reorder'), ['supplier_id' => $s->id, 'lines' => []])->assertSessionHasErrors('lines');
        $this->post(route('reports.reorder'), ['supplier_id' => $s->id, 'lines' => [['variant_id' => $a->id, 'quantity' => 0]]])->assertSessionHasErrors('lines.0.quantity');
    }
}
