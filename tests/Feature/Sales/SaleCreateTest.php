<?php

namespace Tests\Feature\Sales;

use App\Models\CashAccount;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Sales\SaleTotalsCalculator;
use App\Support\Erp\TaxSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaleCreateTest extends TestCase
{
    use RefreshDatabase;

    private function variant(int $stock, float $price = 100, array $extra = []): ProductVariant
    {
        $v = ProductVariant::create($extra + ['product_id' => Product::create(['name' => 'Tee'])->id, 'variant_name' => 'M', 'sku' => 'T'.uniqid(), 'sale_price' => $price, 'last_cost' => 60, 'stock' => 0]);
        $stock && app(InventoryService::class)->move($v, 'adjust', $stock);

        return $v;
    }

    private function payload(array $items, array $extra = []): array
    {
        return array_merge(['name' => 'a', 'phone' => '01700000000', 'address' => 'x', 'delivery_type' => 2, 'items' => $items], $extra);
    }

    private function sell(array $p)
    {
        return $this->actingAs(User::factory()->create())->post(route('invoices.store'), $p);
    }

    private function available(ProductVariant $v): array
    {
        $l = \App\Models\StockLevel::where('product_variant_id', $v->id)->first();

        return [$l->on_hand, $l->reserved];
    }

    public function test_line_sale_reserves_stock_and_writes_lines_events_and_legacy_columns(): void
    {
        $v = $this->variant(5);
        TaxSettings::save(10, false);
        $this->sell($this->payload([['product_variant_id' => $v->id, 'qty' => 2, 'discount' => 20]], ['delivery_charge' => 30]))->assertRedirect();

        $i = Invoice::with(['items', 'events'])->firstOrFail();
        $calc = app(SaleTotalsCalculator::class)->calculate(['lines' => [['variant_id' => $v->id, 'qty' => 2, 'discount' => ['type' => 'fixed', 'value' => 20]]], 'delivery_charge' => 30]);
        $this->assertSame($calc['grand_total'], number_format($i->grand_total, 2, '.', ''));
        $this->assertSame($calc['grand_total'], $i->total);
        $this->assertSame('reserved', $i->stock_state);
        $this->assertSame('confirmed', $i->fulfillment_status);
        $this->assertSame('unpaid', $i->payment_status);
        $this->assertEquals($i->grand_total, $i->cod); // delivery: COD defaults to the due amount
        $this->assertSame('cod', $i->payment_method);
        $this->assertNotNull($i->price_list_id);
        $this->assertNotNull($i->warehouse_id);
        $this->assertStringContainsString('x 2', $i->instruction);
        $line = $i->items->first();
        $this->assertEquals(60, $line->cost_snapshot);
        $this->assertSame('Tee M', $line->name);
        $this->assertEquals(18.00, $line->tax_amount);
        $this->assertSame([5, 2], $this->available($v));
        $this->assertSame(['created'], $i->events->pluck('type')->all());
        $this->artisan('erp:check-invariants')->assertExitCode(0);
    }

    public function test_out_of_stock_blocked_with_enforce_on_whole_sale_rejected_per_line(): void
    {
        config(['features.inventory_enforce' => true]);
        $ok = $this->variant(5);
        $short = $this->variant(1);

        $this->sell($this->payload([['product_variant_id' => $ok->id, 'qty' => 1], ['product_variant_id' => $short->id, 'qty' => 3]]))
            ->assertSessionHasErrors(['items.1.qty']);

        $this->assertSame(0, Invoice::count());
        $this->assertSame([5, 0], $this->available($ok)); // first line's reservation rolled back
        $this->assertSame([1, 0], $this->available($short));
        $this->artisan('erp:check-invariants')->assertExitCode(0);
    }

    public function test_last_unit_goes_to_exactly_one_sale_and_reserve_row_locks(): void
    {
        config(['features.inventory_enforce' => true]);
        $v = $this->variant(1);
        $line = [['product_variant_id' => $v->id, 'qty' => 1]];

        $this->sell($this->payload($line))->assertSessionHasNoErrors();
        $this->sell($this->payload($line))->assertSessionHasErrors('items.0.qty');

        $this->assertSame(1, Invoice::count());
        $this->assertSame([1, 1], $this->available($v));
        $this->assertStringContainsString('lockForUpdate', file_get_contents(app_path('Models/StockLevel.php')));
    }

    public function test_enforce_off_oversells_but_never_negative_and_logs_event(): void
    {
        $v = $this->variant(2);
        $this->sell($this->payload([['product_variant_id' => $v->id, 'qty' => 5]]))->assertSessionHasNoErrors();

        $i = Invoice::firstOrFail();
        $this->assertSame([2, 2], $this->available($v));
        $e = $i->events()->where('type', 'oversold')->firstOrFail();
        $this->assertSame(3, $e->payload['shortfall']);
        $this->assertSame(5, $i->items()->first()->qty);
        $this->artisan('erp:check-invariants')->assertExitCode(0);
    }

    public function test_walk_in_pays_in_full_into_ledger_delivery_deposit_is_partial(): void
    {
        $v = $this->variant(10);
        $acc = CashAccount::create(['name' => 'Box', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);

        $this->sell($this->payload([['product_variant_id' => $v->id, 'qty' => 2]], ['delivery_type' => 1, 'payment_method' => 'cash', 'cash_account_id' => $acc->id]))->assertRedirect();
        $walk = Invoice::firstOrFail();
        $this->assertSame('paid', $walk->payment_status);
        $this->assertEquals(0, $walk->cod);
        $this->assertEquals(200, $walk->paid_amount);
        $this->assertEquals(200, $acc->fresh()->current_balance);
        $this->assertSame(1, $walk->payments()->count());

        $this->sell($this->payload([['product_variant_id' => $v->id, 'qty' => 1]], ['payments' => [['amount' => 30, 'method' => 'cash', 'cash_account_id' => $acc->id]]]))->assertRedirect();
        $del = Invoice::latest('id')->first();
        $this->assertSame('partial', $del->payment_status);
        $this->assertEquals(70, $del->due_amount);
        $this->assertEquals(70, $del->cod);
        $this->assertEquals(230, $acc->fresh()->current_balance);
        $this->assertSame(2, \App\Models\CashLedgerEntry::count());

        $this->sell($this->payload([['product_variant_id' => $v->id, 'qty' => 1]], ['payments' => [['amount' => 500]]]))->assertSessionHasErrors('payments');
    }

    public function test_preorder_disabled_variant_and_price_override_permission(): void
    {
        $v = $this->variant(5);
        $off = $this->variant(5, 100, ['is_active' => false]);

        $this->sell($this->payload([['product_variant_id' => $v->id, 'qty' => 1]], ['sale_type' => 'preorder']))->assertSessionHasErrors('sale_type');
        $this->sell($this->payload([['product_variant_id' => $off->id, 'qty' => 1]]))->assertSessionHasErrors('items');
        $this->sell($this->payload([['product_variant_id' => $v->id, 'qty' => 1, 'unit_price' => 80]]))->assertSessionHasErrors('items.0.unit_price');
        $this->sell($this->payload([['product_variant_id' => $v->id, 'qty' => 1, 'unit_price' => 100]]))->assertSessionHasNoErrors();
        $this->assertSame(1, Invoice::count());
    }

    public function test_mobile_api_creates_line_sale_and_legacy_payload_still_works(): void
    {
        $v = $this->variant(3);
        $u = User::factory()->create();
        \App\Models\ApiToken::create(['user_id' => $u->id, 'name' => 't', 'token_hash' => hash('sha256', 'tok')]);

        $this->withToken('tok')->postJson('/api/mobile/invoices', $this->payload([['product_variant_id' => $v->id, 'qty' => 2]]))->assertCreated();
        $this->assertSame('reserved', Invoice::firstOrFail()->stock_state);
        $this->assertSame([3, 2], $this->available($v));

        $this->withToken('tok')->postJson('/api/mobile/invoices', ['name' => 'a', 'phone' => '1', 'address' => 'x', 'delivery_type' => 2, 'cod' => 10, 'total' => 10])->assertCreated();
        $legacy = Invoice::latest('id')->first();
        $this->assertSame('none', $legacy->stock_state);
        $this->assertSame('10', $legacy->total);
    }

    public function test_create_page_exposes_sale_props(): void
    {
        config(['features.inventory_enforce' => true]);
        $this->actingAs(User::factory()->create())->get(route('invoices.create'))->assertInertia(fn ($p) => $p
            ->component('invoices/Create')->where('sale.enforce', true)->has('sale.tax.rate')->has('customers'));
    }
}
