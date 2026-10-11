<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Customers\CustomerSegments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerPageTest extends TestCase
{
    use RefreshDatabase;

    private function customer(int $orders, ?int $lastDaysAgo, ?int $firstDaysAgo = null): Customer
    {
        $c = new Customer(['name' => 'C', 'phone' => '0171'.random_int(1000000, 9999999)]);
        $c->orders_count = $orders;
        $c->last_order_at = $lastDaysAgo === null ? null : now()->subDays($lastDaysAgo);
        $c->first_order_at = $firstDaysAgo === null ? $c->last_order_at : now()->subDays($firstDaysAgo);

        return $c;
    }

    public function test_rfm_segments(): void
    {
        $s = new CustomerSegments;
        $this->assertSame('none', $s->for($this->customer(0, null)));
        $this->assertSame('new', $s->for($this->customer(1, 5)));
        $this->assertSame('regular', $s->for($this->customer(1, 90)));         // one old order is not "new"
        $this->assertSame('champion', $s->for($this->customer(6, 10, 400)));
        $this->assertSame('loyal', $s->for($this->customer(3, 100, 400)));
        $this->assertSame('loyal', $s->for($this->customer(6, 100, 400)));      // many orders but not recent enough for champion
        $this->assertSame('at_risk', $s->for($this->customer(4, 200, 500)));
        $this->assertSame('regular', $s->for($this->customer(2, 90, 200)));
        $this->assertSame('lost', $s->for($this->customer(9, 400, 800)));
    }

    public function test_show_page_exposes_orders_ledger_returns_and_segment(): void
    {
        $this->actingAs(User::factory()->create());
        $c = Customer::create(['name' => 'Rina', 'phone' => '01711111111']);
        $inv = Invoice::create(['name' => 'Rina', 'total' => '100', 'customer_id' => $c->id]);
        $inv->forceFill(['grand_total' => 100, 'due_amount' => 100, 'fulfillment_status' => 'confirmed'])->save();
        app(\App\Services\CustomerLedgerService::class)->postSale($inv->fresh());

        $this->get(route('customers.show', $c))->assertInertia(fn (Assert $p) => $p->component('customers/Show')
            ->where('segment', 'new')
            ->has('orders', 1)->where('orders.0.invoice_id', $inv->fresh()->invoice_id)
            ->has('ledger', 1)->where('ledger.0.type', 'sale')
            ->has('returns', 0)
            ->where('customer.orders_count', 1)->where('customer.code', sprintf('CUS-%06d', $c->id)));
    }
}
