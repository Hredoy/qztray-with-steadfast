<?php

namespace Tests\Feature\Reports;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Role;
use App\Models\User;
use App\Services\Reports\DailySummaryService;
use App\Services\Reports\DashboardSummaryService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardSummaryTest extends TestCase
{
    use RefreshDatabase;

    private function user(?string $role): User
    {
        $u = User::factory()->create();
        $role && $u->roles()->attach(Role::where('name', $role)->firstOrFail());

        return $u;
    }

    private function sale(CarbonImmutable $day, float $total, float $cost = 0, float $tax = 0): void
    {
        $i = Invoice::create(['name' => 'C', 'phone' => '0170', 'total' => (string) $total]);
        $i->forceFill(['grand_total' => $total, 'tax_total' => $tax, 'fulfillment_status' => 'confirmed', 'stock_state' => 'none', 'created_at' => $day->setTime(10, 0)])->save();
        $cost && InvoiceItem::create(['invoice_id' => $i->id, 'name' => 'Tee', 'qty' => 1, 'unit_price' => 0, 'line_total' => $total, 'cost_snapshot' => $cost]);
        app(DailySummaryService::class)->rebuild($day);
    }

    public function test_period_ranges_and_their_comparison_windows(): void
    {
        $svc = new DashboardSummaryService;
        $today = CarbonImmutable::parse('2026-10-15');
        $fmt = fn (array $r) => array_map(fn ($d) => $d->toDateString(), $r);

        $this->assertSame(['2026-10-15', '2026-10-15', '2026-10-14', '2026-10-14'], $fmt($svc->range('today', $today)));
        $this->assertSame(['2026-10-09', '2026-10-15', '2026-10-02', '2026-10-08'], $fmt($svc->range('7d', $today)));
        $this->assertSame(['2026-09-16', '2026-10-15', '2026-08-17', '2026-09-15'], $fmt($svc->range('30d', $today)));
        $this->assertSame(['2026-10-01', '2026-10-15', '2026-09-01', '2026-09-15'], $fmt($svc->range('month', $today)));
        $this->assertSame(['2026-09-01', '2026-09-30', '2026-08-01', '2026-08-31'], $fmt($svc->range('last_month', $today)));
        $this->assertSame($fmt($svc->range('month', $today)), $fmt($svc->range('nonsense', $today)));      // unknown falls back to the month
        $this->assertSame(['2026-03-01', '2026-03-31', '2026-02-01', '2026-02-28'], $fmt($svc->range('month', CarbonImmutable::parse('2026-03-31'))));   // clamps to a shorter month
    }

    public function test_totals_deltas_and_profit_come_from_the_summaries(): void
    {
        $today = CarbonImmutable::today();
        $this->sale($today, 500, cost: 200, tax: 50);
        $this->sale($today, 300);
        $this->sale($today->subDay(), 400, cost: 100);          // yesterday
        $svc = app(DashboardSummaryService::class);

        $s = $svc->forPeriod('today', withProfit: true);

        $this->assertEquals([800.0, 2, 400.0], [$s['sales']['revenue'], $s['sales']['orders'], $s['sales']['average']]);
        $this->assertEquals(100.0, $s['sales']['delta']['revenue']);        // 800 vs 400
        $this->assertEquals(0.0, $s['sales']['delta']['orders'] - 100.0);   // 2 vs 1
        $this->assertEquals(550.0, $s['profit']['gross']);                  // 800 - 50 tax - 200 cost
        $this->assertEquals(550.0, $s['profit']['net']);
        $this->assertEquals(83.3, $s['profit']['delta']['gross']);        // 550 vs yesterday's 300
        $this->assertSame([$today->toDateString()], array_column($s['series'], 'date'));

        $plain = $svc->forPeriod('today', withProfit: false);
        $this->assertArrayNotHasKey('profit', $plain);
        $this->assertArrayNotHasKey('cash', $plain);
    }

    public function test_delta_is_null_when_there_is_nothing_to_compare(): void
    {
        $this->sale(CarbonImmutable::today(), 100);

        $s = app(DashboardSummaryService::class)->forPeriod('today', false);

        $this->assertNull($s['sales']['delta']['revenue']);
    }

    public function test_widgets_follow_permissions(): void
    {
        $svc = new DashboardSummaryService;
        $this->assertEqualsCanonicalizing(['preorder', 'courier', 'actions', 'recent'], $svc->widgetsFor($this->user(null)));
        $viewer = $svc->widgetsFor($this->user('report_viewer'));
        $this->assertContains('sales', $viewer);
        $this->assertNotContains('profit', $viewer);
        $this->assertContains('profit', $svc->widgetsFor($this->user('super_admin')));
        $this->assertSame(['preorder', 'courier', 'actions', 'recent'], $svc->widgetsFor(null));
    }

    public function test_dashboard_payload_is_role_aware(): void
    {
        $this->sale(CarbonImmutable::today(), 250, cost: 100);

        $this->actingAs($this->user(null))->get(route('dashboard'))->assertInertia(fn (Assert $p) => $p->component('Dashboard')
            ->where('summary', null)->where('money', null)->where('salesGrowth', null)->has('widgets', 4));

        $this->actingAs($this->user('report_viewer'))->get(route('dashboard'))->assertInertia(fn (Assert $p) => $p
            ->where('summary.sales.revenue', 250)->missing('summary.profit')->where('money', null)->has('salesGrowth'));

        $this->actingAs($this->user('super_admin'))->get(route('dashboard', ['period' => 'today']))->assertInertia(fn (Assert $p) => $p
            ->where('period', 'today')->where('summary.sales.orders', 1)->where('summary.profit.gross', 150)->has('money.revenue')->has('summary.cash'));

        $this->actingAs($this->user('super_admin'))->get(route('dashboard', ['period' => 'bogus']))->assertInertia(fn (Assert $p) => $p->where('period', 'month'));
    }

    public function test_the_current_day_is_rebuilt_on_demand(): void
    {
        $today = CarbonImmutable::today();
        $this->sale($today, 100);
        \DB::table('daily_summaries')->where('date', $today->toDateString())->update(['revenue' => 1, 'orders' => 99]);   // stale row

        $s = app(DashboardSummaryService::class)->forPeriod('today', false);

        $this->assertEquals([100.0, 1], [$s['sales']['revenue'], $s['sales']['orders']]);
    }
}
