<?php

namespace Tests\Feature\Promotions;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\Role;
use App\Models\User;
use App\Services\InventoryService;
use App\Support\Erp\DiscountLimits;
use App\Support\Erp\TaxSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromotionSaleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user = User::factory()->create());
    }

    private function variant(float $price = 100, int $stock = 20): ProductVariant
    {
        $v = ProductVariant::create(['product_id' => Product::create(['name' => 'Tee'.uniqid()])->id, 'variant_name' => 'M', 'sku' => 'T'.uniqid(), 'sale_price' => $price, 'last_cost' => 60, 'stock' => 0]);
        $stock && app(InventoryService::class)->move($v, 'adjust', $stock);

        return $v;
    }

    private function body(array $items, array $extra = []): array
    {
        return array_merge(['name' => 'a', 'phone' => '01700000000', 'address' => 'x', 'delivery_type' => 2, 'items' => $items], $extra);
    }

    public function test_promotion_changes_the_stored_invoice_and_logs_a_redemption(): void
    {
        $v = $this->variant();
        $p = Promotion::create(['name' => 'Ten off', 'value' => 10]);

        $this->post(route('invoices.store'), $this->body([['product_variant_id' => $v->id, 'qty' => 2]], ['delivery_charge' => 30]))->assertSessionHasNoErrors();

        $inv = Invoice::firstOrFail();
        $this->assertEquals([200, 20, 210], [$inv->subtotal, $inv->discount_total, $inv->grand_total]);
        $this->assertEquals(20, $inv->items()->first()->discount);
        $r = PromotionRedemption::firstOrFail();
        $this->assertEquals([$p->id, $inv->id, 20], [$r->promotion_id, $r->invoice_id, $r->amount]);
    }

    public function test_preview_matches_what_gets_stored(): void
    {
        $v = $this->variant();
        $w = $this->variant(50);
        TaxSettings::save(10, false);
        Promotion::create(['name' => 'Ten off', 'value' => 10]);
        Promotion::create(['name' => 'Order 5%', 'kind' => 'order', 'value' => 5, 'min_order_amount' => 100]);
        Promotion::create(['name' => 'Ship free', 'kind' => 'free_delivery', 'min_order_amount' => 100]);
        $items = [['product_variant_id' => $v->id, 'qty' => 2, 'discount' => 15, 'discount_type' => 'fixed'], ['product_variant_id' => $w->id, 'qty' => 3]];
        $extra = ['delivery_charge' => 60, 'order_discount' => 10, 'order_discount_type' => 'percent'];

        $preview = $this->postJson(route('sales.preview'), $this->body($items, $extra))->assertOk()->json();
        $this->post(route('invoices.store'), $this->body($items, $extra))->assertSessionHasNoErrors();

        $inv = Invoice::firstOrFail();
        $this->assertEquals($preview['totals']['grand_total'], $inv->grand_total);
        $this->assertEquals($preview['totals']['discount_total'], $inv->discount_total);
        $this->assertEquals($preview['totals']['tax_total'], $inv->tax_total);
        $this->assertTrue($preview['free_delivery']);
        $this->assertEquals(0, $inv->delivery_charge);
        $this->assertSame(['Ten off', 'Order 5%', 'Ship free'], array_column($preview['applied'], 'name'));
        $this->assertSame(3, PromotionRedemption::where('invoice_id', $inv->id)->count());
    }

    public function test_no_promotions_leaves_totals_exactly_as_before(): void
    {
        $v = $this->variant();
        $preview = $this->postJson(route('sales.preview'), $this->body([['product_variant_id' => $v->id, 'qty' => 3, 'discount' => 10, 'discount_type' => 'percent']], ['order_discount' => 7, 'delivery_charge' => 20]))->json();

        $this->assertSame([], $preview['applied']);
        $this->assertEquals(270 - 7 + 20, $preview['totals']['grand_total']);
    }

    public function test_coupons_are_required_to_apply_and_bad_ones_block_the_sale(): void
    {
        $v = $this->variant();
        Promotion::create(['name' => 'Code', 'value' => 20, 'code' => 'SAVE20']);
        $items = [['product_variant_id' => $v->id, 'qty' => 1]];

        $this->assertEquals(100, $this->postJson(route('sales.preview'), $this->body($items))->json('totals.grand_total'));
        $ok = $this->postJson(route('sales.preview'), $this->body($items, ['coupons' => ['save20']]))->json();
        $this->assertEquals(80, $ok['totals']['grand_total']);
        $this->assertTrue($ok['coupons'][0]['valid']);

        $bad = $this->postJson(route('sales.preview'), $this->body($items, ['coupons' => ['NOPE']]))->assertOk()->json();
        $this->assertSame('unknown', $bad['coupons'][0]['reason']); // preview reports, never throws

        $this->post(route('invoices.store'), $this->body($items, ['coupons' => ['NOPE']]))->assertSessionHasErrors('coupons');
        $this->assertSame(0, Invoice::count());
        $this->post(route('invoices.store'), $this->body($items, ['coupons' => ['SAVE20']]))->assertSessionHasNoErrors();
        $this->assertEquals(80, Invoice::firstOrFail()->grand_total);
    }

    public function test_usage_limit_stops_a_promotion_after_it_is_used_up(): void
    {
        $v = $this->variant();
        $c = Customer::create(['name' => 'C', 'phone' => '01711111111']);
        Promotion::create(['name' => 'Once each', 'value' => 10, 'per_customer_limit' => 1]);
        $items = [['product_variant_id' => $v->id, 'qty' => 1]];

        $this->post(route('invoices.store'), $this->body($items, ['customer_id' => $c->id]))->assertSessionHasNoErrors();
        $this->post(route('invoices.store'), $this->body($items, ['customer_id' => $c->id]))->assertSessionHasNoErrors();

        $this->assertEquals([90, 100], Invoice::orderBy('id')->pluck('grand_total')->map(fn ($x) => (float) $x)->all());
    }

    public function test_role_limit_applies_to_manual_discounts_only(): void
    {
        $v = $this->variant();
        Promotion::create(['name' => 'Half', 'value' => 50]); // a promotion may exceed the limit: it is not a manual discount
        $role = Role::firstOrCreate(['name' => 'cashier'], ['label' => 'Cashier']);
        $this->user->roles()->attach($role);
        DiscountLimits::save(100, ['cashier' => 10]);
        $items = fn (array $d) => [['product_variant_id' => $v->id, 'qty' => 1] + $d];

        $this->post(route('invoices.store'), $this->body($items(['discount' => 11, 'discount_type' => 'percent'])))->assertSessionHasErrors('items.0.discount');
        $this->post(route('invoices.store'), $this->body($items(['discount' => 11, 'discount_type' => 'fixed'])))->assertSessionHasErrors('items.0.discount');
        $this->post(route('invoices.store'), $this->body($items([]), ['order_discount' => 20, 'order_discount_type' => 'percent']))->assertSessionHasErrors('order_discount');
        $this->assertSame(0, Invoice::count());

        $this->post(route('invoices.store'), $this->body($items(['discount' => 10, 'discount_type' => 'percent'])))->assertSessionHasNoErrors();
        $this->assertEquals(45, Invoice::firstOrFail()->grand_total); // 10 manual, then 50% of the rest
    }

    public function test_super_admin_is_unlimited_and_default_limit_applies_to_roleless_users(): void
    {
        $v = $this->variant();
        DiscountLimits::save(5, []);
        $items = [['product_variant_id' => $v->id, 'qty' => 1, 'discount' => 20, 'discount_type' => 'percent']];

        $this->post(route('invoices.store'), $this->body($items))->assertSessionHasErrors('items.0.discount');

        $super = User::factory()->create();
        $super->roles()->attach(Role::firstOrCreate(['name' => 'super_admin'], ['label' => 'Super admin']));
        $this->actingAs($super)->post(route('invoices.store'), $this->body($items))->assertSessionHasNoErrors();
        $this->assertSame(1, Invoice::count());
    }

    public function test_discount_limits_settings_page(): void
    {
        Role::firstOrCreate(['name' => 'cashier'], ['label' => 'Cashier']);
        $this->actingAs($this->superAdmin());
        $this->get('/settings/discount-limits')->assertInertia(fn ($p) => $p->component('settings/DiscountLimits')->where('limits.default_max_percent', 100)->where('roles', fn ($roles) => collect($roles)->pluck('name')->contains('cashier') && ! collect($roles)->pluck('name')->contains('super_admin')));
        $this->put('/settings/discount-limits', ['default_max_percent' => 15, 'roles' => ['cashier' => 5, 'other' => '']])->assertRedirect();
        $this->assertSame(['default_max_percent' => 15.0, 'roles' => ['cashier' => 5.0]], DiscountLimits::get());
        $this->put('/settings/discount-limits', ['default_max_percent' => 150])->assertSessionHasErrors('default_max_percent');
    }
}
