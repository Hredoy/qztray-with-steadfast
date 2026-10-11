<?php

namespace Tests\Feature\Erp;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BackupCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/erp-backups-'.uniqid());
        config(['erp.backup_path' => $this->root]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_it_writes_csv_files_and_reports_row_counts(): void
    {
        Customer::create(['name' => 'Rahim Uddin', 'phone' => '01711111111']);
        Customer::create(['name' => 'Karim', 'phone' => '01722222222']);

        $this->artisan('erp:backup', ['--skip-dump' => true])
            ->expectsOutputToContain('customers: 2')
            ->expectsOutputToContain('products: 0')
            ->assertSuccessful();

        $folders = File::directories($this->root);
        $this->assertCount(1, $folders);

        foreach (['products', 'product_variants', 'purchase_imports', 'purchase_import_items', 'invoices', 'customers'] as $table) {
            $this->assertFileExists($folders[0]."/{$table}.csv");
        }

        $this->assertFileDoesNotExist($folders[0].'/db.sql');

        $lines = file($folders[0].'/customers.csv', FILE_IGNORE_NEW_LINES);
        $this->assertCount(3, $lines); // header + 2 rows
        $this->assertStringContainsString('01711111111', $lines[1]);
    }
}
