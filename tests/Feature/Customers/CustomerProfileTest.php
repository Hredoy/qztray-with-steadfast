<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerGroup;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\User;
use App\Services\Customers\CustomerMerge;
use App\Services\Customers\CustomerStats;
use App\Services\CustomerLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->admin());
    }

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->roles()->attach(Role::where('name', 'super_admin')->firstOrFail());

        return $u;
    }

    private function customer(string $phone = '01711111111', string $name = 'Rina'): Customer
    {
        return Customer::create(['name' => $name, 'phone' => $phone]);
    }

    private function invoice(Customer $c, float $total, array $over = []): Invoice
    {
        $i = Invoice::create(['name' => $c->name, 'total' => (string) $total, 'customer_id' => $c->id]);
        $i->forceFill(['grand_total' => $total] + $over)->save();

        return $i;
    }

    public function test_new_customers_get_a_code_and_default_type(): void
    {
        $a = $this->customer();
        $b = $this->customer('01722222222', 'Bela');

        $this->assertSame(sprintf('CUS-%06d', $a->id), $a->fresh()->code);
        $this->assertNotSame($a->fresh()->code, $b->fresh()->code);
        $this->assertSame('retail', $a->fresh()->type);
    }

    public function test_phone_key_collapses_formats(): void
    {
        $this->assertSame('1712345678', Customer::phoneKey('01712345678'));
        $this->assertSame('1712345678', Customer::phoneKey('+8801712345678'));
        $this->assertSame('1712345678', Customer::phoneKey('017-1234-5678'));
        $this->assertNull(Customer::phoneKey(''));
        $c = $this->customer('+8801712345678');
        $c->update(['phone' => '01800000000']);
        $this->assertSame('1800000000', $c->fresh()->phone_key);
    }

    public function test_create_and_update_save_the_profile_fields(): void
    {
        $this->post(route('customers.store'), ['name' => 'Tuli', 'phone' => '01733333333', 'type' => 'wholesale', 'email' => 't@example.com', 'notes' => 'Pays on Fridays', 'addresses' => [['address' => 'Dhaka']]])->assertSessionHasNoErrors();
        $c = Customer::firstOrFail();
        $this->assertSame(['wholesale', 't@example.com', 'Pays on Fridays'], [$c->type, $c->email, $c->notes]);

        $this->put(route('customers.update', $c), ['name' => 'Tuli', 'phone' => '01733333333', 'type' => 'business', 'addresses' => [['address' => 'Dhaka']]])->assertSessionHasNoErrors();
        $this->assertSame('business', $c->fresh()->type);
        $this->post(route('customers.store'), ['name' => 'X', 'phone' => '017', 'type' => 'vip', 'addresses' => [['address' => 'a']]])->assertSessionHasErrors('type');
    }

    public function test_stats_follow_invoices_and_ignore_cancelled_returned_and_unrecognised_preorders(): void
    {
        $c = $this->customer();
        $a = $this->invoice($c, 100, ['fulfillment_status' => 'delivered']);
        $this->travel(1)->days();
        $b = $this->invoice($c, 250, ['fulfillment_status' => 'confirmed']);
        $this->invoice($c, 999, ['fulfillment_status' => 'cancelled']);
        $this->invoice($c, 888, ['fulfillment_status' => 'returned']);
        $pre = $this->invoice($c, 500, ['sale_type' => 'preorder', 'fulfillment_status' => 'pre_ordered']);

        $c->refresh();
        $this->assertSame(3, $c->orders_count);                    // a, b and the open pre-order
        $this->assertEquals(350, $c->total_spent);                 // the pre-order is not spend until delivered
        $this->assertTrue($c->first_order_at->lt($c->last_order_at));

        $pre->forceFill(['fulfillment_status' => 'delivered'])->save();
        $this->assertEquals(850, $c->fresh()->total_spent);
        $b->delete();
        $this->assertEquals([2, 600], [$c->fresh()->orders_count, (float) $c->fresh()->total_spent]);
        unset($a);
    }

    public function test_reassigning_an_invoice_updates_both_customers(): void
    {
        $a = $this->customer();
        $b = $this->customer('01722222222', 'Bela');
        $inv = $this->invoice($a, 100);
        $this->assertSame(1, $a->fresh()->orders_count);

        $inv->forceFill(['customer_id' => $b->id])->save();

        $this->assertSame([0, 1], [$a->fresh()->orders_count, $b->fresh()->orders_count]);
    }

    public function test_duplicates_are_found_across_phone_formats(): void
    {
        $this->customer('01712345678', 'A');
        $this->customer('+8801712345678', 'B');
        $this->customer('01999999999', 'C');

        $groups = app(CustomerMerge::class)->duplicates();

        $this->assertCount(1, $groups);
        $this->assertSame(['A', 'B'], $groups[0]->pluck('name')->sort()->values()->all());
        $this->get(route('customers.duplicates'))->assertInertia(fn (Assert $p) => $p->component('customers/Duplicates')->has('groups', 1)->has('groups.0', 2));
        $this->get(route('customers.index'))->assertInertia(fn (Assert $p) => $p->where('duplicateGroups', 1));
    }

    public function test_merge_moves_everything_and_deletes_the_duplicate(): void
    {
        $group = CustomerGroup::create(['name' => 'VIP']);
        $keep = $this->customer('01712345678', 'Keep');
        $drop = $this->customer('+8801712345678', 'Drop');
        $drop->update(['customer_group_id' => $group->id, 'email' => 'd@x.com', 'notes' => 'old note']);
        \Illuminate\Support\Facades\DB::table('customers')->where('id', $drop->id)->update(['credit_balance' => 30]);
        \Illuminate\Support\Facades\DB::table('customers')->where('id', $keep->id)->update(['credit_balance' => 10]);
        CustomerAddress::create(['customer_id' => $keep->id, 'address' => 'House 1, Dhaka']);
        CustomerAddress::create(['customer_id' => $drop->id, 'address' => ' house 1, dhaka ']);
        CustomerAddress::create(['customer_id' => $drop->id, 'address' => 'Office, Chattogram']);
        $i1 = $this->invoice($keep, 100);
        $i2 = $this->invoice($drop, 200);
        $ledger = app(CustomerLedgerService::class);
        $ledger->post($keep, 'sale', 100, 0, 'invoice', $i1->id);
        $ledger->post($drop, 'sale', 200, 0, 'invoice', $i2->id);
        $dropCode = $drop->fresh()->code;

        $merged = app(CustomerMerge::class)->merge($keep, $drop);

        $this->assertNull(Customer::find($drop->id));
        $this->assertSame($keep->id, $i2->fresh()->customer_id);
        $this->assertEquals(40, $merged->credit_balance);
        $this->assertSame([$group->id, 'd@x.com'], [$merged->customer_group_id, $merged->email]);
        $this->assertStringContainsString("[merged from {$dropCode}] old note", $merged->notes);
        $this->assertEqualsCanonicalizing(['House 1, Dhaka', 'Office, Chattogram'], $merged->addresses()->pluck('address')->all());
        $this->assertSame([2, 300.0], [$merged->orders_count, (float) $merged->total_spent]);
        $this->assertEquals(300, $ledger->balance($merged));
        $this->assertEquals([100.0, 300.0], $merged->ledger()->orderBy('id')->pluck('balance_after')->map(fn ($x) => (float) $x)->all());
        $this->assertCount(0, app(CustomerMerge::class)->duplicates());
    }

    public function test_merge_endpoint_validates_and_redirects(): void
    {
        $a = $this->customer('01712345678', 'A');
        $b = $this->customer('01712345678', 'B');

        $this->post(route('customers.merge'), ['keep_id' => $a->id, 'drop_id' => $a->id])->assertSessionHasErrors('drop_id');
        $this->post(route('customers.merge'), ['keep_id' => $a->id, 'drop_id' => $b->id])->assertRedirect(route('customers.duplicates'));
        $this->assertSame(1, Customer::count());
    }

    public function test_backfill_command_assigns_codes_keys_and_rebuilds_stats(): void
    {
        $c = $this->customer('01712345678');
        $this->invoice($c, 120);
        \Illuminate\Support\Facades\DB::table('customers')->where('id', $c->id)->update(['code' => null, 'phone_key' => null, 'orders_count' => 0, 'total_spent' => 0]);

        $this->artisan('erp:backfill-customers', ['--dry-run' => true])->assertExitCode(0);
        $this->assertNull($c->fresh()->code);

        $this->artisan('erp:backfill-customers', ['--apply' => true])->assertExitCode(0);
        $c->refresh();
        $this->assertSame([sprintf('CUS-%06d', $c->id), '1712345678', 1, 120.0], [$c->code, $c->phone_key, $c->orders_count, (float) $c->total_spent]);
        $this->artisan('erp:backfill-customers')->assertExitCode(2); // needs exactly one mode
    }

    public function test_stats_service_is_safe_for_null(): void
    {
        app(CustomerStats::class)->refresh(null);
        $this->assertTrue(true);
    }
}
