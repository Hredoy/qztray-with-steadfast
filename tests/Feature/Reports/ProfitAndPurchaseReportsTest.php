<?php

namespace Tests\Feature\Reports;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PurchaseImport;
use App\Models\PurchaseImportItem;
use App\Models\Role;
use App\Models\User;
use App\Services\Reports\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfitAndPurchaseReportsTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(string $day, array $over = []): Invoice
    {
        $i = Invoice::create(['name' => 'C', 'phone' => '0170', 'total' => '0']);
        $i->forceFill(array_merge(['grand_total' => 0, 'fulfillment_status' => 'confirmed', 'stock_state' => 'none', 'created_at' => $day.' 09:00:00'], $over))->save();

        return $i;
    }

    private function line(Invoice $i, string $name, int $qty, float $lineTotal, float $tax, float $cost, ?int $variant = null): void
    {
        InvoiceItem::create(['invoice_id' => $i->id, 'product_variant_id' => $variant, 'name' => $name, 'sku' => strtoupper(substr($name, 0, 2)), 'qty' => $qty, 'unit_price' => 0, 'discount' => 0, 'tax_rate' => 0, 'tax_amount' => $tax, 'line_total' => $lineTotal, 'cost_snapshot' => $cost]);
    }

    public function test_profit_uses_revenue_ex_tax_and_the_cost_snapshot(): void
    {
        $a = $this->invoice('2026-10-01');
        $b = $this->invoice('2026-10-02');
        $this->line($a, 'Tee', 2, 230, 30, 60);      // revenue 200, cost 120, profit 80
        $this->line($a, 'Cap', 1, 100, 0, 0);        // no cost recorded: revenue 100, profit overstated -> flagged
        $this->line($b, 'Tee', 1, 115, 15, 70);      // revenue 100, cost 70
        $c = $this->invoice('2026-10-02', ['fulfillment_status' => 'cancelled']);
        $this->line($c, 'Tee', 5, 500, 0, 10);       // ignored
        $d = $this->invoice('2026-10-03', ['sale_type' => 'preorder', 'fulfillment_status' => 'pre_ordered']);
        $this->line($d, 'Tee', 3, 300, 0, 10);       // not delivered yet: ignored
        $svc = app(ReportRegistry::class);
        $in = ['from' => '2026-10-01', 'to' => '2026-10-31'];

        $byProduct = $svc->find('profit.by_product')->run($in);
        $tee = collect($byProduct['rows'])->firstWhere('name', 'Tee');
        $this->assertEquals([3, 300.0, 190.0, 110.0, 36.7, 0], [$tee['qty'], $tee['revenue'], $tee['cost'], $tee['profit'], $tee['margin'], $tee['no_cost']]);
        $this->assertEquals(1, collect($byProduct['rows'])->firstWhere('name', 'Cap')['no_cost']);
        $this->assertEquals([400.0, 190.0, 210.0, 52.5, 1], [$byProduct['totals']['revenue'], $byProduct['totals']['cost'], $byProduct['totals']['profit'], $byProduct['totals']['margin'], $byProduct['totals']['no_cost']]);

        $byDay = $svc->find('profit.by_day')->run($in);
        $this->assertSame(['2026-10-01', '2026-10-02'], array_column($byDay['rows'], 'day'));
        $this->assertEquals([300.0, 120.0, 180.0], [$byDay['rows'][0]['revenue'], $byDay['rows'][0]['cost'], $byDay['rows'][0]['profit']]);

        $byOrder = $svc->find('profit.by_order')->run($in);
        $this->assertCount(2, $byOrder['rows']);
        $this->assertEquals(30.0, collect($byOrder['rows'])->firstWhere('invoice', $b->fresh()->invoice_id)['profit']);
    }

    public function test_delivery_turns_a_preorder_into_profit(): void
    {
        $d = $this->invoice('2026-10-03', ['sale_type' => 'preorder', 'fulfillment_status' => 'pre_ordered']);
        $this->line($d, 'Tee', 3, 300, 0, 100);
        $in = ['from' => '2026-10-01', 'to' => '2026-10-31'];
        $this->assertSame([], app(ReportRegistry::class)->find('profit.by_day')->run($in)['rows']);

        $d->forceFill(['fulfillment_status' => 'delivered'])->save();

        $this->assertEquals(0.0, app(ReportRegistry::class)->find('profit.by_day')->run($in)['rows'][0]['cost'] - 300);
    }

    private function purchase(string $status, string $date, float $total, float $due, string $supplier, array $items = []): PurchaseImport
    {
        $p = PurchaseImport::create(['original_filename' => 'x', 'supplier' => $supplier, 'status' => $status, 'invoice_date' => $date, 'total_amount' => $total, 'amount_paid' => $total - $due, 'due' => $due]);
        foreach ($items as [$name, $qty, $cost]) {
            PurchaseImportItem::create(['purchase_import_id' => $p->id, 'product_name' => $name, 'quantity' => $qty, 'unit_cost' => $cost, 'total_cost' => $qty * $cost]);
        }

        return $p;
    }

    public function test_purchase_reports_count_only_received_goods(): void
    {
        $this->purchase('received', '2026-10-02', 1000, 400, 'Acme', [['Tee', 10, 60], ['Cap', 5, 80]]);
        $this->purchase('partial', '2026-10-05', 500, 500, 'Acme', [['Tee', 5, 100]]);
        $this->purchase('received', '2026-10-06', 300, 0, 'Beta', [['Mug', 3, 100]]);
        $this->purchase('draft', '2026-10-06', 9999, 9999, 'Acme', [['Tee', 99, 100]]);
        $this->purchase('ordered', '2026-10-06', 8888, 8888, 'Acme');
        $this->purchase('received', '2026-09-01', 7777, 0, 'Acme');       // outside the range
        $svc = app(ReportRegistry::class);
        $in = ['from' => '2026-10-01', 'to' => '2026-10-31'];

        $s = $svc->find('purchase.by_supplier')->run($in);
        $this->assertSame(['Acme', 'Beta'], array_column($s['rows'], 'supplier'));
        $this->assertEquals([2, 1500.0, 1100.0, 900.0], [$s['rows'][0]['purchases'], $s['rows'][0]['total'], $s['rows'][0]['paid'], $s['rows'][0]['due']]);
        $this->assertEquals([1800.0, 900.0], [$s['totals']['total'], $s['totals']['due']]);

        $p = $svc->find('purchase.by_product')->run($in);
        $tee = collect($p['rows'])->firstWhere('name', 'Tee');
        $this->assertEquals([2, 15, 1100.0], [$tee['purchases'], $tee['qty'], $tee['total']]);
        $this->assertEquals(73.33, $tee['average']);
    }

    public function test_supplier_aging_buckets_open_dues_by_invoice_age(): void
    {
        $today = now();
        $this->purchase('received', $today->copy()->subDays(10)->toDateString(), 100, 100, 'Acme');
        $this->purchase('received', $today->copy()->subDays(45)->toDateString(), 200, 200, 'Acme');
        $this->purchase('received', $today->copy()->subDays(75)->toDateString(), 300, 300, 'Beta');
        $this->purchase('received', $today->copy()->subDays(200)->toDateString(), 400, 400, 'Beta');
        $this->purchase('received', $today->copy()->subDays(5)->toDateString(), 500, 0, 'Paid');      // nothing due
        $this->purchase('cancelled', $today->copy()->subDays(5)->toDateString(), 600, 600, 'Gone');

        $r = app(ReportRegistry::class)->find('purchase.supplier_aging');
        $out = $r->run();

        $this->assertFalse($out['uses_dates']);
        $this->assertSame(['Beta', 'Acme'], array_column($out['rows'], 'supplier'));
        $this->assertEquals([0.0, 0.0, 300.0, 400.0, 700.0], [$out['rows'][0]['d30'], $out['rows'][0]['d60'], $out['rows'][0]['d90'], $out['rows'][0]['d90p'], $out['rows'][0]['due']]);
        $this->assertEquals([100.0, 200.0, 300.0], [$out['rows'][1]['d30'], $out['rows'][1]['d60'], $out['rows'][1]['due']]);
        $this->assertEquals(1000.0, $out['totals']['due']);
    }

    public function test_profit_reports_need_the_profit_permission(): void
    {
        $viewer = User::factory()->create();
        $viewer->roles()->attach(Role::where('name', 'report_viewer')->firstOrFail());
        $this->actingAs($viewer);

        $this->get(route('reports.show', 'sales.by_day'))->assertOk();
        $this->get(route('reports.show', 'profit.by_day'))->assertForbidden();
        $this->get(route('reports.export', ['key' => 'profit.by_product', 'format' => 'csv']))->assertForbidden();
        $this->get(route('reports.index'))->assertInertia(fn ($p) => $p->has('groups.sales')->has('groups.purchase')->missing('groups.profit'));
    }
}
