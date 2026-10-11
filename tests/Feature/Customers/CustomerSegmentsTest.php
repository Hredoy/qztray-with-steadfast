<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\User;
use App\Services\Customers\CustomerSegments;
use App\Services\Customers\DueReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerSegmentsTest extends TestCase
{
    use RefreshDatabase;

    private function user(?string $role = null): User
    {
        $u = User::factory()->create();
        $role && $u->roles()->attach(Role::where('name', $role)->firstOrFail());

        return $u;
    }

    private function customer(string $name, int $orders, ?int $lastDaysAgo, ?int $firstDaysAgo = null, string $type = 'retail'): Customer
    {
        $c = Customer::create(['name' => $name, 'phone' => '0171'.random_int(1000000, 9999999), 'type' => $type]);
        DB::table('customers')->where('id', $c->id)->update([
            'orders_count' => $orders, 'total_spent' => $orders * 100,
            'last_order_at' => $lastDaysAgo === null ? null : now()->subDays($lastDaysAgo),
            'first_order_at' => $firstDaysAgo !== null ? now()->subDays($firstDaysAgo) : ($lastDaysAgo === null ? null : now()->subDays($lastDaysAgo)),
        ]);

        return $c->fresh();
    }

    public function test_sql_scopes_agree_with_the_per_customer_rule_on_boundaries(): void
    {
        $now = now();
        $cases = [
            [0, null, null], [1, 5, 5], [1, 29, 29], [1, 31, 31], [1, 90, 90], [2, 30, 200], [2, 119, 300], [2, 121, 300], [2, 364, 500], [2, 366, 500],
            [3, 119, 400], [3, 121, 400], [5, 59, 400], [5, 61, 400], [6, 10, 800], [9, 400, 900], [4, 200, 600], [1, 366, 366],
        ];
        foreach ($cases as $i => [$orders, $last, $first]) {
            $this->customer("C$i", $orders, $last, $first);
        }
        $svc = new CustomerSegments;

        $expected = Customer::all()->groupBy(fn ($c) => $svc->for($c, $now))->map->count()->all();
        $this->assertGreaterThanOrEqual(6, count($expected));   // the cases exercise (almost) every segment
        foreach (CustomerSegments::ALL as $seg) {
            $ids = $svc->scope(Customer::query(), $seg, $now)->pluck('id')->sort()->values()->all();
            $want = Customer::all()->filter(fn ($c) => $svc->for($c, $now) === $seg)->pluck('id')->sort()->values()->all();
            $this->assertSame($want, $ids, "segment $seg");
        }
        $this->assertSame(count($cases), array_sum($svc->counts($now)));   // every customer lands in exactly one segment
    }

    public function test_page_filters_and_counts(): void
    {
        $this->customer('Champ', 6, 10, 400);
        $this->customer('Gone', 3, 500, 600);
        $this->customer('Biz', 2, 20, 100, 'business');
        $this->actingAs($this->user());

        $this->get(route('customers.segments'))->assertInertia(fn (Assert $p) => $p->component('customers/Segments')->has('rows.data', 3)->where('counts.champion', 1)->where('counts.lost', 1));
        $this->get(route('customers.segments', ['segment' => 'lost']))->assertInertia(fn (Assert $p) => $p->has('rows.data', 1)->where('rows.data.0.name', 'Gone')->where('rows.data.0.segment', 'lost'));
        $this->get(route('customers.segments', ['type' => 'business']))->assertInertia(fn (Assert $p) => $p->has('rows.data', 1)->where('rows.data.0.name', 'Biz'));
        $this->get(route('customers.segments', ['inactive_days' => 100]))->assertInertia(fn (Assert $p) => $p->has('rows.data', 1)->where('rows.data.0.name', 'Gone'));
        $this->get(route('customers.segments', ['min_spent' => 500]))->assertInertia(fn (Assert $p) => $p->has('rows.data', 1)->where('rows.data.0.name', 'Champ'));
        $this->get(route('customers.segments', ['segment' => 'bogus']))->assertSessionHasErrors('segment');
    }

    public function test_owing_filter_and_due_column(): void
    {
        $owes = $this->customer('Owes', 1, 3);
        $this->customer('Square', 1, 3);
        $inv = Invoice::create(['name' => 'Owes', 'total' => '300', 'customer_id' => $owes->id]);
        $inv->forceFill(['grand_total' => 300, 'due_amount' => 300, 'stock_state' => 'none', 'fulfillment_status' => 'confirmed'])->save();
        $cancelled = Invoice::create(['name' => 'Owes', 'total' => '900', 'customer_id' => $owes->id]);
        $cancelled->forceFill(['grand_total' => 900, 'due_amount' => 900, 'stock_state' => 'none', 'fulfillment_status' => 'cancelled'])->save();
        $this->actingAs($this->user());

        $this->get(route('customers.segments', ['owing' => 1]))->assertInertia(fn (Assert $p) => $p->has('rows.data', 1)->where('rows.data.0.name', 'Owes')->where('rows.data.0.due', 300));
    }

    public function test_reminder_records_and_returns_a_whatsapp_link_using_the_template(): void
    {
        $c = Customer::create(['name' => 'Rina', 'phone' => '01712345678']);
        foreach ([['A1', 200], ['A2', 150]] as [$no, $due]) {
            $i = Invoice::create(['name' => 'Rina', 'total' => (string) $due, 'customer_id' => $c->id, 'invoice_id' => $no]);
            $i->forceFill(['grand_total' => $due, 'due_amount' => $due, 'stock_state' => 'none', 'fulfillment_status' => 'confirmed'])->save();
        }
        DueReminders::saveTemplate('Hi {name}: ৳{due} due ({invoices})');
        $this->actingAs($this->user('super_admin'));

        $r = $this->postJson(route('receivables.remind', $c))->assertOk()->json();

        $this->assertSame('Hi Rina: ৳350.00 due (A1, A2)', $r['message']);
        $this->assertStringStartsWith('https://wa.me/8801712345678?text=', $r['link']);
        $this->assertSame($r['message'], rawurldecode(substr($r['link'], strlen('https://wa.me/8801712345678?text='))));
        $this->assertDatabaseHas('customer_reminders', ['customer_id' => $c->id, 'amount_due' => 350]);
        $this->get(route('receivables.index'))->assertInertia(fn (Assert $p) => $p->where('rows.0.last_reminded', fn ($v) => $v !== null)->where('template', 'Hi {name}: ৳{due} due ({invoices})'));
    }

    public function test_reminder_refused_when_nothing_is_due_and_template_is_validated(): void
    {
        $c = Customer::create(['name' => 'Square', 'phone' => '01712345678']);
        $this->actingAs($this->user('super_admin'));

        $this->postJson(route('receivables.remind', $c))->assertStatus(422);
        $this->assertDatabaseCount('customer_reminders', 0);
        $this->post(route('receivables.template'), ['template' => ''])->assertSessionHasErrors('template');
        $this->post(route('receivables.template'), ['template' => 'Pay up {name}'])->assertSessionHasNoErrors();
        $this->assertSame('Pay up {name}', DueReminders::template());
    }

    public function test_merge_and_point_adjustment_need_permission(): void
    {
        $a = Customer::create(['name' => 'A', 'phone' => '01712345678']);
        $b = Customer::create(['name' => 'B', 'phone' => '01712345678']);

        $this->actingAs($this->user()); // a user with no role
        $this->post(route('customers.merge'), ['keep_id' => $a->id, 'drop_id' => $b->id])->assertForbidden();
        $this->post(route('loyalty.adjust', $a), ['points' => 5, 'note' => 'x'])->assertForbidden();
        $this->assertSame(2, Customer::count());
        $this->get(route('customers.index'))->assertInertia(fn (Assert $p) => $p->where('duplicateGroups', 0)); // banner hidden too

        $this->actingAs($this->user('customer_manager'));
        $this->post(route('customers.merge'), ['keep_id' => $a->id, 'drop_id' => $b->id])->assertRedirect();
        $this->assertSame(1, Customer::count());
        $this->post(route('loyalty.adjust', $a), ['points' => 5, 'note' => 'x'])->assertSessionHasNoErrors();

        $this->actingAs($this->user('super_admin'));
        $this->get(route('customers.show', $a))->assertInertia(fn (Assert $p) => $p->where('can.adjustLoyalty', true));
    }
}
