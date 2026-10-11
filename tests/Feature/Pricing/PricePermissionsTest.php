<?php

namespace Tests\Feature\Pricing;

use App\Models\PriceChange;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\VariantPrice;
use App\Services\Pricing\VariantPriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->variant = Product::create(['name' => 'Tee'])->variants()->create(['sku' => 'T1', 'sale_price' => 100, 'stock' => 0, 'cost_price' => 0]);
    }

    private function userWith(?string $role): User
    {
        $u = User::factory()->create();
        $role && $u->roles()->attach(Role::where('name', $role)->first());

        return $u;
    }

    private function edit(): array
    {
        return ['variant_id' => $this->variant->id, 'list_id' => PriceList::default()->id, 'price' => 150];
    }

    public function test_permissions_and_role_are_seeded(): void
    {
        $this->assertEqualsCanonicalizing(['prices.edit', 'prices.view'], Role::where('name', 'pricing_manager')->first()->permissions->pluck('name')->all());
    }

    public function test_plain_user_is_forbidden_everywhere(): void
    {
        $this->actingAs($this->userWith(null))->get(route('prices.index'))->assertForbidden();
        $this->get(route('prices.export'))->assertForbidden();
        $this->get(route('prices.history'))->assertForbidden();
        $this->post(route('prices.update'), $this->edit())->assertForbidden();
        $this->post(route('prices.copy'), ['from' => 1, 'to' => 2, 'percent' => 0, 'rounding' => 'none'])->assertForbidden();
        $this->post(route('prices.import.preview'))->assertForbidden();
        $this->post(route('prices.import.apply'), ['changes' => []])->assertForbidden();
        $this->assertEquals(100, $this->variant->fresh()->sale_price);
    }

    public function test_view_only_user_reads_but_cannot_write(): void
    {
        $u = $this->userWith(null);
        $u->roles()->create(['name' => 'viewer'])->permissions()->attach(\App\Models\Permission::where('name', 'prices.view')->first());
        $this->actingAs($u)->get(route('prices.index'))->assertOk()->assertInertia(fn ($a) => $a->where('can.prices_view', true)->where('can.prices_edit', false));
        $this->get(route('prices.history'))->assertOk();
        $this->post(route('prices.update'), $this->edit())->assertForbidden();
    }

    public function test_pricing_manager_and_super_admin_can_write(): void
    {
        foreach (['pricing_manager', 'super_admin'] as $r) {
            $this->actingAs($this->userWith($r))->post(route('prices.update'), $this->edit())->assertRedirect();
        }
        $this->assertEquals(150, $this->variant->fresh()->sale_price);
    }

    public function test_history_filters_and_user_names(): void
    {
        $u = $this->userWith('pricing_manager');
        $u->update(['name' => 'Priya']);
        $other = PriceList::where('code', 'wholesale')->first();
        $this->actingAs($u);
        app(VariantPriceService::class)->setPrice($this->variant, 120, null, 1, null, 'manual');
        app(VariantPriceService::class)->setPrice($this->variant, 90, $other, 1, null, 'import');
        $this->assertSame(2, PriceChange::count());

        $this->get(route('prices.history', ['variant' => $this->variant->id]))->assertInertia(fn ($a) => $a->component('prices/History')
            ->has('changes.data', 2)->where('changes.data.0.user', 'Priya'));
        $this->get(route('prices.history', ['list' => $other->id]))->assertInertia(fn ($a) => $a->has('changes.data', 1));
        $this->get(route('prices.history', ['source' => 'manual']))->assertInertia(fn ($a) => $a->has('changes.data', 1)->where('changes.data.0.source', 'manual'));
        $this->get(route('prices.history', ['from' => '2999-01-01']))->assertInertia(fn ($a) => $a->has('changes.data', 0));
        $this->get(route('prices.history', ['variant' => 999]))->assertInertia(fn ($a) => $a->has('changes.data', 0));
    }

    public function test_product_edit_exposes_price_matrix_only_with_view(): void
    {
        $id = $this->variant->product_id;
        $this->actingAs($this->userWith(null))->get("/products/$id/edit")->assertInertia(fn ($a) => $a->where('priceMatrix', null));
        $this->actingAs($this->userWith('pricing_manager'))->get("/products/$id/edit")->assertInertia(fn ($a) => $a->has('priceMatrix.lists')->has('priceMatrix.prices', 1));
    }

    public function test_retail_price_mirrors_via_non_service_paths(): void
    {
        $retail = PriceList::default();
        $this->variant->update(['sale_price' => 222]); // controller/sync/excel/mobile imports all use model writes
        $this->assertEquals(222, VariantPrice::where(['product_variant_id' => $this->variant->id, 'price_list_id' => $retail->id, 'min_qty' => 1])->value('price'));
        $new = Product::create(['name' => 'N'])->variants()->create(['sku' => 'N1', 'sale_price' => 33, 'stock' => 0, 'cost_price' => 0]);
        $this->assertEquals(33, VariantPrice::where(['product_variant_id' => $new->id, 'price_list_id' => $retail->id])->value('price'));
    }
}
