<?php

namespace Tests\Feature\Preorder;

use App\Actions\AcceptQuotation;
use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PreorderDemand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Preorder\DemandPool;
use App\Services\Preorder\PreorderStats;
use App\Services\PurchaseReceivingService;
use App\Services\Sales\InvoiceFulfillment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreorderDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private CashAccount $box;

    private ProductVariant $v;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.preorder_enabled' => true]);
        $this->actingAs($this->user = User::factory()->create());
        $this->box = CashAccount::create(['name' => 'Box', 'type' => 'cash_in_hand', 'opening_balance' => 0, 'current_balance' => 0]);
        $this->v = ProductVariant::create(['product_id' => Product::create(['name' => 'Drop', 'status' => 'preorder_only'])->id, 'variant_name' => 'M', 'sku' => 'D1', 'sale_price' => 100, 'stock' => 0]);
    }

    private function preorder(int $qty = 2, float $deposit = 50, ?Customer $c = null): Invoice
    {
        $this->post(route('invoices.store'), ['name' => 'a', 'phone' => '01700000000', 'address' => 'x', 'delivery_type' => 2, 'sale_type' => 'preorder', 'customer_id' => $c?->id,
            'items' => [['product_variant_id' => $this->v->id, 'qty' => $qty]], 'payments' => $deposit > 0 ? [['amount' => $deposit, 'method' => 'cash', 'cash_account_id' => $this->box->id]] : []])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    public function test_revenue_is_recognised_at_delivery_not_at_order_or_deposit(): void
    {
        $inv = $this->preorder(2, 100); // 200 total, 100 deposit
        $normal = Invoice::create(['name' => 'N', 'total' => '300', 'sale_type' => 'normal']);

        $revenue = fn () => (float) Invoice::revenueRecognised()->sum('total');
        $this->assertEquals(300, $revenue());          // the pre-order is not revenue yet
        $inv->forceFill(['fulfillment_status' => 'shipped'])->save();
        $this->assertEquals(300, $revenue());          // nor when shipped
        $inv->forceFill(['fulfillment_status' => 'delivered'])->save();
        $this->assertEquals(500, $revenue());          // recognised on delivery
        $this->actingAs($this->user)->get(route('dashboard'))->assertInertia(fn ($p) => $p->where('business.totalRevenue', 500));
        $inv->forceFill(['fulfillment_status' => 'cancelled'])->save();
        $this->assertEquals(300, $revenue());
        unset($normal);
    }

    public function test_dashboard_and_mobile_expose_preorder_summary(): void
    {
        $this->preorder(2, 50);
        $this->preorder(1, 25);

        $s = app(PreorderStats::class)->summary();
        $this->assertSame([75.0, 2, 3, 0, 0], [$s['deposits_held'], $s['open_preorders'], $s['awaiting_purchase'], $s['awaiting_arrival'], $s['ready_to_ship']]);

        $this->get(route('dashboard'))->assertInertia(fn ($p) => $p->where('preorder.deposits_held', 75)->where('preorder.open_preorders', 2));
    }

    public function test_summary_follows_the_pipeline_to_ready(): void
    {
        $inv = $this->preorder(2, 50);
        $q = app(DemandPool::class)->requestQuotation(Supplier::create(['name' => 'Acme'])->id, PreorderDemand::pluck('id')->all());
        $q->update(['status' => 'quoted']);
        $q->items()->update(['quoted_price' => 60]);
        $po = app(AcceptQuotation::class)($q->fresh());
        $s = app(PreorderStats::class)->summary();
        $this->assertSame([0, 2, 0], [$s['awaiting_purchase'], $s['awaiting_arrival'], $s['ready_to_ship']]);

        app(PurchaseReceivingService::class)->receiveLines($po, [['item_id' => $po->items->first()->id, 'quantity' => 2]], null, $this->user);
        $s = app(PreorderStats::class)->summary();
        $this->assertSame([0, 0, 1, 0], [$s['awaiting_purchase'], $s['awaiting_arrival'], $s['ready_to_ship'], $s['oldest_days']]);
        $this->assertSame(InvoiceFulfillment::READY, $inv->fresh()->fulfillment_status);
    }

    public function test_mobile_lists_preorders_and_takes_deposits(): void
    {
        $inv = $this->preorder(2, 50);
        $token = \App\Models\ApiToken::class;
        $this->assertTrue(class_exists($token));
        $this->getJson('/api/mobile/preorders')->assertStatus(401); // mobile.auth guards it

        $this->withHeader('Authorization', 'Bearer '.$this->mobileToken())
            ->getJson('/api/mobile/preorders')->assertOk()
            ->assertJsonPath('enabled', true)->assertJsonPath('summary.open_preorders', 1)->assertJsonPath('data.0.fulfillment_status', 'pre_ordered');

        $this->withHeader('Authorization', 'Bearer '.$this->mobileToken())
            ->postJson("/api/mobile/preorders/{$inv->id}/deposit", ['amount' => 100, 'method' => 'cash', 'cash_account_id' => $this->box->id])
            ->assertOk()->assertJsonPath('data.paid', 150)->assertJsonPath('data.due', 50);
        $this->assertEquals(150, $this->box->fresh()->current_balance);

        $this->withHeader('Authorization', 'Bearer '.$this->mobileToken())
            ->postJson("/api/mobile/preorders/{$inv->id}/deposit", ['amount' => 51])->assertStatus(422);
    }

    private function mobileToken(): string
    {
        $plain = 'tok-'.uniqid();
        \App\Models\ApiToken::create(['user_id' => $this->user->id, 'name' => 't', 'token_hash' => hash('sha256', $plain)]);

        return $plain;
    }
}
