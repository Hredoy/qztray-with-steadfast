<?php

namespace Tests\Feature\Sales;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SaleReturn;
use App\Models\User;
use App\Services\IdGenerateService;
use App\Services\InventoryService;
use App\Services\Sales\InvoiceFulfillment;
use App\Services\Sales\SaleCreator;
use App\Services\Sales\SalesRehearsal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnforceRehearsalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        config(['features.inventory_enforce' => true]);
    }

    public function test_every_scenario_passes_with_invariants_after_each(): void
    {
        $rows = app(SalesRehearsal::class)->run();

        $this->assertGreaterThanOrEqual(13, count($rows));
        foreach ($rows as $r) {
            $this->assertTrue($r['ok'], "{$r['scenario']}: {$r['detail']}");
        }
    }

    public function test_command_prints_table_and_rolls_everything_back(): void
    {
        $this->artisan('erp:rehearse-sales')->expectsOutputToContain('PASS')->assertExitCode(0);

        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, ProductVariant::count());
        $this->assertSame(0, Customer::count());
        $this->assertTrue(config('features.inventory_enforce')); // flag restored
    }

    public function test_command_refuses_in_production_without_the_flag(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('erp:rehearse-sales')->assertExitCode(1);
        $this->artisan('erp:rehearse-sales', ['--i-know-this-is-a-copy' => true])->assertExitCode(0);
    }

    /** Bug found by the rehearsal: cancelling a ledger-posted sale left the customer owing for it. */
    public function test_cancel_reverses_the_customer_ledger_debit(): void
    {
        $v = ProductVariant::create(['product_id' => Product::create(['name' => 'T'])->id, 'variant_name' => 'M', 'sku' => 'X1', 'sale_price' => 100, 'stock' => 0]);
        app(InventoryService::class)->move($v, 'adjust', 5);
        $c = Customer::create(['name' => 'C', 'phone' => '018']);
        $inv = app(SaleCreator::class)->create(['name' => 'C', 'phone' => '018', 'address' => 'x', 'delivery_type' => 2, 'customer_id' => $c->id], ['items' => [['product_variant_id' => $v->id, 'qty' => 2]]]);

        app(InvoiceFulfillment::class)->cancel($inv, 'oops');

        $this->assertSame(0.0, (float) \App\Models\CustomerLedgerEntry::where('customer_id', $c->id)->sum(\DB::raw('debit - credit')));
    }

    public function test_number_generators_count_by_prefix_so_backdated_rows_do_not_collide(): void
    {
        $ids = app(IdGenerateService::class);
        $inv = Invoice::create(['name' => 'a', 'phone' => '1', 'address' => 'x', 'delivery_type' => 2, 'total' => 1, 'instruction' => 'i']);
        $prefix = 'SR-'.date('ymd');
        // A return created today by number but backdated by created_at used to be missed by the created_at count.
        $r = SaleReturn::create(['number' => $prefix.'0001', 'invoice_id' => $inv->id, 'refund_method' => 'none']);
        $r->forceFill(['created_at' => now()->subDays(3)])->save();

        $this->assertSame($prefix.'0002', $ids->generateNextSaleReturnNo());
    }
}
