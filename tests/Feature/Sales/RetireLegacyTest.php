<?php

namespace Tests\Feature\Sales;

use App\Models\OrderNote;
use App\Models\SaleQuotation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RetireLegacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_is_the_default_and_changes_nothing(): void
    {
        $this->artisan('erp:retire-legacy')->expectsOutputToContain('Report only')->assertExitCode(0);
        $this->assertTrue(Schema::hasTable('order_notes'));
        $this->assertTrue(Schema::hasTable('wholesale_orders'));
    }

    public function test_apply_needs_the_backup_confirmation(): void
    {
        $this->artisan('erp:retire-legacy', ['--apply' => true])->assertExitCode(1);
        $this->assertTrue(Schema::hasTable('wholesale_orders'));
    }

    public function test_unmigrated_order_notes_are_kept_and_empty_wholesale_is_dropped(): void
    {
        $note = OrderNote::create(['customer_id' => \App\Models\Customer::create(['name' => 'C', 'phone' => '0171'])->id, 'name' => 'N', 'phone' => '0171', 'address' => 'x', 'product_list' => 'x', 'total' => 10, 'paid' => 0, 'due' => 10]);

        $this->artisan('erp:retire-legacy', ['--apply' => true, '--i-have-a-backup' => true])->assertExitCode(0);

        $this->assertTrue(Schema::hasTable('order_notes'), 'a note with no quotation must survive');
        $this->assertFalse(Schema::hasTable('wholesale_orders'));
        $this->assertNotEmpty(glob(storage_path('app/legacy-archive/wholesale_orders-*.json')));
        array_map('unlink', glob(storage_path('app/legacy-archive/*.json')));
        unset($note);
    }

    public function test_fully_migrated_order_notes_are_archived_then_dropped(): void
    {
        $note = OrderNote::create(['customer_id' => \App\Models\Customer::create(['name' => 'C', 'phone' => '0171'])->id, 'name' => 'N', 'phone' => '0171', 'address' => 'x', 'product_list' => 'x', 'total' => 10, 'paid' => 0, 'due' => 10]);
        SaleQuotation::create(['number' => 'SQ-1', 'name' => 'A', 'phone' => '0171', 'address' => 'x', 'order_note_id' => $note->id]);

        $this->artisan('erp:retire-legacy', ['--apply' => true, '--i-have-a-backup' => true])->assertExitCode(0);

        $this->assertFalse(Schema::hasTable('order_notes'));
        $archive = glob(storage_path('app/legacy-archive/order_notes-*.json'));
        $this->assertNotEmpty($archive);
        $this->assertStringContainsString('"product_list": "x"', file_get_contents($archive[0]));
        array_map('unlink', glob(storage_path('app/legacy-archive/*.json')));
    }
}
