<?php

namespace Tests\Feature\Funding;

use App\Models\Funder;
use App\Models\Product;
use App\Models\PurchaseImport;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FunderFormsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $u = User::factory()->create();
        $u->roles()->attach(Role::where('name', 'super_admin')->first());
        $this->actingAs($u);
    }

    private function payload(array $over = []): array
    {
        return array_replace([
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Acme'])->id, 'status' => 'draft',
            'items' => [['product_name' => 'Cap', 'quantity' => 1, 'unit_cost' => 10]],
        ], $over);
    }

    public function test_purchase_saves_funder_and_defaults_to_owner(): void
    {
        $inv = Funder::oldInvestor();
        $this->post(route('purchases.store'), $this->payload(['funder_id' => $inv->id]))->assertSessionHasNoErrors();
        $this->assertSame($inv->id, PurchaseImport::latest('id')->first()->funder_id);

        $this->post(route('purchases.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(Funder::owner()->id, PurchaseImport::latest('id')->first()->funder_id);

        $this->get(route('purchases.create'))->assertInertia(fn ($page) => $page
            ->has('funders', 2)->has('funders.0', fn ($f) => $f->hasAll(['id', 'name', 'is_owner'])));
    }

    public function test_purchase_rejects_inactive_or_unknown_funder(): void
    {
        $off = Funder::create(['name' => 'Gone', 'is_owner' => false, 'is_active' => false]);
        $this->post(route('purchases.store'), $this->payload(['funder_id' => $off->id]))->assertSessionHasErrors('funder_id');
        $this->post(route('purchases.store'), $this->payload(['funder_id' => 99999]))->assertSessionHasErrors('funder_id');
        $this->assertSame(0, PurchaseImport::count());
    }

    public function test_product_update_saves_funder(): void
    {
        $inv = Funder::oldInvestor();
        $p = Product::create(['name' => 'Tee']);
        $p->variants()->create(['sku' => 'T1', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);

        $this->put(route('products.update', $p), ['name' => 'Tee', 'funder_id' => $inv->id])->assertSessionHasNoErrors();
        $this->assertSame($inv->id, $p->fresh()->funder_id);

        $this->get(route('products.edit', $p))->assertInertia(fn ($page) => $page->has('funders', 2));
        $this->get(route('products.create'))->assertInertia(fn ($page) => $page->has('funders', 2));
    }

    public function test_purchase_with_deactivated_funder_can_still_be_edited(): void
    {
        $off = Funder::create(['name' => 'Gone', 'is_owner' => false, 'is_active' => true]);
        $this->post(route('purchases.store'), $this->payload(['funder_id' => $off->id]))->assertSessionHasNoErrors();
        $po = PurchaseImport::latest('id')->first();
        $off->update(['is_active' => false]);

        $this->get(route('purchases.edit', $po))->assertInertia(fn ($page) => $page
            ->has('funders', 3)->where('funders.2.name', 'Gone (inactive)'));
        $this->put(route('purchases.update', $po), $this->payload(['funder_id' => $off->id, 'notes' => 'x']))->assertSessionHasNoErrors();
        $this->assertSame($off->id, $po->fresh()->funder_id);

        $other = Funder::create(['name' => 'Other off', 'is_owner' => false, 'is_active' => false]);
        $this->put(route('purchases.update', $po), $this->payload(['funder_id' => $other->id]))->assertSessionHasErrors('funder_id');
    }

    private function aiImport(): PurchaseImport
    {
        $import = PurchaseImport::create(['original_filename' => 'scan.pdf', 'supplier' => 'S', 'total_amount' => 0, 'status' => 'draft']);
        $import->items()->create(['product_name' => 'Cap', 'sku' => 'CAP-1', 'quantity' => 2, 'unit_cost' => 10, 'total_cost' => 20]);

        return $import->load('items');
    }

    private function confirmPayload(PurchaseImport $import, array $over = []): array
    {
        return ['items' => $import->items->map(fn ($i) => [
            'id' => $i->id, 'product_name' => $i->product_name, 'variant_name' => $i->variant_name,
            'sku' => $i->sku, 'quantity' => $i->quantity, 'unit_cost' => $i->unit_cost, 'total_cost' => $i->total_cost,
        ])->all()] + $over;
    }

    public function test_import_confirm_saves_chosen_funder_and_retags(): void
    {
        $inv = Funder::oldInvestor();
        $p = Product::create(['name' => 'Cap', 'funder_id' => Funder::owner()->id]);
        $p->variants()->create(['sku' => 'CAP-1', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
        $import = $this->aiImport();

        $this->get(route('purchase-imports.show', $import))->assertInertia(fn ($page) => $page
            ->component('PurchaseImport/Show')->has('funders', 2)->where('purchaseImport.funder_id', null));

        $this->post(route('purchase-imports.confirm', $import), $this->confirmPayload($import, ['funder_id' => $inv->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($inv->id, $import->fresh()->funder_id);
        $this->assertSame('received', $import->fresh()->status);
        $this->assertSame($inv->id, $p->fresh()->funder_id);
    }

    public function test_import_confirm_without_funder_keeps_tags_and_rejects_inactive(): void
    {
        $inv = Funder::oldInvestor();
        $p = Product::create(['name' => 'Cap', 'funder_id' => $inv->id]);
        $p->variants()->create(['sku' => 'CAP-1', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
        $import = $this->aiImport();

        $off = Funder::create(['name' => 'Gone', 'is_owner' => false, 'is_active' => false]);
        $this->post(route('purchase-imports.confirm', $import), $this->confirmPayload($import, ['funder_id' => $off->id]))
            ->assertSessionHasErrors('funder_id');
        $this->assertSame('draft', $import->fresh()->status);

        $this->post(route('purchase-imports.confirm', $import), $this->confirmPayload($import, ['funder_id' => null]))
            ->assertSessionHasNoErrors();
        $this->assertNull($import->fresh()->funder_id);
        $this->assertSame($inv->id, $p->fresh()->funder_id);
    }

    /** The confirm screen defaults to "Not specified" for a NULL import, so an untouched confirm never retags. */
    public function test_import_confirm_with_no_funder_chosen_leaves_existing_product_funder_untouched(): void
    {
        $inv = Funder::oldInvestor();
        $p = Product::create(['name' => 'Cap', 'funder_id' => $inv->id]);
        $p->variants()->create(['sku' => 'CAP-1', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
        $import = $this->aiImport();

        $this->get(route('purchase-imports.show', $import))->assertInertia(fn ($page) => $page
            ->where('purchaseImport.funder_id', null));

        // no funder_id key at all, and the empty value the untouched select sends
        $this->post(route('purchase-imports.confirm', $import), $this->confirmPayload($import))->assertSessionHasNoErrors();
        $this->assertSame('received', $import->fresh()->status);
        $this->assertNull($import->fresh()->funder_id);
        $this->assertSame($inv->id, $p->fresh()->funder_id);

        $second = $this->aiImport();
        $this->post(route('purchase-imports.confirm', $second), $this->confirmPayload($second, ['funder_id' => '']))->assertSessionHasNoErrors();
        $this->assertNull($second->fresh()->funder_id);
        $this->assertSame($inv->id, $p->fresh()->funder_id);
    }

    public function test_product_with_deactivated_funder_can_still_be_edited(): void
    {
        $off = Funder::create(['name' => 'Gone', 'is_owner' => false, 'is_active' => true]);
        $p = Product::create(['name' => 'Tee', 'funder_id' => $off->id]);
        $p->variants()->create(['sku' => 'T1', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
        $off->update(['is_active' => false]);

        $this->get(route('products.edit', $p))->assertInertia(fn ($page) => $page
            ->has('funders', 3)->where('funders.2.name', 'Gone (inactive)'));
        $this->put(route('products.update', $p), ['name' => 'Tee 2', 'funder_id' => $off->id])->assertSessionHasNoErrors();
        $this->assertSame('Tee 2', $p->fresh()->name);

        $other = Funder::create(['name' => 'Other off', 'is_owner' => false, 'is_active' => false]);
        $this->put(route('products.update', $p), ['name' => 'Tee', 'funder_id' => $other->id])->assertSessionHasErrors('funder_id');
    }
}
