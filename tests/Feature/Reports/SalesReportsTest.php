<?php

namespace Tests\Feature\Reports;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Role;
use App\Models\User;
use App\Services\Reports\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SalesReportsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->roles()->attach(Role::where('name', 'super_admin')->firstOrFail());

        return $u;
    }

    private function invoice(string $day, float $total, array $over = [], ?Customer $c = null): Invoice
    {
        $i = Invoice::create(['name' => $c?->name ?? 'Walk', 'phone' => $c?->phone ?? '0170', 'total' => (string) $total, 'customer_id' => $c?->id]);
        $i->forceFill(array_merge(['grand_total' => $total, 'discount_total' => 10, 'tax_total' => 5, 'delivery_charge' => 20, 'fulfillment_status' => 'confirmed', 'stock_state' => 'none', 'created_at' => $day.' 10:00:00'], $over))->save();

        return $i;
    }

    public function test_sales_by_day_totals_and_exclusions(): void
    {
        $this->invoice('2026-10-01', 100);
        $this->invoice('2026-10-01', 300);
        $this->invoice('2026-10-02', 50);
        $this->invoice('2026-10-02', 999, ['fulfillment_status' => 'cancelled']);
        $this->invoice('2026-10-02', 888, ['fulfillment_status' => 'returned']);
        $this->invoice('2026-10-02', 777, ['sale_type' => 'preorder', 'fulfillment_status' => 'pre_ordered']);   // deposit, not revenue
        $this->invoice('2026-10-03', 200, ['sale_type' => 'preorder', 'fulfillment_status' => 'delivered']);      // recognised on delivery
        $this->invoice('2026-09-30', 4000);                                                                       // outside the range

        $r = app(ReportRegistry::class)->find('sales.by_day')->run(['from' => '2026-10-01', 'to' => '2026-10-03']);

        $this->assertSame(['2026-10-01', '2026-10-02', '2026-10-03'], array_column($r['rows'], 'day'));
        $this->assertEquals([2, 400.0, 20.0], [$r['rows'][0]['orders'], $r['rows'][0]['total'], $r['rows'][0]['discount']]);
        $this->assertEquals([1, 50.0], [$r['rows'][1]['orders'], $r['rows'][1]['total']]);
        $this->assertEquals([4, 650.0, 40.0, 162.5], [$r['totals']['orders'], $r['totals']['total'], $r['totals']['delivery'] - 40, $r['totals']['average']]);
    }

    public function test_sales_by_product_groups_lines_and_respects_search(): void
    {
        $a = $this->invoice('2026-10-01', 300);
        $b = $this->invoice('2026-10-02', 100);
        $gone = $this->invoice('2026-10-02', 900, ['fulfillment_status' => 'cancelled']);
        foreach ([[$a, 'Tee', 'T1', 2, 200], [$b, 'Tee', 'T1', 1, 90], [$a, 'Cap', 'C1', 1, 100], [$gone, 'Tee', 'T1', 9, 900]] as [$inv, $name, $sku, $qty, $line]) {
            InvoiceItem::create(['invoice_id' => $inv->id, 'product_variant_id' => null, 'name' => $name, 'sku' => $sku, 'qty' => $qty, 'unit_price' => 100, 'discount' => 0, 'line_total' => $line]);
        }
        $svc = app(ReportRegistry::class)->find('sales.by_product');

        $r = $svc->run(['from' => '2026-10-01', 'to' => '2026-10-31']);
        $this->assertSame(['Tee', 'Cap'], array_column($r['rows'], 'name'));            // biggest revenue first
        $this->assertEquals([2, 3, 290.0], [$r['rows'][0]['orders'], $r['rows'][0]['qty'], $r['rows'][0]['revenue']]);
        $this->assertEquals(390.0, $r['totals']['revenue']);                             // the cancelled order's lines are excluded
        $this->assertSame(['Cap'], array_column($svc->run(['from' => '2026-10-01', 'to' => '2026-10-31', 'q' => 'c1'])['rows'], 'name'));
    }

    public function test_sales_by_customer(): void
    {
        $rina = Customer::create(['name' => 'Rina', 'phone' => '01711111111']);
        $this->invoice('2026-10-01', 100, [], $rina);
        $this->invoice('2026-10-05', 300, [], $rina);
        $this->invoice('2026-10-02', 50);

        $r = app(ReportRegistry::class)->find('sales.by_customer')->run(['from' => '2026-10-01', 'to' => '2026-10-31']);

        $this->assertSame(['Rina', '(walk-in / no customer)'], array_column($r['rows'], 'name'));
        $this->assertEquals([2, 400.0, 200.0, '2026-10-05'], [$r['rows'][0]['orders'], $r['rows'][0]['total'], $r['rows'][0]['average'], $r['rows'][0]['last_order']]);
    }

    public function test_default_range_swapped_dates_and_bad_input(): void
    {
        $svc = app(ReportRegistry::class)->find('sales.by_day');
        $f = $svc->normalise(['from' => '2026-10-10', 'to' => '2026-10-01']);
        $this->assertSame(['2026-10-01', '2026-10-10'], [$f['from'], $f['to']]);
        $d = $svc->normalise(['from' => 'garbage']);
        $this->assertSame(now()->startOfMonth()->toDateString(), $d['from']);
        $this->assertSame(now()->toDateString(), $d['to']);
    }

    public function test_pages_render_and_exports_download(): void
    {
        $this->invoice('2026-10-01', 100);
        $this->actingAs($this->admin());

        $this->get(route('reports.index'))->assertInertia(fn (Assert $p) => $p->component('reports/Index')->has('groups.sales', 3));
        $this->get(route('reports.show', 'sales.by_day').'?from=2026-10-01&to=2026-10-31')->assertInertia(fn (Assert $p) => $p->component('reports/Show')->where('report.key', 'sales.by_day')->has('report.rows', 1)->where('report.totals.total', 100));

        $csv = $this->get(route('reports.export', ['key' => 'sales.by_day', 'format' => 'csv', 'from' => '2026-10-01', 'to' => '2026-10-31']));
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $body = $csv->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $lines = explode("\n", trim($body));
        $this->assertSame('Day,Orders,Discounts,Tax,Delivery,Total,"Average order"', ltrim($lines[0], "\xEF\xBB\xBF"));
        $this->assertSame('2026-10-01,1,10,5,20,100,100', $lines[1]);
        $this->assertStringStartsWith('Total,1,10,5,20,100,100', $lines[2]);

        $pdf = $this->get(route('reports.export', ['key' => 'sales.by_day', 'format' => 'pdf', 'from' => '2026-10-01', 'to' => '2026-10-31']));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_permissions_and_unknown_reports(): void
    {
        $this->actingAs(User::factory()->create()); // no role
        $this->get(route('reports.show', 'sales.by_day'))->assertForbidden();
        $this->get(route('reports.export', ['key' => 'sales.by_day', 'format' => 'csv']))->assertForbidden();
        $this->get(route('reports.index'))->assertInertia(fn (Assert $p) => $p->where('groups', []));

        $viewer = User::factory()->create();
        $viewer->roles()->attach(Role::where('name', 'report_viewer')->firstOrFail());
        $this->actingAs($viewer)->get(route('reports.show', 'sales.by_day'))->assertOk();

        $this->actingAs($this->admin());
        $this->get('/reports/nope.nothing')->assertNotFound();
        $this->get(route('reports.export', ['key' => 'sales.by_day', 'format' => 'xml']))->assertNotFound();
    }
}
