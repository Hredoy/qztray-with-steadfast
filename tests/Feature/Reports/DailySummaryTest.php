<?php

namespace Tests\Feature\Reports;

use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\DailySummary;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\PurchaseImport;
use App\Models\User;
use App\Services\CashLedgerService;
use App\Services\PurchaseReceivingService;
use App\Services\Reports\DailySummaryService;
use App\Services\Reports\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailySummaryTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(string $day, float $total, array $over = []): Invoice
    {
        $i = Invoice::create(['name' => 'C', 'phone' => '0170', 'total' => (string) $total]);
        $i->forceFill(array_merge(['grand_total' => $total, 'discount_total' => 10, 'tax_total' => 5, 'delivery_charge' => 20, 'fulfillment_status' => 'confirmed', 'stock_state' => 'none', 'created_at' => $day.' 10:00:00'], $over))->save();

        return $i;
    }

    public function test_rebuild_computes_a_day_from_source_tables(): void
    {
        $a = $this->invoice('2026-10-05', 300);
        InvoiceItem::create(['invoice_id' => $a->id, 'name' => 'Tee', 'qty' => 2, 'unit_price' => 0, 'line_total' => 300, 'cost_snapshot' => 70]);
        $this->invoice('2026-10-05', 100);
        $this->invoice('2026-10-05', 999, ['fulfillment_status' => 'cancelled']);                 // excluded
        $this->invoice('2026-10-05', 888, ['sale_type' => 'preorder', 'fulfillment_status' => 'pre_ordered']);  // a deposit, not revenue
        $this->invoice('2026-10-06', 50);                                                          // another day
        Expense::create(['category' => 'rent', 'amount' => 40, 'date' => '2026-10-05']);
        Customer::create(['name' => 'N', 'phone' => '01711111111'])->forceFill(['created_at' => '2026-10-05 08:00:00'])->saveQuietly();
        PurchaseImport::create(['original_filename' => 'x', 'supplier' => 'S', 'status' => 'received', 'invoice_date' => '2026-10-05', 'total_amount' => 600, 'amount_paid' => 0, 'due' => 600]);
        PurchaseImport::create(['original_filename' => 'x', 'supplier' => 'S', 'status' => 'draft', 'invoice_date' => '2026-10-05', 'total_amount' => 9999, 'amount_paid' => 0, 'due' => 0]);
        $dep = Invoice::create(['name' => 'D', 'total' => '0']);
        InvoicePayment::create(['invoice_id' => $dep->id, 'type' => 'deposit', 'amount' => 75, 'paid_at' => '2026-10-05 12:00:00']);
        InvoicePayment::create(['invoice_id' => $dep->id, 'type' => 'payment', 'amount' => 11, 'paid_at' => '2026-10-05 12:00:00']);
        $acc = CashAccount::create(['name' => 'Box', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
        app(CashLedgerService::class)->post($acc, 'sale', 1, 500);
        \DB::table('cash_ledger_entries')->update(['created_at' => '2026-10-05 11:00:00']);

        $s = app(DailySummaryService::class)->rebuild('2026-10-05');

        $this->assertEquals([2, 400.0, 20.0, 10.0, 40.0, 140.0], [$s->orders, $s->revenue, $s->discounts, $s->tax, $s->delivery, $s->cogs]);
        $this->assertEquals([600.0, 1, 40.0], [$s->purchases, $s->purchase_count, $s->expenses]);
        $this->assertEquals([500.0, 0.0, 1, 75.0], [$s->cash_in, $s->cash_out, $s->new_customers, $s->preorder_deposits]);
        $this->assertNotNull($s->built_at);
        $this->assertEquals(50.0, app(DailySummaryService::class)->rebuild('2026-10-06')->revenue);
    }

    public function test_rebuild_is_idempotent_and_range_counts_days(): void
    {
        $this->invoice('2026-10-05', 100);
        $svc = app(DailySummaryService::class);

        $svc->rebuild('2026-10-05');
        $svc->rebuild('2026-10-05');
        $this->assertSame(3, $svc->rebuildRange('2026-10-04', '2026-10-06'));

        $this->assertSame(3, DailySummary::whereBetween('date', ['2026-10-04', '2026-10-06'])->count());   // (invoice events also keep today's row)
        $this->assertEquals(100.0, DailySummary::find('2026-10-05')->revenue);
        $this->assertEquals(0.0, DailySummary::find('2026-10-04')->revenue);
    }

    public function test_summaries_add_up_to_the_sales_and_profit_reports(): void
    {
        foreach ([['2026-10-01', 100], ['2026-10-01', 250], ['2026-10-02', 75], ['2026-10-03', 40]] as [$day, $total]) {
            $i = $this->invoice($day, $total);
            InvoiceItem::create(['invoice_id' => $i->id, 'name' => 'Tee', 'qty' => 1, 'unit_price' => 0, 'tax_amount' => 5, 'line_total' => $total, 'cost_snapshot' => 20]);
        }
        $this->invoice('2026-10-02', 500, ['fulfillment_status' => 'returned']);
        app(DailySummaryService::class)->rebuildRange('2026-10-01', '2026-10-31');
        $in = ['from' => '2026-10-01', 'to' => '2026-10-31'];
        $sales = app(ReportRegistry::class)->find('sales.by_day')->run($in);
        $profit = app(ReportRegistry::class)->find('profit.by_day')->run($in);

        $this->assertEquals($sales['totals']['total'], DailySummary::sum('revenue'));
        $this->assertEquals($sales['totals']['orders'], DailySummary::sum('orders'));
        $this->assertEquals($sales['totals']['discount'], DailySummary::sum('discounts'));
        $this->assertEquals($profit['totals']['cost'], DailySummary::sum('cogs'));
        $this->assertEquals($profit['totals']['revenue'] - $profit['totals']['cost'], 4 * 0 + 465 - 5 * 4 - 80);   // 465 revenue - 20 tax - 80 cost sanity
    }

    public function test_invoice_events_keep_the_day_current_without_a_rebuild(): void
    {
        $this->assertNull(DailySummary::find('2026-10-05'));

        $i = $this->invoice('2026-10-05', 300);
        $this->assertEquals(300.0, DailySummary::find('2026-10-05')->revenue);              // created

        $i->forceFill(['fulfillment_status' => 'cancelled'])->save();
        $this->assertEquals(0.0, DailySummary::find('2026-10-05')->revenue);                // cancelled

        $p = $this->invoice('2026-10-05', 200, ['sale_type' => 'preorder', 'fulfillment_status' => 'ready']);
        $this->assertEquals(0.0, DailySummary::find('2026-10-05')->revenue);                // a ready pre-order is not revenue
        $p->forceFill(['fulfillment_status' => 'delivered'])->save();
        $this->assertEquals(200.0, DailySummary::find('2026-10-05')->revenue);              // recognised on delivery

        $p->delete();
        $this->assertEquals(0.0, DailySummary::find('2026-10-05')->revenue);
    }

    public function test_receiving_goods_updates_the_purchase_day(): void
    {
        $this->actingAs(User::factory()->create());
        $po = PurchaseImport::create(['original_filename' => 'x', 'supplier' => 'S', 'status' => 'ordered', 'invoice_date' => '2026-10-07', 'total_amount' => 80, 'amount_paid' => 0, 'due' => 80, 'source' => 'manual']);
        $item = $po->items()->create(['product_name' => 'Cap', 'quantity' => 4, 'unit_cost' => 20, 'total_cost' => 80]);

        app(PurchaseReceivingService::class)->receiveLines($po, [['item_id' => $item->id, 'quantity' => 4]]);

        $s = DailySummary::find('2026-10-07');
        $this->assertEquals([80.0, 1], [$s->purchases, $s->purchase_count]);
    }

    public function test_command_modes(): void
    {
        $this->invoice('2026-10-03', 100);
        $this->invoice('2026-10-05', 200);

        $this->artisan('erp:build-summaries', ['--from' => '2026-10-04', '--to' => '2026-10-05'])->expectsOutputToContain('Rebuilt 2 day(s)')->assertExitCode(0);
        $this->artisan('erp:build-summaries', ['--all' => true, '--to' => '2026-10-06'])->assertExitCode(0);

        $this->assertEquals([100.0, 200.0], [DailySummary::find('2026-10-03')->revenue + 0.0, DailySummary::find('2026-10-05')->revenue + 0.0]);
        $this->assertNotNull(DailySummary::find('2026-10-06'));
    }
}
