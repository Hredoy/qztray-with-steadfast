<?php

namespace Tests\Feature\Inventory;

use App\Models\Funder;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTransferTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        $u = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'stock_keeper'], ['label' => 'Stock keeper']);
        $role->permissions()->sync(Permission::where('name', 'inventory.manage')->pluck('id'));
        $u->roles()->attach($role);

        return $u;
    }

    private function variant(int $qty, float $cost = 0, ?Product $product = null, array $attrs = []): ProductVariant
    {
        $v = ProductVariant::factory()->create($attrs + ['cost_price' => $cost, 'avg_cost' => $cost ?: null, 'last_cost' => $cost ?: null]
            + ($product ? ['product_id' => $product->id] : []));
        $qty && app(InventoryService::class)->move($v, 'purchase', $qty, ['purchase', 1]);

        return $v;
    }

    private function send(ProductVariant $from, ProductVariant $to, int $qty, string $reason = 'Mislabelled')
    {
        return $this->post(route('inventory.transfers.store'), ['from_variant_id' => $from->id, 'to_variant_id' => $to->id, 'qty' => $qty, 'reason' => $reason]);
    }

    private function onHand(ProductVariant $v): int
    {
        return StockLevel::forVariant($v)->on_hand;
    }

    public function test_moves_stock_between_products_and_records_who_and_why(): void
    {
        // Two separate products: the Default variant of a simple product into a variant of another one.
        $from = $this->variant(10, 100, attrs: ['variant_name' => 'Default', 'is_default' => true]);
        $to = $this->variant(5, 40);
        $user = $this->staff();

        $this->actingAs($user);
        $this->send($from, $to, 4)->assertSessionHasNoErrors()->assertRedirect(route('inventory.transfers.index'));

        $this->assertSame([6, 9], [$this->onHand($from), $this->onHand($to)]);
        $this->assertSame([6, 9], [$from->fresh()->stock, $to->fresh()->stock]);
        $t = StockTransfer::sole();
        $this->assertSame([$from->id, $to->id, 4, 'Mislabelled', $user->id], [$t->from_variant_id, $t->to_variant_id, $t->qty, $t->reason, $t->user_id]);
        $this->assertNotNull($t->created_at);
        foreach ([[$from, 'transfer_out', -4], [$to, 'transfer_in', 4]] as [$v, $type, $qty]) {
            $this->assertDatabaseHas('stock_movements', ['product_variant_id' => $v->id, 'type' => $type, 'qty' => $qty, 'ref_type' => 'stock_transfer', 'ref_id' => $t->id, 'user_id' => $user->id]);
        }

        $rows = $this->get(route('inventory.transfers.index'))->assertOk()->viewData('page')['props']['rows']['data'];
        $this->assertSame([4, 'Mislabelled', $user->name], [$rows[0]['qty'], $rows[0]['reason'], $rows[0]['user']]);
    }

    public function test_cost_follows_the_goods_so_stock_value_is_unchanged(): void
    {
        $from = $this->variant(10, 100);
        $to = $this->variant(6, 40);
        $this->actingAs($this->staff());

        $this->send($from, $to, 4)->assertSessionHasNoErrors();

        // (6 x 40 + 4 x 100) / 10 = 64; value before = 1000 + 240, after = 600 + 640.
        $to->refresh();
        $this->assertSame([64.0, 64.0, 64.0], [(float) $to->avg_cost, (float) $to->last_cost, (float) $to->cost_price]);
        $this->assertSame(100.0, (float) $from->fresh()->avg_cost);
        $this->assertDatabaseHas('variant_cost_history', ['product_variant_id' => $to->id, 'source' => 'transfer', 'new_cost' => 64]);
    }

    public function test_empty_destination_takes_source_cost_and_unknown_cost_changes_nothing(): void
    {
        $this->actingAs($this->staff());

        $empty = $this->variant(0, 40);
        $this->send($this->variant(5, 100), $empty, 2)->assertSessionHasNoErrors();
        $this->assertSame(100.0, (float) $empty->fresh()->avg_cost);

        $known = $this->variant(3, 40);
        $this->send($this->variant(5), $known, 2)->assertSessionHasNoErrors();
        $this->assertSame(40.0, (float) $known->fresh()->avg_cost);
    }

    public function test_refuses_more_than_unreserved_stock(): void
    {
        [$from, $to] = [$this->variant(10, 100), $this->variant(0)];
        app(InventoryService::class)->reserve($from, 7);
        $this->actingAs($this->staff());

        $this->send($from, $to, 4)->assertSessionHasErrors('qty');

        $this->assertSame([10, 0], [$this->onHand($from), $this->onHand($to)]);
        $this->assertSame(0, StockTransfer::count());
        $this->assertSame(0, StockMovement::whereIn('type', ['transfer_in', 'transfer_out'])->count());
        $this->send($from, $to, 3)->assertSessionHasNoErrors();
    }

    public function test_refuses_bad_requests(): void
    {
        [$from, $to] = [$this->variant(10), $this->variant(0)];
        $this->actingAs($this->staff());

        $this->send($from, $from, 1)->assertSessionHasErrors('to_variant_id');
        $this->send($from, $to, 0)->assertSessionHasErrors('qty');
        $this->send($from, $to, 1, '')->assertSessionHasErrors('reason');
        $to->update(['is_active' => false]);
        $this->send($from, $to, 1)->assertSessionHasErrors('to_variant_id');
        $this->assertSame(0, StockTransfer::count());
    }

    public function test_a_disabled_source_can_still_be_emptied_and_found_in_the_picker(): void
    {
        $from = $this->variant(3, attrs: ['sku' => 'OLD-1', 'is_active' => false]);
        $to = $this->variant(0);
        $this->actingAs($this->staff());

        $this->getJson(route('products.lookup', ['code' => 'OLD-1']))->assertJsonCount(0);
        $this->getJson(route('products.lookup', ['code' => 'OLD-1', 'countable' => 1]))->assertJsonPath('0.variant_id', $from->id);
        $this->send($from, $to, 3)->assertSessionHasNoErrors();
        $this->assertSame(3, $this->onHand($to));
    }

    public function test_refuses_to_move_stock_from_one_funder_to_another(): void
    {
        $funded = Product::create(['name' => 'Funded', 'funder_id' => Funder::create(['name' => 'Partner'])->id]);
        $owned = Product::create(['name' => 'Owned', 'funder_id' => Funder::owner()->id]);
        $this->actingAs($this->staff());

        $this->send($this->variant(5, product: $funded), $this->variant(0), 1)->assertSessionHasErrors('to_variant_id');
        // "No funder" means the owner, so these two are the same pocket.
        $this->send($this->variant(5, product: $owned), $this->variant(0), 1)->assertSessionHasNoErrors();
    }

    public function test_needs_inventory_manage(): void
    {
        [$from, $to] = [$this->variant(5), $this->variant(0)];
        $this->actingAs(User::factory()->create());

        $this->get(route('inventory.transfers.index'))->assertForbidden();
        $this->send($from, $to, 1)->assertForbidden();
        $this->assertSame(5, $this->onHand($from));
    }
}
