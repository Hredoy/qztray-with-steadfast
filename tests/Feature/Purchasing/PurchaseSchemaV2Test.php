<?php

namespace Tests\Feature\Purchasing;

use App\Models\PurchaseImport;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PurchaseSchemaV2Test extends TestCase
{
    use DatabaseMigrations;

    public function test_migration_maps_statuses_keeps_ids_and_rolls_back(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 2])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('purchase_receipts'));

        foreach ([10 => 'confirmed', 11 => 'pending'] as $id => $status) {
            DB::table('purchase_imports')->insert(['id' => $id, 'original_filename' => 'x.pdf', 'status' => $status, 'total_amount' => 5, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->artisan('migrate')->assertSuccessful();

        $this->assertSame('received', PurchaseImport::find(10)->status);
        $this->assertNotNull(PurchaseImport::find(10)->received_at);
        $this->assertSame('draft', PurchaseImport::find(11)->status);
        $this->assertNull(PurchaseImport::find(11)->received_at);
        $this->assertSame(Warehouse::default()->id, PurchaseImport::find(10)->warehouse_id);
        $this->assertEquals(5, PurchaseImport::find(10)->total_amount);
        $this->assertTrue(Schema::hasTable('purchase_receipt_items'));

        $this->artisan('migrate:rollback', ['--step' => 2])->assertSuccessful();
        $this->assertSame('confirmed', DB::table('purchase_imports')->where('id', 10)->value('status'));
        $this->assertSame('pending', DB::table('purchase_imports')->where('id', 11)->value('status'));
    }
}
