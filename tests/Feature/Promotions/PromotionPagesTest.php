<?php

namespace Tests\Feature\Promotions;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PromotionPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function payload(array $over = []): array
    {
        return array_merge(['name' => 'Eid sale', 'code' => 'eid10', 'kind' => 'line', 'value_type' => 'percent', 'value' => 10, 'scope' => 'all', 'stackable' => true, 'active' => true], $over);
    }

    public function test_pages_render_and_list_shows_status(): void
    {
        Promotion::create(['name' => 'Live', 'value' => 5]);
        Promotion::create(['name' => 'Soon', 'value' => 5, 'starts_at' => now()->addDay()]);
        Promotion::create(['name' => 'Off', 'value' => 5, 'active' => false]);

        $this->get(route('promotions.index'))->assertInertia(fn (Assert $p) => $p->component('promotions/Index')->has('rows', 1));
        $this->get(route('promotions.index', ['status' => 'all']))->assertInertia(fn (Assert $p) => $p->has('rows', 3));
        $this->get(route('promotions.index', ['status' => 'scheduled']))->assertInertia(fn (Assert $p) => $p->has('rows', 1)->where('rows.0.name', 'Soon'));
        $this->get(route('promotions.create'))->assertInertia(fn (Assert $p) => $p->component('promotions/Form')->where('promotion', null)->has('categories')->has('brands'));
    }

    public function test_create_stores_uppercased_code_and_targets_then_edit_updates(): void
    {
        $cat = Category::create(['name' => 'Tees']);
        $brand = Brand::create(['name' => 'Acme']);
        $prod = Product::create(['name' => 'Hat']);

        $this->post(route('promotions.store'), $this->payload(['scope' => 'category', 'targets' => ['category' => [$cat->id]]]))->assertRedirect(route('promotions.index'));
        $p = Promotion::firstOrFail();
        $this->assertSame('EID10', $p->code);
        $this->assertSame([['category', $cat->id]], $p->targets->map(fn ($t) => [$t->target_type, $t->target_id])->all());

        $this->put(route('promotions.update', $p), $this->payload(['code' => 'EID10', 'scope' => 'product', 'targets' => ['product' => [$prod->id], 'brand' => [$brand->id]]]))->assertRedirect();
        $this->assertSame([['product', $prod->id]], $p->fresh()->targets->map(fn ($t) => [$t->target_type, $t->target_id])->all()); // only the chosen scope's targets are kept
        $this->get(route('promotions.edit', $p))->assertInertia(fn (Assert $a) => $a->component('promotions/Form')->where('promotion.targets.product', [$prod->id])->where('promotion.target_products.0.name', 'Hat'));
    }

    public function test_validation_rules(): void
    {
        $this->post(route('promotions.store'), $this->payload(['value' => 0]))->assertSessionHasErrors('value');
        $this->post(route('promotions.store'), $this->payload(['value' => 150]))->assertSessionHasErrors('value');
        $this->post(route('promotions.store'), $this->payload(['kind' => 'bxgy', 'value' => 100]))->assertSessionHasErrors('buy_qty');
        $this->post(route('promotions.store'), $this->payload(['scope' => 'brand', 'targets' => ['brand' => []]]))->assertSessionHasErrors('scope');
        $this->post(route('promotions.store'), $this->payload(['starts_at' => '2026-12-02', 'ends_at' => '2026-12-01']))->assertSessionHasErrors('ends_at');
        $this->post(route('promotions.store'), $this->payload(['code' => 'bad code!']))->assertSessionHasErrors('code');
        $this->assertSame(0, Promotion::count());

        $this->post(route('promotions.store'), $this->payload())->assertSessionHasNoErrors();
        $this->post(route('promotions.store'), $this->payload(['name' => 'Dup']))->assertSessionHasErrors('code'); // codes are unique
    }

    public function test_kind_specific_columns_are_cleaned(): void
    {
        $brand = Brand::create(['name' => 'Acme']);
        $this->post(route('promotions.store'), $this->payload(['kind' => 'free_delivery', 'code' => null, 'value' => 99, 'min_qty' => 3, 'buy_qty' => 2, 'scope' => 'brand', 'targets' => ['brand' => [$brand->id]], 'min_order_amount' => 500]))->assertSessionHasNoErrors();
        $p = Promotion::firstOrFail();
        $this->assertEquals([0, null, null, null, 'all', 500, 0], [$p->value, $p->min_qty, $p->buy_qty, $p->code, $p->scope, $p->min_order_amount, $p->targets()->count()]);
    }

    public function test_toggle_delete_and_redemptions_log(): void
    {
        $p = Promotion::create(['name' => 'X', 'value' => 5]);
        $inv = Invoice::create(['name' => 'A', 'total' => '100']);
        PromotionRedemption::create(['promotion_id' => $p->id, 'invoice_id' => $inv->id, 'amount' => 12.5]);

        $this->post(route('promotions.toggle', $p))->assertRedirect();
        $this->assertFalse($p->fresh()->active);
        $this->get(route('promotions.show', $p))->assertInertia(fn (Assert $a) => $a->component('promotions/Show')->where('total_discount', 12.5)->has('redemptions.data', 1)->where('redemptions.data.0.invoice.id', $inv->id));
        $this->delete(route('promotions.destroy', $p))->assertRedirect(route('promotions.index'));
        $this->assertSame([0, 0], [Promotion::count(), PromotionRedemption::count()]);
    }
}
