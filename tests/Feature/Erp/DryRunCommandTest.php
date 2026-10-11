<?php

namespace Tests\Feature\Erp;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DryRunCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/erp-dryrun-'.uniqid());
        config(['erp.backup_path' => $this->root]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    private function counts(): array
    {
        $tables = ['products', 'product_variants', 'purchase_imports', 'purchase_import_items', 'invoices', 'customers'];

        return collect($tables)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    }

    public function test_dry_run_reports_findings_writes_csvs_and_is_read_only(): void
    {
        $now = now();
        DB::table('customers')->insert([
            ['name' => 'A', 'phone' => '01700000001', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'B', 'phone' => '01700000001', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'C', 'phone' => '01700000002', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'D', 'phone' => '01712345678', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'E', 'phone' => '+880 1712-345678', 'created_at' => $now, 'updated_at' => $now],
        ]);
        $productId = DB::table('products')->insertGetId(['name' => 'Lip', 'created_at' => $now, 'updated_at' => $now]);
        $v1 = DB::table('product_variants')->insertGetId(['product_id' => $productId, 'variant_name' => 'Color number: 06', 'sale_price' => 0, 'stock' => 5, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('product_variants')->insert(['product_id' => $productId, 'variant_name' => null, 'sale_price' => 100, 'stock' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $importId = DB::table('purchase_imports')->insertGetId(['original_filename' => 'a.pdf', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('purchase_import_items')->insert([
            ['purchase_import_id' => $importId, 'product_variant_id' => $v1, 'product_name' => 'Lip', 'quantity' => 8, 'created_at' => $now, 'updated_at' => $now],
            ['purchase_import_id' => $importId, 'product_variant_id' => null, 'product_name' => 'Unknown', 'quantity' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('invoices')->insert([
            ['delivery_status' => 'delivered', 'created_at' => $now, 'updated_at' => $now],
            ['delivery_status' => 'delivered', 'created_at' => $now, 'updated_at' => $now],
            ['delivery_status' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $before = $this->counts();

        $this->artisan('erp:dry-run')
            ->expectsOutputToContain('Unlinked purchase lines: 1')
            ->expectsOutputToContain('Stock mismatches: 1')
            ->expectsOutputToContain('Duplicate phones: 2')
            ->expectsOutputToContain('Zero sale price variants: 1')
            ->assertSuccessful();

        $this->assertSame($before, $this->counts());

        $folders = File::directories($this->root);
        $this->assertCount(1, $folders);
        $this->assertStringStartsWith('dry-run-', basename($folders[0]));

        foreach (['variant-parse', 'unlinked-purchase-lines', 'stock-mismatch', 'duplicate-phones', 'delivery-status-counts', 'zero-sale-price'] as $name) {
            $this->assertFileExists($folders[0]."/{$name}.csv");
        }

        $this->assertStringContainsString('Color number', file_get_contents($folders[0].'/variant-parse.csv'));
        $csv = fn ($n) => file_get_contents($folders[0]."/{$n}.csv");
        $this->assertStringContainsString('2,1,Unknown,,3', $csv('unlinked-purchase-lines'));
        $this->assertStringContainsString('"Color number: 06",5,8', $csv('stock-mismatch'));
        $this->assertStringContainsString('01712345678,2,"01712345678 | +880 1712-345678"', $csv('duplicate-phones'));
        $this->assertStringContainsString('01700000001,2,"01700000001 | 01700000001"', $csv('duplicate-phones'));
        $this->assertStringContainsString('"Color number: 06"', $csv('zero-sale-price'));
        $this->assertStringNotContainsString(',100', $csv('zero-sale-price'));
        $this->assertCount(3, file($folders[0].'/delivery-status-counts.csv', FILE_IGNORE_NEW_LINES)); // header + 2 groups
    }

    public function test_null_sale_price_and_null_stock_are_caught(): void
    {
        Schema::table('product_variants', function ($t) {
            $t->decimal('sale_price', 12, 2)->nullable()->default(null)->change();
            $t->integer('stock')->nullable()->default(null)->change();
        });
        $now = now();
        $productId = DB::table('products')->insertGetId(['name' => 'P', 'created_at' => $now, 'updated_at' => $now]);
        $id = DB::table('product_variants')->insertGetId(['product_id' => $productId, 'variant_name' => 'X', 'sale_price' => null, 'stock' => null, 'created_at' => $now, 'updated_at' => $now]);
        $other = DB::table('product_variants')->insertGetId(['product_id' => $productId, 'variant_name' => 'Y', 'sale_price' => 50, 'stock' => null, 'created_at' => $now, 'updated_at' => $now]);
        $importId = DB::table('purchase_imports')->insertGetId(['original_filename' => 'a.pdf', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('purchase_import_items')->insert(['purchase_import_id' => $importId, 'product_variant_id' => $other, 'product_name' => 'P', 'quantity' => 4, 'created_at' => $now, 'updated_at' => $now]);

        $this->artisan('erp:dry-run')
            ->expectsOutputToContain('Zero sale price variants: 1')
            ->expectsOutputToContain('Stock mismatches: 1')
            ->assertSuccessful();

        $dir = File::directories($this->root)[0];
        $this->assertStringContainsString("{$id},{$productId},X", file_get_contents($dir.'/zero-sale-price.csv'));
        $this->assertStringContainsString("{$other},{$productId},Y,0,4", file_get_contents($dir.'/stock-mismatch.csv'));
    }
}
