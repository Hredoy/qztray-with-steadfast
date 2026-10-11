<?php

namespace Tests\Feature\Preorder;

use App\Models\CashAccount;
use App\Models\Invoice;
use App\Models\PreorderDemand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\User;
use App\Support\Erp\PreorderSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreorderCreateTest extends TestCase
{
    use RefreshDatabase;

    private function variant(float $price = 100): ProductVariant
    {
        return ProductVariant::create(['product_id' => Product::create(['name' => 'Tee'])->id, 'variant_name' => 'M', 'sku' => 'T'.uniqid(), 'sale_price' => $price, 'last_cost' => 60, 'stock' => 0]);
    }

    private function payload(array $items, array $extra = []): array
    {
        return array_merge(['name' => 'a', 'phone' => '01700000000', 'address' => 'x', 'delivery_type' => 2, 'sale_type' => 'preorder', 'items' => $items], $extra);
    }

    private function sell(array $p)
    {
        return $this->actingAs(User::factory()->create())->post(route('invoices.store'), $p);
    }

    public function test_refused_while_flag_off(): void
    {
        $v = $this->variant();
        $this->sell($this->payload([['product_variant_id' => $v->id, 'qty' => 1]]))->assertSessionHasErrors('sale_type');
        $this->assertSame(0, Invoice::count());
    }

    public function test_preorder_with_zero_stock_creates_demand_and_deposit_without_reserving(): void
    {
        config(['features.preorder_enabled' => true]);
        $v = $this->variant();
        $acc = CashAccount::create(['name' => 'Box', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
        $this->sell($this->payload([['product_variant_id' => $v->id, 'qty' => 3]], ['payments' => [['amount' => 100, 'method' => 'cash', 'cash_account_id' => $acc->id]]]))->assertSessionHasNoErrors();

        $inv = Invoice::firstOrFail();
        $this->assertSame(['preorder', 'none', 'pre_ordered'], [$inv->sale_type, $inv->stock_state, $inv->fulfillment_status]);
        $this->assertEquals([300, 100, 200], [$inv->grand_total, $inv->paid_amount, $inv->due_amount]);
        $this->assertSame('deposit', $inv->payments()->first()->type);
        $d = PreorderDemand::firstOrFail();
        $this->assertSame([$v->id, 3, 0, 'open'], [$d->variant_id, $d->qty, $d->qty_allocated, $d->status]);
        $this->assertNotNull($d->deposit_at);
        $this->assertNull(StockLevel::where('product_variant_id', $v->id)->first());
        $this->assertSame('pre_ordered', $inv->events()->first()->to_state);
    }

    public function test_normal_sale_still_blocked_at_zero_stock(): void
    {
        config(['features.preorder_enabled' => true, 'features.inventory_enforce' => true]);
        $v = $this->variant();
        $this->sell($this->payload([['product_variant_id' => $v->id, 'qty' => 1]], ['sale_type' => 'normal']))->assertSessionHasErrors('items.0.qty');
        $this->assertSame(0, PreorderDemand::count());
    }

    public function test_inline_new_product_creates_preorder_only_product_with_zero_stock(): void
    {
        config(['features.preorder_enabled' => true]);
        $this->sell($this->payload([['qty' => 2, 'new_product' => ['name' => 'Drop Hoodie', 'variant_name' => 'L', 'expected_cost' => 40, 'price' => 90]]]))->assertSessionHasNoErrors();

        $p = Product::where('name', 'Drop Hoodie')->firstOrFail();
        $this->assertSame('preorder_only', $p->status);
        $v = $p->variants()->firstOrFail();
        $this->assertEquals([90, 40, 0], [$v->sale_price, $v->last_cost, $v->stock]);
        $this->assertEquals(180, Invoice::firstOrFail()->grand_total);
        $this->assertSame($v->id, PreorderDemand::firstOrFail()->variant_id);
    }

    public function test_minimum_deposit_is_enforced(): void
    {
        config(['features.preorder_enabled' => true]);
        PreorderSettings::save('refund', 50, false);
        $v = $this->variant();
        $acc = CashAccount::create(['name' => 'Box', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
        $this->sell($this->payload([['product_variant_id' => $v->id, 'qty' => 2]], ['payments' => [['amount' => 99, 'method' => 'cash', 'cash_account_id' => $acc->id]]]))->assertSessionHasErrors('payments');
        $this->assertSame(0, Invoice::count());
        $this->sell($this->payload([['product_variant_id' => $v->id, 'qty' => 2]], ['payments' => [['amount' => 100, 'method' => 'cash', 'cash_account_id' => $acc->id]]]))->assertSessionHasNoErrors();
        $this->assertSame(1, Invoice::count());
    }

    public function test_create_page_exposes_preorder_config_and_index_filters_by_sale_type(): void
    {
        config(['features.preorder_enabled' => true]);
        PreorderSettings::save('refund', 25, false);
        $v = $this->variant();
        $u = User::factory()->create();
        $this->actingAs($u)->get(route('invoices.create'))->assertInertia(fn ($p) => $p->where('sale.preorder.enabled', true)->where('sale.preorder.depositMinPercent', 25));
        $this->actingAs($u)->post(route('invoices.store'), $this->payload([['product_variant_id' => $v->id, 'qty' => 1]], ['payments' => [['amount' => 25, 'method' => 'cash']]]))->assertSessionHasNoErrors();
        $this->actingAs($u)->post(route('invoices.store'), $this->payload([['product_variant_id' => $v->id, 'qty' => 1]], ['sale_type' => 'normal']));
        $this->assertSame(2, Invoice::count());
        $this->actingAs($u)->get('/invoices?sale_type=preorder')->assertInertia(fn ($p) => $p->has('invoices.data', 1)->where('invoices.data.0.sale_type', 'preorder'));
        $this->actingAs($u)->get('/preorders')->assertRedirect('/invoices?sale_type=preorder');
    }
}
