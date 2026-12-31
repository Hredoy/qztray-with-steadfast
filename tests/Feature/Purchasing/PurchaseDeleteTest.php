<?php

namespace Tests\Feature\Purchasing;

use App\Models\PurchaseImport;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function import(array $attrs): PurchaseImport
    {
        $import = PurchaseImport::create($attrs + ['original_filename' => 't.pdf', 'total_amount' => 10, 'status' => 'draft']);
        $import->items()->create(['product_name' => 'P', 'quantity' => 1, 'unit_cost' => 10, 'total_cost' => 10]);

        return $import;
    }

    public function test_only_unreceived_purchases_can_be_deleted(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('name', 'super_admin')->first());

        $draft = $this->import([]);
        $this->actingAs($user)->delete(route('purchase-imports.destroy', $draft))->assertRedirect(route('purchase-imports.index'));
        $this->assertDatabaseMissing('purchase_imports', ['id' => $draft->id]);
        $this->assertDatabaseMissing('purchase_import_items', ['purchase_import_id' => $draft->id]);

        foreach ([['status' => 'received', 'received_at' => now()], ['status' => 'partial'], ['amount_paid' => 5]] as $attrs) {
            $kept = $this->import($attrs);
            $this->actingAs($user)->delete(route('purchase-imports.destroy', $kept))->assertSessionHasErrors('error');
            $this->assertDatabaseHas('purchase_imports', ['id' => $kept->id]);
        }
    }

    public function test_deleting_a_quotation_purchase_reopens_the_quotation(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('name', 'super_admin')->first());
        $supplier = \App\Models\Supplier::create(['name' => 'S']);
        $quotation = \App\Models\PurchaseQuotation::create(['number' => 'PQ-1', 'supplier_id' => $supplier->id, 'status' => 'quoted']);
        $quotation->items()->create(['draft_product_name' => 'P', 'qty' => 2, 'quoted_price' => 5]);

        $this->actingAs($user)->post(route('purchase-quotations.accept', $quotation));
        $this->delete(route('purchase-imports.destroy', PurchaseImport::firstOrFail()));

        $this->assertSame(0, PurchaseImport::count());
        $this->assertSame('quoted', $quotation->fresh()->status);
    }
}
