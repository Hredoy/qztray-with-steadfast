<?php

namespace Tests\Feature\Erp;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MigrateProductsCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/erp-migrate-'.uniqid());
        File::ensureDirectoryExists($this->root);
        config(['erp.backup_path' => $this->root]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function seedCatalog(): array
    {
        $n = now();
        $p = fn ($name) => DB::table('products')->insertGetId(['name' => $name, 'created_at' => $n, 'updated_at' => $n]);
        $v = fn ($pid, $name, $cost = 10) => DB::table('product_variants')->insertGetId(['product_id' => $pid, 'variant_name' => $name, 'cost_price' => $cost, 'sale_price' => 50, 'stock' => 0, 'created_at' => $n, 'updated_at' => $n]);
        $lip = $p('Lip');
        $a = $v($lip, 'Color number: 06', 12.5);
        $b = $v($lip, 'Color number: 07', 13);
        $cream = $p('Cream');
        $c = $v($cream, 'Net content: 10g Color classification: 02 # Natural color');
        $style = $p('Style');
        $d = $v($style, '6#Autumn has arrived');
        $mixed = $p('Mixed');
        $e = $v($mixed, 'NULL');
        $f = $v($mixed, 'Color number: 01');
        $imp = DB::table('purchase_imports')->insertGetId(['original_filename' => 'a.pdf', 'created_at' => $n, 'updated_at' => $n]);
        foreach ([[$a, 11], [$a, 12.5]] as [$vid, $cost]) {
            DB::table('purchase_import_items')->insert(['purchase_import_id' => $imp, 'product_variant_id' => $vid, 'product_name' => 'Lip', 'quantity' => 1, 'unit_cost' => $cost, 'total_cost' => $cost, 'created_at' => $n, 'updated_at' => $n]);
        }
        DB::table('invoices')->insert(['delivery_status' => 'delivered', 'created_at' => $n, 'updated_at' => $n]);

        return compact('a', 'b', 'c', 'd', 'e', 'f', 'lip');
    }

    private function untouched(): array
    {
        return [
            'lines' => DB::table('purchase_import_items')->get()->toJson(),
            'invoices' => DB::table('invoices')->get()->toJson(),
            'stock' => DB::table('product_variants')->orderBy('id')->pluck('stock', 'id')->toJson(),
            'ids' => DB::table('product_variants')->orderBy('id')->pluck('id')->toJson(),
        ];
    }

    public function test_dry_run_writes_csv_and_no_db_changes(): void
    {
        $this->seedCatalog();
        $before = $this->untouched();
        $snapshot = DB::table('product_variants')->get()->toJson();

        $this->artisan('erp:migrate-products', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame($snapshot, DB::table('product_variants')->get()->toJson());
        $this->assertSame(0, DB::table('product_options')->count());
        $this->assertSame($before, $this->untouched());
        $csv = file_get_contents(File::directories($this->root)[0].'/variant-migration.csv');
        $this->assertStringContainsString('Color number: 06', $csv);
    }

    public function test_apply_refuses_without_backup_unless_backup_exists(): void
    {
        $this->seedCatalog();
        $this->artisan('erp:migrate-products', ['--apply' => true])->assertFailed();
        $this->assertSame(0, DB::table('product_options')->count());

        File::ensureDirectoryExists($this->root.'/20261011-101010');
        File::put($this->root.'/20261011-101010/products.csv', 'id');
        $this->artisan('erp:migrate-products', ['--apply' => true])->assertSuccessful();
        $this->assertGreaterThan(0, DB::table('product_options')->count());
    }

    public function test_apply_migrates_is_idempotent_and_keeps_data(): void
    {
        $ids = $this->seedCatalog();
        $before = $this->untouched();

        $this->artisan('erp:migrate-products', ['--apply' => true, '--force' => true])->assertSuccessful();

        $get = fn ($id) => DB::table('product_variants')->find($id);
        $this->assertSame('Color number: 06', $get($ids['a'])->legacy_variant_name);
        $this->assertSame('06', $get($ids['a'])->variant_name);
        $this->assertEquals(12.5, $get($ids['a'])->last_cost);
        $this->assertSame('10g / 02 # Natural color', $get($ids['c'])->variant_name);
        $this->assertSame('6#Autumn has arrived', $get($ids['d'])->variant_name);
        $this->assertSame('{"Style":"6#Autumn has arrived"}', $get($ids['d'])->option_values);
        // Mixed product (NULL + option) is unsafe: display name untouched.
        $this->assertSame('Color number: 01', $get($ids['f'])->variant_name);
        $this->assertSame('NULL', $get($ids['e'])->variant_name);
        $this->assertSame('variable', DB::table('products')->find($ids['lip'])->type);
        $this->assertSame(['06', '07'], DB::table('product_option_values')->join('product_options', 'product_options.id', '=', 'product_option_values.product_option_id')
            ->where('product_id', $ids['lip'])->orderBy('value')->pluck('value')->all());
        $hist = DB::table('variant_cost_history')->orderBy('id')->get();
        $this->assertCount(2, $hist);
        $this->assertNull($hist[0]->old_cost);
        $this->assertEquals(11, $hist[1]->old_cost);

        $state = fn () => collect(['product_variants', 'product_options', 'product_option_values', 'variant_cost_history', 'products'])
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->get()->toJson()])->all();
        $first = $state();
        $this->artisan('erp:migrate-products', ['--apply' => true, '--force' => true])->assertSuccessful();
        $this->assertSame($first, $state());

        $this->assertSame($before, $this->untouched());
        $this->artisan('erp:check-invariants')->assertSuccessful();
    }
}
