<?php

namespace Tests\Feature\Pricing;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\PriceList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerGroupTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $o = []): array
    {
        return array_merge([
            'name' => 'Wholesale', 'price_list_id' => PriceList::default()->id,
            'default_discount_percent' => 5, 'credit_limit' => 10000, 'terms_days' => 15,
        ], $o);
    }

    public function test_crud(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->get('/customer-groups')->assertOk();
        $this->actingAs($u)->post('/customer-groups', $this->payload())->assertRedirect();
        $g = CustomerGroup::firstWhere('name', 'Wholesale');
        $this->assertSame(15, $g->terms_days);
        $this->actingAs($u)->put("/customer-groups/{$g->id}", $this->payload(['name' => 'Retail', 'price_list_id' => null]))->assertRedirect();
        $this->assertSame('Retail', $g->fresh()->name);
        $this->assertNull($g->fresh()->price_list_id);
        $this->actingAs($u)->delete("/customer-groups/{$g->id}")->assertRedirect();
        $this->assertModelMissing($g);
    }

    public function test_validation(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->post('/customer-groups', $this->payload(['name' => '', 'price_list_id' => 9999, 'default_discount_percent' => 101, 'credit_limit' => -1, 'terms_days' => -2]))
            ->assertSessionHasErrors(['name', 'price_list_id', 'default_discount_percent', 'credit_limit', 'terms_days']);
    }

    public function test_cannot_delete_group_with_customers(): void
    {
        $u = User::factory()->create();
        $g = CustomerGroup::create($this->payload());
        Customer::create(['name' => 'A', 'phone' => '1', 'customer_group_id' => $g->id]);
        $this->actingAs($u)->delete("/customer-groups/{$g->id}")->assertSessionHasErrors('group');
        $this->assertModelExists($g);
    }

    public function test_assign_group_on_customer_create_and_update(): void
    {
        $u = User::factory()->create();
        $g = CustomerGroup::create($this->payload());
        $base = ['name' => 'Rahim', 'phone' => '017', 'addresses' => [['address' => 'x']]];
        $this->actingAs($u)->post(route('customers.store'), $base + ['customer_group_id' => $g->id]);
        $c = Customer::firstWhere('phone', '017');
        $this->assertSame($g->id, $c->customer_group_id);
        $this->actingAs($u)->put(route('customers.update', $c), $base + ['customer_group_id' => null]);
        $this->assertNull($c->fresh()->customer_group_id);
        $this->actingAs($u)->post(route('customers.store'), $base + ['customer_group_id' => 999])->assertSessionHasErrors('customer_group_id');
    }

    public function test_customer_pages_expose_group(): void
    {
        $u = User::factory()->create();
        $g = CustomerGroup::create($this->payload());
        $c = Customer::create(['name' => 'A', 'phone' => '1', 'customer_group_id' => $g->id]);
        $this->actingAs($u)->get(route('customers.index'))->assertInertia(fn ($p) => $p->where('customers.data.0.group.name', 'Wholesale'));
        $this->actingAs($u)->get(route('customers.show', $c))->assertInertia(fn ($p) => $p->where('customer.group.name', 'Wholesale'));
        $this->actingAs($u)->get(route('customers.create'))->assertInertia(fn ($p) => $p->has('groups', 1));
        $this->actingAs($u)->get(route('customers.edit', $c))->assertInertia(fn ($p) => $p->has('groups', 1));
    }
}
