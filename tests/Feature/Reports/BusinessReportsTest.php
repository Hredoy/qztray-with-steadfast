<?php

namespace Tests\Feature\Reports;

use App\Models\CashAccount;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PreorderDemand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Services\CashLedgerService;
use App\Services\Reports\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BusinessReportsTest extends TestCase
{
    use RefreshDatabase;

    private function report(string $key, array $in = []): array
    {
        return app(ReportRegistry::class)->find($key)->run($in);
    }

    private function customer(string $name, int $orders, float $spent, ?int $lastDaysAgo = null, ?string $createdAt = null): Customer
    {
        $c = Customer::create(['name' => $name, 'phone' => '0171'.random_int(1000000, 9999999)]);
        DB::table('customers')->where('id', $c->id)->update([
            'orders_count' => $orders, 'total_spent' => $spent, 'last_order_at' => $lastDaysAgo === null ? null : now()->subDays($lastDaysAgo), 'first_order_at' => $lastDaysAgo === null ? null : now()->subDays($lastDaysAgo),
            'created_at' => $createdAt ?? now(),
        ]);

        return $c->fresh();
    }

    public function test_top_customers_rank_by_lifetime_spend_and_filter_by_segment(): void
    {
        $this->customer('Big', 6, 6000, 5);
        $this->customer('Old', 3, 900, 500);
        $this->customer('NoOrders', 0, 0);

        $r = $this->report('customer.top');

        $this->assertSame(['Big', 'Old'], array_column($r['rows'], 'name'));
        $this->assertSame(['champion', 'lost'], array_column($r['rows'], 'segment'));
        $this->assertEquals([6900.0, 9], [$r['totals']['spent'], $r['totals']['orders']]);
        $this->assertSame(['Old'], array_column($this->report('customer.top', ['segment' => 'lost'])['rows'], 'name'));
    }

    public function test_customer_receivables_age_open_dues(): void
    {
        $c = $this->customer('Owes', 1, 0, 1);
        foreach ([[10, 100, 'confirmed'], [70, 200, 'confirmed'], [120, 400, 'confirmed'], [5, 999, 'cancelled']] as [$days, $due, $status]) {
            $i = Invoice::create(['name' => 'Owes', 'total' => (string) $due, 'customer_id' => $c->id]);
            $i->forceFill(['due_amount' => $due, 'fulfillment_status' => $status, 'stock_state' => 'none', 'created_at' => now()->subDays($days)])->save();
        }

        $r = $this->report('customer.receivables');

        $this->assertCount(1, $r['rows']);
        $this->assertEquals([3, 100.0, 0.0, 200.0, 400.0, 700.0], [$r['rows'][0]['invoices'], $r['rows'][0]['d30'], $r['rows'][0]['d60'], $r['rows'][0]['d90'], $r['rows'][0]['d90p'], $r['rows'][0]['due']]);
    }

    public function test_acquisition_counts_signups_and_conversion_per_month(): void
    {
        $this->customer('A', 2, 200, 3, '2026-09-10 10:00:00');
        $this->customer('B', 0, 0, null, '2026-09-20 10:00:00');
        $this->customer('C', 1, 50, 2, '2026-10-02 10:00:00');

        $r = $this->report('customer.acquisition', ['from' => '2026-09-01', 'to' => '2026-10-31']);

        $this->assertSame(['2026-09', '2026-10'], array_column($r['rows'], 'month'));
        $this->assertEquals([2, 1, 50.0], [$r['rows'][0]['new'], $r['rows'][0]['ordered'], $r['rows'][0]['rate']]);
        $this->assertEquals([3, 2, 66.7], [$r['totals']['new'], $r['totals']['ordered'], $r['totals']['rate']]);
    }

    public function test_cash_book_lists_movements_with_in_out_and_account_filter(): void
    {
        $cash = CashAccount::create(['name' => 'Cash', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
        $bank = CashAccount::create(['name' => 'Bank', 'type' => 'bank', 'opening_balance' => 0, 'current_balance' => 0]);
        $ledger = app(CashLedgerService::class);
        $ledger->post($cash, 'sale', 1, 500);
        $ledger->post($cash, 'expense', 2, -120);
        $ledger->post($bank, 'sale', 3, 900);

        $r = $this->report('finance.cash_book', ['from' => now()->toDateString(), 'to' => now()->toDateString()]);
        $this->assertCount(3, $r['rows']);
        $this->assertEquals([1400.0, 120.0], [$r['totals']['in'], $r['totals']['out']]);

        $only = $this->report('finance.cash_book', ['from' => now()->toDateString(), 'to' => now()->toDateString(), 'account' => 'Cash']);
        $this->assertEquals([500.0, 0.0, 500.0], [$only['rows'][0]['in'], $only['rows'][0]['out'], $only['rows'][0]['balance']]);
        $this->assertEquals([0.0, 120.0, 380.0], [$only['rows'][1]['in'], $only['rows'][1]['out'], $only['rows'][1]['balance']]);
        $this->assertEqualsCanonicalizing(['Cash', 'Bank'], app(ReportRegistry::class)->find('finance.cash_book')->filters()[0]['options']);
    }

    public function test_profit_and_loss_ties_sales_cost_and_expenses_together(): void
    {
        $inv = Invoice::create(['name' => 'C', 'total' => '0']);
        $inv->forceFill(['grand_total' => 1160, 'tax_total' => 100, 'delivery_charge' => 60, 'fulfillment_status' => 'confirmed', 'stock_state' => 'none', 'created_at' => '2026-10-05 10:00:00'])->save();
        InvoiceItem::create(['invoice_id' => $inv->id, 'product_variant_id' => null, 'name' => 'Tee', 'sku' => 'T', 'qty' => 4, 'unit_price' => 0, 'tax_amount' => 100, 'line_total' => 1100, 'cost_snapshot' => 150]);
        $gone = Invoice::create(['name' => 'C', 'total' => '0']);
        $gone->forceFill(['grand_total' => 5000, 'fulfillment_status' => 'cancelled', 'created_at' => '2026-10-06 10:00:00'])->save();
        Expense::create(['category' => 'rent', 'amount' => 200, 'date' => '2026-10-10']);
        Expense::create(['category' => 'ads', 'amount' => 50, 'date' => '2026-10-11']);
        Expense::create(['category' => 'rent', 'amount' => 999, 'date' => '2026-09-10']);

        $r = $this->report('finance.pnl', ['from' => '2026-10-01', 'to' => '2026-10-31']);
        $by = collect($r['rows'])->pluck('amount', 'line');

        $this->assertEquals(1000.0, $by['Sales (ex tax, ex delivery)']);      // 1160 - 100 - 60
        $this->assertEquals(60.0, $by['Delivery charges']);
        $this->assertEquals(-600.0, $by['Cost of goods sold']);                // 4 x 150
        $this->assertEquals(460.0, $by['Gross profit']);
        $this->assertEquals(-200.0, $by['Expense: rent']);
        $this->assertEquals(-250.0, $by['Total expenses']);
        $this->assertEquals(210.0, $by['Net profit']);
        $this->assertNull($r['totals']);
    }

    public function test_courier_performance_rates(): void
    {
        $steady = Courier::firstOrCreate(['code' => 'steadfast'], ['name' => 'Steadfast', 'driver' => 'steadfast', 'active' => true]);
        $steady->update(['name' => 'Steadfast']);
        $pathao = Courier::firstOrCreate(['code' => 'pathao'], ['name' => 'Pathao', 'driver' => 'pathao', 'active' => true]);
        $pathao->update(['name' => 'Pathao']);
        foreach ([['delivered', 100, $steady], ['delivered', 200, $steady], ['returned', 50, $steady], ['booked', 70, $steady], ['delivered', 300, $pathao]] as $n => [$status, $cod, $courier]) {
            $inv = Invoice::create(['name' => 'C', 'total' => '0']);
            Shipment::create(['invoice_id' => $inv->id, 'courier_id' => $courier->id, 'consignment_id' => "C$n", 'status' => $status, 'cod_amount' => $cod, 'cost' => 10, 'booked_at' => now()]);
        }

        $r = $this->report('courier.performance', ['from' => now()->toDateString(), 'to' => now()->toDateString()]);

        $this->assertSame(['Steadfast', 'Pathao'], array_column($r['rows'], 'courier'));
        $s = $r['rows'][0];
        $this->assertEquals([4, 2, 1, 1, 66.7, 33.3, 420.0, 300.0, 40.0], [$s['shipments'], $s['delivered'], $s['returned'], $s['open'], $s['delivery_rate'], $s['return_rate'], $s['cod'], $s['cod_delivered'], $s['cost']]);
        $this->assertEquals([5, 75.0, 25.0], [$r['totals']['shipments'], $r['totals']['delivery_rate'], $r['totals']['return_rate']]);
    }

    public function test_preorder_reports(): void
    {
        $v = ProductVariant::create(['product_id' => Product::create(['name' => 'Drop', 'status' => 'preorder_only'])->id, 'variant_name' => 'M', 'sku' => 'D1', 'sale_price' => 100, 'stock' => 0]);
        $mk = function (string $status, float $total, float $paid, int $daysAgo) {
            $i = Invoice::create(['name' => 'P'.$daysAgo, 'phone' => '0170', 'total' => (string) $total]);
            $i->forceFill(['sale_type' => 'preorder', 'fulfillment_status' => $status, 'grand_total' => $total, 'paid_amount' => $paid, 'due_amount' => $total - $paid, 'stock_state' => 'none', 'created_at' => now()->subDays($daysAgo)])->save();

            return $i;
        };
        $old = $mk('pre_ordered', 300, 100, 20);
        $ready = $mk('ready', 200, 200, 5);
        $mk('cancelled', 999, 0, 3);
        $mk('delivered', 500, 500, 30);
        PreorderDemand::create(['invoice_id' => $old->id, 'variant_id' => $v->id, 'qty' => 3, 'status' => 'open', 'deposit_at' => now()->subDays(20)]);
        PreorderDemand::create(['invoice_id' => $ready->id, 'variant_id' => $v->id, 'qty' => 2, 'status' => 'ordered', 'deposit_at' => now()->subDays(5)]);

        $open = $this->report('preorder.open');
        $this->assertCount(2, $open['rows']);
        $this->assertEquals([500.0, 300.0, 200.0], [$open['totals']['total'], $open['totals']['deposit'], $open['totals']['balance']]);
        $this->assertSame('P20', $open['rows'][0]['customer']);   // oldest first
        $this->assertEquals(20, $open['rows'][0]['age']);
        $this->assertCount(1, $this->report('preorder.open', ['status' => 'ready'])['rows']);

        $demand = $this->report('preorder.demand');
        $this->assertCount(1, $demand['rows']);
        $this->assertEquals([5, 3, 2, 2], [$demand['rows'][0]['demanded'], $demand['rows'][0]['to_buy'], $demand['rows'][0]['ordered'], $demand['rows'][0]['customers']]);
        $this->assertSame(now()->subDays(20)->toDateString(), $demand['rows'][0]['oldest']);
    }
}
