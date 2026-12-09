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
