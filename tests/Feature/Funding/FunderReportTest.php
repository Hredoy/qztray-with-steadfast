<?php

namespace Tests\Feature\Funding;

use App\Models\Funder;
use App\Models\FunderLedgerEntry;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use App\Models\PurchaseImportItem;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Models\Warehouse;
use App\Services\Funding\FunderReport;
use App\Services\Funding\FunderTagging;
use App\Services\Reports\ReportRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FunderReportTest extends TestCase
{
    use RefreshDatabase;

    private function funder(string $name, bool $returnCapital, float $share): Funder
    {
        return Funder::create(['name' => $name, 'is_owner' => false, 'return_capital' => $returnCapital, 'profit_share_pct' => $share, 'is_active' => true]);
    }

    private function variant(string $name, ?int $funderId, array $costs = []): ProductVariant
    {
        $p = Product::create(['name' => $name, 'funder_id' => $funderId]);

        return $p->variants()->create(array_merge(['sku' => $name.'-1', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0], $costs));
    }

    private function invoice(string $day = '2026-11-10', array $over = []): Invoice
    {
        $i = Invoice::create(['name' => 'C', 'phone' => '0170', 'total' => '0']);
        $i->forceFill(array_merge(['grand_total' => 0, 'fulfillment_status' => 'confirmed', 'stock_state' => 'none', 'created_at' => $day.' 09:00:00'], $over))->save();

        return $i;
    }

    /** A sale line; $funder is the snapshot (a Funder, a variant to snapshot from, or null for an untagged legacy line). */
    private function line(Invoice $i, Funder|ProductVariant|null $who, int $qty, float $lineTotal, float $cost, float $tax = 0): InvoiceItem
    {
        $item = InvoiceItem::create([
            'invoice_id' => $i->id, 'product_variant_id' => $who instanceof ProductVariant ? $who->id : null,
            'funder_id' => $who instanceof Funder ? $who->id : null,
            'name' => $who instanceof ProductVariant ? $who->sku : 'Line', 'sku' => 'X', 'qty' => $qty, 'unit_price' => 0, 'discount' => 0,
            'tax_rate' => 0, 'tax_amount' => $tax, 'line_total' => $lineTotal, 'cost_snapshot' => $cost,
        ]);
        if ($who === null) {
            DB::table('invoice_items')->where('id', $item->id)->update(['funder_id' => null]);
        }

        return $item;
    }

    private function ledger(Funder $f, string $type, float $amount, string $date = '2026-11-15'): void
    {
        FunderLedgerEntry::create(['funder_id' => $f->id, 'type' => $type, 'amount' => $amount, 'date' => $date]);
    }

    private function row(Funder $f, ?string $from = null, ?string $to = null): array
    {
        $rows = app(FunderReport::class)->summary($from ? CarbonImmutable::parse($from) : null, $to ? CarbonImmutable::parse($to) : null);

        return $rows->firstWhere('funder_id', $f->id);
    }

    public function test_two_funders_profit_is_separate(): void
    {
        $a = $this->funder('A', false, 50);
        $b = $this->funder('B', false, 50);
        $inv = $this->invoice();
        $this->line($inv, $a, 2, 230, 60, 30);   // revenue 200, cost 120, profit 80
        $this->line($inv, $b, 1, 100, 30);       // revenue 100, cost 30, profit 70

        $ra = $this->row($a);
        $rb = $this->row($b);

        $this->assertEquals([2, 200.0, 120.0, 80.0], [$ra['sold_qty'], $ra['revenue'], $ra['cost'], $ra['profit']]);
        $this->assertEquals([1, 100.0, 30.0, 70.0], [$rb['sold_qty'], $rb['revenue'], $rb['cost'], $rb['profit']]);
        $this->assertEquals(0.0, $this->row(Funder::owner())['revenue']);
        $this->assertSame(['funder_id', 'name', 'is_owner', 'invested', 'in_stock_cost', 'sold_qty', 'revenue', 'cost', 'profit', 'expenses',
            'capital_due', 'profit_due', 'contributed', 'paid', 'capital_returned', 'profit_paid', 'adjustments', 'owed'], array_keys($ra));
    }

    public function test_cancelled_and_returned_invoices_excluded(): void
    {
        $a = $this->funder('A', true, 50);
        $this->line($this->invoice(), $a, 1, 100, 40);
        $this->line($this->invoice('2026-11-10', ['fulfillment_status' => 'cancelled']), $a, 5, 500, 10);
        $this->line($this->invoice('2026-11-10', ['fulfillment_status' => 'returned']), $a, 5, 500, 10);
        $this->line($this->invoice('2026-11-10', ['delivery_status' => 'cancelled']), $a, 5, 500, 10);
        $this->line($this->invoice('2026-11-10', ['sale_type' => 'preorder', 'fulfillment_status' => 'pre_ordered']), $a, 5, 500, 10);

        $r = $this->row($a);

        $this->assertEquals([1, 100.0, 40.0, 60.0], [$r['sold_qty'], $r['revenue'], $r['cost'], $r['profit']]);
    }

    public function test_capital_only_terms(): void
    {
        $a = $this->funder('A', true, 0);
        $this->line($this->invoice(), $a, 2, 200, 60);   // cost 120, profit 80
        $this->ledger($a, FunderLedgerEntry::TYPE_CAPITAL_IN, 500);
        $this->ledger($a, FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 50);

        $r = $this->row($a);

        $this->assertEquals([120.0, 0.0, 500.0, 50.0, 70.0], [$r['capital_due'], $r['profit_due'], $r['contributed'], $r['paid'], $r['owed']]);
    }

    public function test_profit_only_terms(): void
    {
        $a = $this->funder('A', false, 25);
        $this->line($this->invoice(), $a, 2, 200, 60);   // profit 80 -> 25% = 20
        $this->ledger($a, FunderLedgerEntry::TYPE_PROFIT_PAID, 5);
        $this->ledger($a, FunderLedgerEntry::TYPE_ADJUSTMENT, 3);

        $r = $this->row($a);

        $this->assertEquals([0.0, 20.0, 5.0, 18.0], [$r['capital_due'], $r['profit_due'], $r['paid'], $r['owed']]);
    }

    public function test_both_terms(): void
    {
        $a = $this->funder('A', true, 50);
        $this->line($this->invoice(), $a, 2, 200, 60);   // cost 120, profit 80 -> 40
        $this->ledger($a, FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 100);
        $this->ledger($a, FunderLedgerEntry::TYPE_PROFIT_PAID, 10);
        $this->ledger($a, FunderLedgerEntry::TYPE_ADJUSTMENT, -5);

        $r = $this->row($a);

        $this->assertEquals([120.0, 40.0, 110.0, 45.0], [$r['capital_due'], $r['profit_due'], $r['paid'], $r['owed']]);
    }

    public function test_net_loss_clamps_profit_due_to_zero(): void
    {
        $a = $this->funder('A', true, 50);
        $this->line($this->invoice(), $a, 1, 100, 150);  // profit -50

        $r = $this->row($a);

        $this->assertEquals([-50.0, 150.0, 0.0, 150.0], [$r['profit'], $r['capital_due'], $r['profit_due'], $r['owed']]);
    }

    public function test_total_profit_across_funders_equals_profit_report_total(): void
    {
        $a = $this->funder('A', true, 50);
        $b = $this->funder('B', false, 30);
        $owner = Funder::owner();
        $i1 = $this->invoice('2026-11-01');
        $this->line($i1, $a, 2, 230, 60, 30);
        $this->line($i1, $b, 3, 300, 70);
        $this->line($i1, $owner, 1, 90, 20);
        $this->line($i1, null, 1, 50, 10);           // legacy untagged line counts as the owner
        $i2 = $this->invoice('2026-11-20', ['sale_type' => 'preorder', 'fulfillment_status' => 'delivered']);
        $this->line($i2, $a, 1, 120, 100);
        $this->line($this->invoice('2026-11-05', ['fulfillment_status' => 'returned']), $b, 4, 400, 10);
        $this->line($this->invoice('2026-12-05'), $b, 4, 400, 10);   // outside the range

        $rows = app(FunderReport::class)->summary(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));
        $report = app(ReportRegistry::class)->find('profit.by_day')->run(['from' => '2026-11-01', 'to' => '2026-11-30']);

        $this->assertEquals($report['totals']['profit'], round($rows->sum('profit'), 2));
        $this->assertEquals($report['totals']['revenue'], round($rows->sum('revenue'), 2));
        $this->assertEquals($report['totals']['cost'], round($rows->sum('cost'), 2));
        $this->assertEquals(140.0, $rows->firstWhere('funder_id', $owner->id)['revenue']);
    }

    public function test_retag_after_sale_does_not_move_past_profit(): void
    {
        $a = $this->funder('A', false, 50);
        $b = $this->funder('B', false, 50);
        $v = $this->variant('Tee', $a->id);
        $this->line($this->invoice(), $v, 1, 100, 40);

        app(FunderTagging::class)->assignProducts([$v->product_id], $b->id, false);

        $this->assertEquals(60.0, $this->row($a)['profit']);
        $this->assertEquals(0.0, $this->row($b)['profit']);
    }

    public function test_owner_row_never_owes(): void
    {
        $owner = Funder::owner();
        $this->line($this->invoice(), $owner, 1, 100, 40);
        $this->ledger($owner, FunderLedgerEntry::TYPE_ADJUSTMENT, 30);

        $r = $this->row($owner);

        $this->assertTrue($r['is_owner']);
        $this->assertEquals([60.0, 0.0], [$r['profit'], $r['owed']]);
    }

    public function test_date_range_filters_sales_and_ledger(): void
    {
        $a = $this->funder('A', true, 0);
        $this->line($this->invoice('2026-10-10'), $a, 1, 100, 40);
        $this->line($this->invoice('2026-11-10'), $a, 1, 100, 30);
        $this->ledger($a, FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 10, '2026-10-12');
        $this->ledger($a, FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 5, '2026-11-12');

        $r = $this->row($a, '2026-11-01', '2026-11-30');
        $all = $this->row($a);

        $this->assertEquals([30.0, 5.0, 25.0], [$r['cost'], $r['paid'], $r['owed']]);
        $this->assertEquals([70.0, 15.0, 55.0], [$all['cost'], $all['paid'], $all['owed']]);
    }

    public function test_ledger_entry_on_the_to_day_is_included(): void
    {
        $a = $this->funder('A', true, 0);
        $this->ledger($a, FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 7, '2026-11-30');
        $this->ledger($a, FunderLedgerEntry::TYPE_CAPITAL_IN, 9, '2026-11-01');

        $r = $this->row($a, '2026-11-01', '2026-11-30');

        $this->assertEquals([7.0, 9.0], [$r['paid'], $r['contributed']]);
    }

    public function test_outstanding_equals_summary_owed_with_no_range(): void
    {
        $a = $this->funder('A', true, 50);
        $b = $this->funder('B', false, 25);
        $owner = Funder::owner();
        $inv = $this->invoice();
        $this->line($inv, $a, 2, 200, 60);
        $this->line($inv, $b, 1, 100, 20);
        $this->line($inv, $owner, 1, 100, 20);
        $this->ledger($a, FunderLedgerEntry::TYPE_PROFIT_PAID, 15);
        $this->ledger($b, FunderLedgerEntry::TYPE_ADJUSTMENT, 4);

        $out = app(FunderReport::class)->outstanding();
        $summary = app(FunderReport::class)->summary()->pluck('owed', 'funder_id');

        $this->assertEquals($summary->all(), $out->all());
        $this->assertEquals([145.0, 24.0, 0.0], [$out[$a->id], $out[$b->id], $out[$owner->id]]);
    }

    public function test_outstanding_is_the_all_time_balance_not_a_period_figure(): void
    {
        $a = $this->funder('A', true, 0);
        $this->line($this->invoice('2026-01-15'), $a, 1, 200, 100);   // capital due 100 in January
        $this->ledger($a, FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 60, '2026-02-10');

        $feb = $this->row($a, '2026-02-01', '2026-02-28');

        $this->assertEquals(-60.0, $feb['owed']);                     // period figure: no dues in Feb, 60 paid
        $this->assertEquals(40.0, app(FunderReport::class)->outstanding()[$a->id]);
    }

    public function test_invested_uses_received_quantity_times_unit_cost(): void
    {
        $a = $this->funder('A', true, 0);
        $p = PurchaseImport::create(['original_filename' => 'x', 'supplier' => 'S', 'status' => 'partial', 'total_amount' => 200, 'funder_id' => $a->id]);
        $item = PurchaseImportItem::create(['purchase_import_id' => $p->id, 'product_name' => 'Tee', 'quantity' => 10, 'unit_cost' => 20, 'total_cost' => 200]);
        $receipt = PurchaseReceipt::create(['purchase_import_id' => $p->id, 'received_at' => now()]);
        // the receipt line may carry the variant's old cost; invested uses what the purchase paid (20)
        PurchaseReceiptItem::create(['purchase_receipt_id' => $receipt->id, 'purchase_import_item_id' => $item->id, 'quantity' => 4, 'unit_cost' => 99]);
        PurchaseReceiptItem::create(['purchase_receipt_id' => $receipt->id, 'purchase_import_item_id' => $item->id, 'quantity' => 2, 'unit_cost' => 99]);

        // legacy purchase marked received before receipts existed: ordered quantity counts as received
        $legacy = PurchaseImport::create(['original_filename' => 'y', 'supplier' => 'S', 'status' => 'received', 'total_amount' => 100, 'funder_id' => $a->id]);
        PurchaseImportItem::create(['purchase_import_id' => $legacy->id, 'product_name' => 'Cap', 'quantity' => 2, 'unit_cost' => 50, 'total_cost' => 100]);

        // nothing received yet: not invested
        $draft = PurchaseImport::create(['original_filename' => 'z', 'supplier' => 'S', 'status' => 'ordered', 'total_amount' => 500, 'funder_id' => $a->id]);
        PurchaseImportItem::create(['purchase_import_id' => $draft->id, 'product_name' => 'Bag', 'quantity' => 5, 'unit_cost' => 100, 'total_cost' => 500]);

        // untagged purchase counts as the owner
        $untagged = PurchaseImport::create(['original_filename' => 'w', 'supplier' => 'S', 'status' => 'received', 'total_amount' => 30]);
        PurchaseImportItem::create(['purchase_import_id' => $untagged->id, 'product_name' => 'Pin', 'quantity' => 3, 'unit_cost' => 10, 'total_cost' => 30]);

        $this->assertEquals(220.0, $this->row($a)['invested']);
        $this->assertEquals(30.0, $this->row(Funder::owner())['invested']);
    }

    public function test_in_stock_cost_uses_on_hand_across_warehouses_and_cost_fallbacks(): void
    {
        $a = $this->funder('A', true, 0);
        $wh1 = Warehouse::where('is_default', true)->firstOrFail();
        $wh2 = Warehouse::create(['name' => 'Second', 'is_default' => false, 'is_active' => true]);
        $avg = $this->variant('Avg', $a->id, ['avg_cost' => 12, 'last_cost' => 15, 'cost_price' => 9]);
        $last = $this->variant('Last', $a->id, ['avg_cost' => null, 'last_cost' => 15, 'cost_price' => 9]);
        $base = $this->variant('Base', $a->id, ['avg_cost' => null, 'last_cost' => null, 'cost_price' => 9]);
        $untagged = $this->variant('Owner', null, ['avg_cost' => 10]);
        $levels = [[$avg, $wh1, 2], [$avg, $wh2, 1], [$last, $wh1, 3], [$base, $wh2, 4], [$untagged, $wh1, 5]];
        foreach ($levels as [$v, $w, $qty]) {
            DB::table('stock_levels')->insert(['product_variant_id' => $v->id, 'warehouse_id' => $w->id, 'on_hand' => $qty, 'reserved' => 0, 'damaged' => 0]);
        }

        // 3 x 12 + 3 x 15 + 4 x 9
        $this->assertEquals(117.0, $this->row($a)['in_stock_cost']);
        $this->assertEquals(50.0, $this->row(Funder::owner())['in_stock_cost']);
        // unsold value uses sale price (100): 10 units for A, 5 untagged for the owner
        $this->assertEquals(1000.0, app(\App\Services\Funding\FunderReport::class)->unsoldValue($a));
        $this->assertEquals(500.0, app(\App\Services\Funding\FunderReport::class)->unsoldValue(Funder::owner()));
    }

    public function test_products_breaks_a_funders_sales_down_by_product(): void
    {
        $a = $this->funder('A', false, 50);
        $tee = $this->variant('Tee', $a->id);
        $cap = $this->variant('Cap', $a->id);
        $inv = $this->invoice();
        $this->line($inv, $tee, 2, 200, 30);
        $this->line($inv, $tee, 1, 100, 30);
        $this->line($inv, $cap, 1, 50, 20);
        $this->line($this->invoice('2026-11-10', ['fulfillment_status' => 'cancelled']), $tee, 9, 900, 1);
        $this->line($inv, null, 1, 70, 10);           // untagged: owner's

        $rows = app(FunderReport::class)->products($a);
        $t = $rows->firstWhere('product_id', $tee->product_id);
        $c = $rows->firstWhere('product_id', $cap->product_id);

        $this->assertCount(2, $rows);
        $this->assertEquals(['Tee', 3, 300.0, 90.0, 210.0], [$t['name'], $t['qty'], $t['revenue'], $t['cost'], $t['profit']]);
        $this->assertEquals([1, 50.0, 20.0, 30.0], [$c['qty'], $c['revenue'], $c['cost'], $c['profit']]);
        $this->assertEquals(60.0, app(FunderReport::class)->products(Funder::owner())->sum('profit'));
    }
}
