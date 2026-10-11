<?php

namespace Tests\Feature\Sales;

use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SalesSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const PATHS = [
        'database/migrations/2026_10_26_100001_add_sales_fields_to_invoices_table.php',
        'database/migrations/2026_10_26_100002_create_invoice_items_payments_events_tables.php',
        'database/migrations/2026_10_28_100001_create_preorder_tables.php', // FKs invoices/invoice_items, so it must roll back first
    ];

    private function runPaths(string $cmd): void
    {
        foreach ($cmd === 'migrate:rollback' ? array_reverse(self::PATHS) : self::PATHS as $p) {
            $this->artisan($cmd, ['--path' => $p, '--realpath' => false])->assertExitCode(0);
        }
    }

    public function test_new_invoice_gets_defaults_and_relations(): void
    {
        $i = Invoice::create(['name' => 'A', 'total' => '100'])->fresh();
        $this->assertSame('normal', $i->sale_type);
        $this->assertSame('none', $i->stock_state);
        $this->assertSame('unpaid', $i->payment_status);
        $this->assertEquals(0, $i->grand_total);

        $i->items()->create(['name' => 'Tee', 'qty' => 2, 'unit_price' => 50, 'line_total' => 100]);
        $i->payments()->create(['type' => 'payment', 'amount' => 100]);
        $i->events()->create(['type' => 'created', 'payload' => ['a' => 1]]);
        $this->assertSame(1, $i->items()->count() + $i->payments()->count() + $i->events()->count() - 2);
        $this->assertSame(['a' => 1], $i->events()->first()->payload);
    }

    public function test_existing_rows_keep_ids_and_become_legacy_and_down_works(): void
    {
        $this->runPaths('migrate:rollback');
        $this->assertFalse(Schema::hasColumn('invoices', 'stock_state'));
        $this->assertFalse(Schema::hasTable('invoice_items'));

        DB::table('invoices')->insert([
            ['id' => 7, 'name' => 'Paid', 'total' => '250.50', 'cod' => '0', 'payment_method' => 'bkash', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 9, 'name' => 'Cod', 'total' => '100', 'cod' => '100', 'payment_method' => 'cod', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->runPaths('migrate');

        $paid = DB::table('invoices')->find(7);
        $this->assertSame('legacy', $paid->stock_state);
        $this->assertSame('250.50', $paid->total);
        $this->assertEquals(250.50, $paid->grand_total);
        $this->assertEquals(250.50, $paid->paid_amount);
        $this->assertSame('paid', $paid->payment_status);

        $cod = DB::table('invoices')->find(9);
        $this->assertSame('legacy', $cod->stock_state);
        $this->assertEquals(100, $cod->due_amount);
        $this->assertSame('unpaid', $cod->payment_status);
    }
}
