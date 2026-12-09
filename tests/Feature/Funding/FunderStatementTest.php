<?php

namespace Tests\Feature\Funding;

use App\Models\Funder;
use App\Models\FunderLedgerEntry;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PurchaseImport;
use App\Models\PurchaseImportItem;
use App\Models\Role;
use App\Models\User;
use App\Services\Funding\FunderReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FunderStatementTest extends TestCase
{
    use RefreshDatabase;

    private function investor(): Funder
    {
        return Funder::create(['name' => 'Inv', 'is_owner' => false, 'return_capital' => true, 'profit_share_pct' => 50, 'is_active' => true]);
    }

    private function capital(Funder $f, float $amount, string $date, string $type = 'capital_in'): void
    {
        FunderLedgerEntry::create(['funder_id' => $f->id, 'type' => $type, 'amount' => $amount, 'date' => $date]);
    }

    private function purchase(?Funder $f, int $qty, float $unit, ?string $invoiceDate, string $number = null): PurchaseImport
    {
        $p = PurchaseImport::create([
            'original_filename' => 'x', 'supplier' => 'Sup', 'status' => 'received', 'total_amount' => $qty * $unit,
            'funder_id' => $f?->id, 'invoice_date' => $invoiceDate, 'invoice_number' => $number,
        ]);
        PurchaseImportItem::create(['purchase_import_id' => $p->id, 'product_name' => 'Tee', 'quantity' => $qty, 'unit_cost' => $unit, 'total_cost' => $qty * $unit]);

        return $p;
    }

    /** One invoice with $lines [qty, lineTotal, cost] for the funder. */
    private function sale(?Funder $f, array $lines, string $day, string $number, string $status = 'confirmed'): Invoice
    {
        $i = Invoice::create(['name' => 'C', 'phone' => '0170', 'total' => '0', 'invoice_id' => $number]);
        $i->forceFill(['grand_total' => 0, 'fulfillment_status' => $status, 'stock_state' => 'none', 'created_at' => $day.' 09:00:00'])->save();
        foreach ($lines as [$qty, $total, $cost]) {
            InvoiceItem::create([
                'invoice_id' => $i->id, 'product_variant_id' => null, 'funder_id' => $f?->id, 'name' => 'L', 'sku' => 'X', 'qty' => $qty,
                'unit_price' => 0, 'discount' => 0, 'tax_rate' => 0, 'tax_amount' => 0, 'line_total' => $total, 'cost_snapshot' => $cost,
            ]);
        }
        if ($f === null) {
            \DB::table('invoice_items')->where('invoice_id', $i->id)->update(['funder_id' => null]);
        }

        return $i;
    }

    private function stmt(Funder $f, ?string $from = null, ?string $to = null)
    {
        return app(FunderReport::class)->statement($f, $from ? CarbonImmutable::parse($from) : null, $to ? CarbonImmutable::parse($to) : null);
    }

    public function test_chronological_mixed_rows_and_running_totals(): void
    {
        $f = $this->investor();
        $this->sale($f, [[2, 300, 100]], '2026-11-20', 'INV-9');
        $this->purchase($f, 10, 20, '2026-11-05', 'P-1');
        $this->capital($f, 500, '2026-11-01');
        $this->capital($f, 100, '2026-11-25', 'profit_paid');
        $this->capital($f, 50, '2026-11-22');

        $rows = $this->stmt($f);

        $this->assertSame(['investment', 'purchase', 'sale', 'investment', 'payout'], $rows->pluck('kind')->all());
        $this->assertSame(['2026-11-01', '2026-11-05', '2026-11-20', '2026-11-22', '2026-11-25'], $rows->pluck('date')->all());
        $p = $rows[1];
        $this->assertSame('P-1', $p['ref']);
        $this->assertSame('Sup', $p['description']);
        $this->assertSame(10, $p['qty']);
        $this->assertEquals(200, $p['money_out']);
        $s = $rows[2];
        $this->assertSame('INV-9', $s['ref']);
        $this->assertSame(2, $s['qty']);
        $this->assertEquals(300, $s['amount']);
        $this->assertEquals(200, $s['cost']);
        $this->assertEquals(100, $s['profit']);
        $this->assertEquals([500, 500, 500, 550, 550], $rows->pluck('running_invested')->all());
        $this->assertEquals([0, 200, 200, 200, 200], $rows->pluck('running_stock_bought')->all());
        $this->assertEquals(500, $rows[0]['money_in']);
    }

    public function test_sales_aggregate_per_invoice_and_skip_cancelled(): void
    {
        $f = $this->investor();
        $this->sale($f, [[1, 100, 40], [2, 50, 10]], '2026-11-10', 'A-1');
        $this->sale($f, [[1, 999, 1]], '2026-11-11', 'A-2', 'cancelled');

        $sales = $this->stmt($f)->where('kind', 'sale')->values();

        $this->assertCount(1, $sales);
        $this->assertSame(3, $sales[0]['qty']);
        $this->assertEquals(150, $sales[0]['amount']);
        $this->assertEquals(60, $sales[0]['cost']);
        $this->assertEquals(90, $sales[0]['profit']);
    }

    public function test_owner_includes_untagged_purchases_investor_does_not(): void
    {
        $inv = $this->investor();
        $this->purchase(null, 3, 10, '2026-11-02', 'N-1');
        $this->purchase($inv, 1, 10, '2026-11-03', 'I-1');

        $this->assertSame(['I-1'], $this->stmt($inv)->pluck('ref')->all());
        $owner = $this->stmt(Funder::owner());
        $this->assertSame(['N-1'], $owner->pluck('ref')->all());
    }

    public function test_purchase_ref_falls_back_to_id(): void
    {
        $f = $this->investor();
        $p = $this->purchase($f, 1, 5, '2026-11-02');

        $this->assertSame('#'.$p->id, $this->stmt($f)[0]['ref']);
    }

    public function test_range_is_inclusive_of_to_day_and_running_totals_stay_cumulative(): void
    {
        $f = $this->investor();
        $this->capital($f, 100, '2026-11-01');
        $this->capital($f, 200, '2026-11-10');
        $this->sale($f, [[1, 10, 5]], '2026-11-10', 'S-1');
        $this->capital($f, 400, '2026-11-11');

        $rows = $this->stmt($f, '2026-11-10', '2026-11-10');

        $this->assertSame(['investment', 'sale'], $rows->pluck('kind')->all());
        $this->assertEquals(300, $rows[0]['running_invested']);
    }

    public function test_page_passes_statement_for_finance_manage_and_403_otherwise(): void
    {
        $f = $this->investor();
        $this->capital($f, 100, '2026-11-01');

        $this->actingAs(User::factory()->create());
        $this->get(route('funders.show', $f))->assertForbidden();

        $u = User::factory()->create();
        $u->roles()->attach(Role::where('name', 'super_admin')->first());
        $this->actingAs($u);
        $this->get(route('funders.show', $f))->assertOk()->assertInertia(fn ($page) => $page
            ->component('funders/Show')
            ->has('statement', 1)
            ->where('statement.0.kind', 'investment'));
    }
}
