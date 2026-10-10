<?php

namespace Tests\Feature\Erp;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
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
            ->expectsOutputToContain('Duplicate phones: 1')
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
        $this->assertCount(3, file($folders[0].'/delivery-status-counts.csv', FILE_IGNORE_NEW_LINES)); // header + 2 groups
    }
}
