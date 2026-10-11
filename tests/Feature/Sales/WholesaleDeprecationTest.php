<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WholesaleDeprecationTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_changes_nothing_and_flag_blocks_writes_only(): void
    {
        $this->assertFalse(config('features.sales.wholesale_deprecated'));
        $this->actingAs(User::factory()->create());

        $o = \App\Models\WholesaleOrder::create(['order_number' => 'W1', 'product_name' => 'p', 'quantity' => 1, 'unit_price' => 1, 'total' => 1, 'customer_name' => 'c', 'customer_phone' => '1', 'customer_address' => 'x', 'status' => 'new']);
        $this->put("/wholesale-orders/{$o->id}", ['status' => 'shipped'])->assertRedirect();
        $this->assertSame('shipped', $o->fresh()->status);

        config(['features.sales.wholesale_deprecated' => true]);
        $this->put("/wholesale-orders/{$o->id}", ['status' => 'done'])->assertStatus(410);
        $this->assertSame('shipped', $o->fresh()->status);
        $this->post('/customer-dashboard/orders', [])->assertStatus(410);
        $this->get('/wholesale-products')->assertOk(); // still readable
    }

    public function test_order_notes_redirect_to_quotations_under_the_quotations_flag(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/order-notes')->assertOk();
        config(['features.sales.quotations' => true]);
        $this->get('/order-notes')->assertRedirect('/sale-quotations');
    }
}
