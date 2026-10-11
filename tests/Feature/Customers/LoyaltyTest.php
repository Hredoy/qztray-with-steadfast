<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\LoyaltyEntry;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Customers\LoyaltyService;
use App\Services\InventoryService;
use App\Services\Sales\InvoiceFulfillment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LoyaltyTest extends TestCase
{
    use RefreshDatabase;

    private function on(array $over = []): void
    {
        LoyaltyService::save($over + ['enabled' => true, 'earn_per_100' => 1, 'redeem_value' => 2, 'min_redeem_points' => 0, 'max_redeem_percent' => 100, 'earn_history' => false, 'tiers' => []]);
    }

    private function customer(int $points = 0): Customer
    {
        $c = Customer::create(['name' => 'Rina', 'phone' => '01711111111']);
        $points && app(LoyaltyService::class)->adjust($c, $points, 'seed');

        return $c->fresh();
    }

    private function invoice(Customer $c, float $total, string $status = 'confirmed'): Invoice
    {
        $i = Invoice::create(['name' => 'R', 'total' => (string) $total, 'customer_id' => $c->id]);
        $i->forceFill(['grand_total' => $total, 'fulfillment_status' => $status, 'stock_state' => 'none'])->save();

        return $i->fresh();
    }

    private function deliver(Invoice $i): void
    {
        $i->forceFill(['fulfillment_status' => 'delivered'])->save();
    }

    public function test_points_are_earned_once_on_delivery_and_nothing_while_off(): void
    {
        $c = $this->customer();
        $i = $this->invoice($c, 1050);
        $this->deliver($i);
        $this->assertSame(0, $c->fresh()->loyalty_points);       // loyalty off: nothing

        $this->on();
        $j = $this->invoice($c, 1050);
        $this->assertSame(0, $c->fresh()->loyalty_points);       // not delivered yet
        $this->deliver($j);
        $this->assertSame(10, $c->fresh()->loyalty_points);      // floor(1050 / 100 * 1)
        $j->forceFill(['notes' => 'touch'])->save();
        $j->forceFill(['delivery_status' => 'delivered'])->save();
        app(LoyaltyService::class)->sync($j->fresh());
        $this->assertSame(10, $c->fresh()->loyalty_points);      // idempotent
        $this->assertSame(1, LoyaltyEntry::where('type', 'earn')->count());
    }

    public function test_legacy_courier_delivery_also_earns(): void
    {
        $this->on();
        $c = $this->customer();
        $i = Invoice::create(['name' => 'R', 'total' => '500', 'customer_id' => $c->id]);
        $i->forceFill(['grand_total' => 500])->save();
        $i->forceFill(['delivery_status' => 'delivered'])->save();

        $this->assertSame(5, $c->fresh()->loyalty_points);
    }

    public function test_return_or_cancel_takes_the_points_back_once(): void
    {
        $this->on();
        $c = $this->customer();
        $i = $this->invoice($c, 1000);
        $this->deliver($i);
        $this->assertSame(10, $c->fresh()->loyalty_points);

        $i->forceFill(['fulfillment_status' => 'returned'])->save();
        $this->assertSame(0, $c->fresh()->loyalty_points);
        app(LoyaltyService::class)->sync($i->fresh());
        $this->assertSame(0, $c->fresh()->loyalty_points);
        $this->assertSame(['earn', 'reverse'], LoyaltyEntry::orderBy('id')->pluck('type')->all());
    }

    public function test_tier_multiplier_applies_from_total_spend(): void
    {
        $this->on(['tiers' => [['name' => 'Gold', 'min_spent' => 5000, 'multiplier' => 2]]]);
        $c = $this->customer();
        $this->assertNull(app(LoyaltyService::class)->tierFor(100));
        $this->assertSame('Gold', app(LoyaltyService::class)->tierFor(5000)['name']);

        $small = $this->invoice($c, 1000);
        $this->deliver($small);
        $this->assertSame(10, $c->fresh()->loyalty_points);        // below the tier
        $big = $this->invoice($c, 5000);
        $this->deliver($big);                                       // spend is now 6000: Gold, so 5000/100 * 2 = 100
        $this->assertSame(110, $c->fresh()->loyalty_points);
    }

    public function test_quote_validates_balance_minimum_and_cap(): void
    {
        $this->on(['min_redeem_points' => 10, 'max_redeem_percent' => 50]);
        $c = $this->customer(100);
        $svc = app(LoyaltyService::class);

        $this->assertEquals(40.0, $svc->quote($c, 20, 200));            // 20 points * 2 = 40 <= 50% of 200
        $this->assertSame(50, $svc->maxRedeemablePoints($c, 200));      // 50% of 200 = 100 / 2
        foreach ([[5, 'Redeem at least'], [101, 'only has'], [60, 'At most']] as [$pts, $msg]) {
            try {
                $svc->quote($c, $pts, 200);
                $this->fail("expected failure for $pts");
            } catch (ValidationException $e) {
                $this->assertStringContainsString($msg, $e->errors()['redeem_points'][0]);
            }
        }
        $this->expectException(ValidationException::class);
        $svc->quote(null, 20, 200);
    }

    public function test_adjust_cannot_go_negative_and_needs_a_note_via_http(): void
    {
        $this->on();
        $admin = User::factory()->create();
        $admin->roles()->attach(\App\Models\Role::where('name', 'super_admin')->firstOrFail());
        $this->actingAs($admin);
        $c = $this->customer(10);

        $this->post(route('loyalty.adjust', $c), ['points' => -11, 'note' => 'x'])->assertSessionHasErrors('points');
        $this->post(route('loyalty.adjust', $c), ['points' => 5])->assertSessionHasErrors('note');
        $this->post(route('loyalty.adjust', $c), ['points' => -4, 'note' => 'Goodwill reversal'])->assertSessionHasNoErrors();
        $this->assertSame(6, $c->fresh()->loyalty_points);
        $this->assertSame('adjust', LoyaltyEntry::latest('id')->first()->type);
    }

    public function test_redeeming_points_on_a_sale_pays_part_of_it_and_is_not_earned_on(): void
    {
        $this->on();
        $this->actingAs(User::factory()->create());
        $c = $this->customer(30);
        $v = ProductVariant::create(['product_id' => Product::create(['name' => 'Tee'])->id, 'sku' => 'T1', 'sale_price' => 100, 'stock' => 0]);
        app(InventoryService::class)->move($v, 'adjust', 10);

        $this->post(route('invoices.store'), ['name' => 'a', 'phone' => '01700000000', 'address' => 'x', 'delivery_type' => 2, 'customer_id' => $c->id,
            'items' => [['product_variant_id' => $v->id, 'qty' => 3]], 'redeem_points' => 40])->assertSessionHasErrors('redeem_points'); // only 30 points
        $this->assertSame(0, Invoice::count());

        $this->post(route('invoices.store'), ['name' => 'a', 'phone' => '01700000000', 'address' => 'x', 'delivery_type' => 2, 'customer_id' => $c->id,
            'items' => [['product_variant_id' => $v->id, 'qty' => 3]], 'redeem_points' => 30])->assertSessionHasNoErrors();

        $inv = Invoice::firstOrFail();
        $this->assertEquals([300, 60, 240], [$inv->grand_total, $inv->paid_amount, $inv->due_amount]);   // 30 points * ৳2
        $this->assertSame(0, $c->fresh()->loyalty_points);
        $this->assertSame('loyalty', $inv->payments()->firstOrFail()->method);
        $this->assertSame('redeem', LoyaltyEntry::where('invoice_id', $inv->id)->firstOrFail()->type);

        app(InvoiceFulfillment::class)->startFulfilling($inv);
        app(InvoiceFulfillment::class)->ship($inv->fresh());
        app(InvoiceFulfillment::class)->deliver($inv->fresh());
        $this->assertSame(2, $c->fresh()->loyalty_points); // earns on 300 - 60 = 240 -> 2 points
    }

    public function test_enabling_with_history_credits_past_deliveries_once(): void
    {
        $this->actingAs(User::factory()->create());
        $c = $this->customer();
        $this->deliver($this->invoice($c, 1000));
        $this->deliver($this->invoice($c, 2000));
        $this->invoice($c, 5000); // not delivered
        $this->assertSame(0, $c->fresh()->loyalty_points);

        $settings = ['enabled' => true, 'earn_per_100' => 1, 'redeem_value' => 1, 'min_redeem_points' => 0, 'max_redeem_percent' => 100, 'earn_history' => true, 'tiers' => []];
        $this->put(route('settings.loyalty.update'), $settings)->assertSessionHas('success');
        $this->assertSame(30, $c->fresh()->loyalty_points);

        $this->put(route('settings.loyalty.update'), $settings);
        $this->post(route('settings.loyalty.backfill'))->assertSessionHas('success');
        $this->assertSame(30, $c->fresh()->loyalty_points);
    }

    public function test_pages_render(): void
    {
        $this->on();
        $this->actingAs(User::factory()->create());
        $c = $this->customer(25);

        $this->get(route('settings.loyalty'))->assertInertia(fn (Assert $p) => $p->component('settings/Loyalty')->where('settings.enabled', true));
        $this->get(route('loyalty.index'))->assertInertia(fn (Assert $p) => $p->component('loyalty/Index')->has('rows.data', 1)->where('rows.data.0.points', 25));
        $this->get(route('customers.show', $c))->assertInertia(fn (Assert $p) => $p->where('loyalty.points', 25)->where('loyalty.value', 50)->has('loyalty.history', 1));
        $this->get(route('invoices.create'))->assertInertia(fn (Assert $p) => $p->where('sale.loyalty.enabled', true)->where('customers.0.loyalty_points', 25));
    }

    public function test_settings_validation(): void
    {
        $this->actingAs(User::factory()->create());
        $ok = ['enabled' => true, 'earn_per_100' => 1, 'redeem_value' => 1, 'min_redeem_points' => 0, 'max_redeem_percent' => 100, 'earn_history' => false, 'tiers' => []];

        $this->put(route('settings.loyalty.update'), array_merge($ok, ['max_redeem_percent' => 120]))->assertSessionHasErrors('max_redeem_percent');
        $this->put(route('settings.loyalty.update'), array_merge($ok, ['tiers' => [['name' => 'Gold', 'min_spent' => 100, 'multiplier' => 0.5]]]))->assertSessionHasErrors('tiers.0.multiplier');
        $this->put(route('settings.loyalty.update'), array_merge($ok, ['tiers' => [['name' => 'Silver', 'min_spent' => 100, 'multiplier' => 1.5], ['name' => 'Bronze', 'min_spent' => 10, 'multiplier' => 1]]]))->assertSessionHasNoErrors();
        $this->assertSame(['Bronze', 'Silver'], array_column(LoyaltyService::settings()['tiers'], 'name')); // stored sorted by threshold
    }
}
