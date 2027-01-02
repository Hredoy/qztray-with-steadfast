<?php

namespace Tests\Feature\Hr;

use App\Models\Designation;
use App\Models\EmployeeSalary;
use App\Models\Invoice;
use App\Models\Payslip;
use App\Models\Role;
use App\Models\SalaryAdjustment;
use App\Models\User;
use App\Services\Hr\Payroll;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use RefreshDatabase;

    private const MONTH = '2026-12';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-02 12:00:00');
    }

    private function staff(string $designation, array $extra = []): User
    {
        $u = User::factory()->create($extra + ['created_at' => '2026-11-01 00:00:00']);
        $u->forceFill(['designation_id' => Designation::firstOrCreate(['name' => $designation])->id])->save();

        return $u;
    }

    private function admin(): User
    {
        $u = User::factory()->create(['name' => 'Boss', 'created_at' => '2026-11-01 00:00:00']);
        $u->roles()->attach(Role::where('name', 'super_admin')->firstOrFail());

        return $u;
    }

    private function invoice(array $force = []): Invoice
    {
        static $n = 0;
        $i = Invoice::create(['invoice_id' => 'INV-'.++$n, 'name' => 'Rahim', 'phone' => '017', 'address' => 'Dhaka', 'delivery_type' => 2, 'cod' => 0, 'total' => '100']);
        $i->forceFill($force)->saveQuietly();

        return $i;
    }

    private function event(Invoice $i, string $type, ?User $u, string $at = '2026-12-10 10:00:00'): void
    {
        $i->events()->create(['type' => $type, 'user_id' => $u?->id, 'created_at' => $at]);
    }

    public function test_month_follows_bangladesh_time_and_courier_moves_pay_nobody(): void
    {
        $u = $this->staff('Packaging Staff');
        $this->event($this->invoice(), Payroll::PACKAGING, $u, '2026-11-30 19:00:00'); // 1 Dec, 01:00 Dhaka
        $this->event($this->invoice(), Payroll::PACKAGING, $u, '2026-12-31 19:00:00'); // already January

        $auto = $this->invoice(['fulfillment_status' => 'confirmed']);
        $this->actingAs($u);
        $auto->update(['delivery_status' => 'delivered']);

        $this->assertSame(1, app(Payroll::class)->work(self::MONTH)->count());
        $this->assertDatabaseHas('invoice_events', ['invoice_id' => $auto->id, 'type' => Payroll::PACKAGING, 'user_id' => null]);
    }

    public function test_deductions_cannot_finalise_below_zero(): void
    {
        $u = $this->staff('Packaging Staff');
        SalaryAdjustment::create(['user_id' => $u->id, 'month' => self::MONTH, 'type' => 'deduction', 'amount' => 50, 'note' => 'advance']);
        $this->actingAs($this->admin())->post('/hr/payroll/generate', ['month' => self::MONTH])->assertSessionHasErrors('month');
        $this->assertSame(0, Payslip::count());
    }

    public function test_defaults_are_seeded_and_tisha_is_on_payroll(): void
    {
        $tisha = $this->staff('Data Entry Engineer', ['name' => 'TISHA']);
        $row = app(Payroll::class)->sheet(self::MONTH)->firstWhere('user_id', $tisha->id);

        $this->assertSame([0.0, 20.0, 20.0, 0.0], [$row['base'], $row['entry_rate'], $row['packaging_rate'], $row['net']]);
        $this->assertSame(12000.0, (float) \App\Models\SalaryTemplate::where('designation_id', Designation::where('name', 'Moderator')->value('id'))->value('base'));
    }

    public function test_pay_counts_each_invoice_once_and_skips_cancelled(): void
    {
        $u = $this->staff('Moderator');
        $other = $this->staff('Packaging Staff');

        $a = $this->invoice(['fulfillment_status' => 'shipped']);
        $this->event($a, Payroll::ENTRY, $u);
        $this->event($a, Payroll::PACKAGING, $u);
        $this->event($a, Payroll::PACKAGING, $u, '2026-12-11 10:00:00'); // restarted: no second pay
        $this->event($a, Payroll::PACKAGING, $other, '2026-12-12 10:00:00'); // first packer keeps it
        $this->event($a, 'fulfillment.ship', $u);

        $returned = $this->invoice(['fulfillment_status' => 'returned']);
        $this->event($returned, Payroll::ENTRY, $u);

        foreach ([['fulfillment_status' => 'cancelled'], ['delivery_status' => 'cancelled']] as $state) {
            $c = $this->invoice($state);
            $this->event($c, Payroll::ENTRY, $u);
            $this->event($c, Payroll::PACKAGING, $u);
        }
        $this->event($this->invoice(), Payroll::ENTRY, null);
        $this->event($this->invoice(), Payroll::ENTRY, $u, '2026-11-30 17:59:59');
        $this->event($this->invoice(), Payroll::ENTRY, $u, '2026-12-31 18:00:00');

        EmployeeSalary::create(['user_id' => $u->id, 'packaging_rate' => 5]);
        SalaryAdjustment::create(['user_id' => $u->id, 'month' => self::MONTH, 'type' => 'bonus', 'amount' => 500, 'note' => 'Eid']);
        SalaryAdjustment::create(['user_id' => $u->id, 'month' => self::MONTH, 'type' => 'deduction', 'amount' => 100.50, 'note' => 'Advance']);

        $row = app(Payroll::class)->sheet(self::MONTH)->firstWhere('user_id', $u->id);
        $this->assertSame([2, 1], [$row['entries'], $row['packagings']]);
        $this->assertSame(12000 + 2 * 20 + 5 + 500 - 100.50, $row['net']);
        $this->assertSame(0, app(Payroll::class)->sheet(self::MONTH)->firstWhere('user_id', $other->id)['packagings']);
    }

    public function test_off_payroll_is_excluded_but_still_in_the_report(): void
    {
        $this->actingAs($this->admin());
        $u = $this->staff('Moderator', ['name' => '=HYPERLINK("x")']);
        $this->event($this->invoice(), Payroll::ENTRY, $u);
        $this->put(route('hr.employees.update', $u), ['on_payroll' => false])->assertSessionHasNoErrors();

        $this->assertNull(app(Payroll::class)->sheet(self::MONTH)->firstWhere('user_id', $u->id));
        $this->get(route('hr.report', ['month' => self::MONTH]))->assertInertia(fn (Assert $p) => $p->component('hr/Report')
            ->has('rows', 1)->where('rows.0.entries', 1)->where('rows.0.on_payroll', false));
        $csv = $this->get(route('hr.report.export', ['month' => self::MONTH]))->assertOk()->getContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('INV-', $this->get(route('hr.report.export', ['month' => self::MONTH, 'detail' => 1]))->getContent());
    }

    public function test_finalise_freezes_and_paid_cannot_be_reopened(): void
    {
        $this->actingAs($this->admin());
        $u = $this->staff('Moderator');
        $this->event($this->invoice(), Payroll::ENTRY, $u);
        $this->get(route('hr.payroll', ['month' => self::MONTH]))->assertOk();
        $this->get(route('hr.employees'))->assertOk();

        $this->post(route('hr.payroll.generate'), ['month' => '2027-01'])->assertSessionHasErrors('month');
        $this->post(route('hr.payroll.generate'), ['month' => self::MONTH])->assertSessionHasNoErrors();
        $this->post(route('hr.payroll.generate'), ['month' => self::MONTH])->assertSessionHasErrors('month');
        $slip = Payslip::where('user_id', $u->id)->sole();
        $this->assertSame(12020.0, (float) $slip->net);

        // Later work, rate changes and new bonuses leave a finalised payslip alone.
        $this->event($this->invoice(), Payroll::ENTRY, $u);
        $this->put(route('hr.templates.update', $u->designation_id), ['base' => 1, 'entry_rate' => 1, 'packaging_rate' => 1]);
        $bonus = ['user_id' => $u->id, 'month' => self::MONTH, 'type' => 'bonus', 'amount' => 10, 'note' => 'x'];
        $this->post(route('hr.adjustments.store'), $bonus)->assertSessionHasErrors('month');
        $this->assertSame(12020.0, app(Payroll::class)->sheet(self::MONTH)->firstWhere('user_id', $u->id)['net']);

        $this->delete(route('hr.payslips.reopen', $slip))->assertSessionHas('success');
        $this->post(route('hr.adjustments.store'), $bonus)->assertSessionHasNoErrors();
        $this->post(route('hr.payroll.generate'), ['month' => self::MONTH])->assertSessionHasNoErrors();
        $slip = Payslip::where('user_id', $u->id)->sole();
        $this->assertSame(13.0, (float) $slip->net); // base 1 + 2 entries x 1 + bonus 10

        $this->post(route('hr.payslips.pay', $slip), ['paid_at' => '2027-01-02', 'paid_method' => 'bkash'])->assertSessionHas('success');
        $this->delete(route('hr.payslips.reopen', $slip))->assertSessionHas('error');
        $this->post(route('hr.payslips.pay', $slip), ['paid_at' => '2027-01-01', 'paid_method' => 'cash'])->assertSessionHas('error');
        $this->assertSame(['paid', 'bkash'], [$slip->fresh()->status, $slip->fresh()->paid_method]);
        $this->get(route('salary.payslip', $slip))->assertOk()->assertSee('bkash');
    }

    public function test_staff_see_only_their_own_salary(): void
    {
        $me = $this->staff('Moderator', ['name' => 'Me Person']);
        $other = $this->staff('Manager', ['name' => 'Other Person']);
        app(Payroll::class)->generate(self::MONTH, null);
        $mine = Payslip::where('user_id', $me->id)->sole();
        $theirs = Payslip::where('user_id', $other->id)->sole();
        $this->actingAs($me);

        $this->get(route('salary.mine', ['user_id' => $other->id]))->assertOk()->assertInertia(fn (Assert $p) => $p->component('hr/MySalary')
            ->where('current.user_id', $me->id)->has('payslips', 1)->where('payslips.0.user_id', $me->id));
        $this->get(route('salary.payslip', $mine))->assertOk()->assertSee('Me Person');
        $this->get(route('salary.payslip', $theirs))->assertNotFound();

        foreach (['hr.payroll', 'hr.employees', 'hr.report', 'hr.report.export'] as $name) {
            $this->get(route($name))->assertForbidden();
        }
        $this->post(route('hr.payroll.generate'), ['month' => self::MONTH])->assertForbidden();
        $this->post(route('hr.payslips.pay', $theirs))->assertForbidden();
        $this->delete(route('hr.payslips.reopen', $theirs))->assertForbidden();
        $this->post(route('hr.adjustments.store'), [])->assertForbidden();
        $this->put(route('hr.employees.update', $me), ['on_payroll' => true, 'base' => 999999])->assertForbidden();
        $this->put(route('hr.templates.update', $me->designation_id), [])->assertForbidden();
    }

    public function test_mobile_api_returns_only_the_callers_salary(): void
    {
        $this->getJson('/api/mobile/my-salary')->assertUnauthorized();

        $me = $this->staff('Moderator', ['name' => 'Me', 'password' => 'secret-pass']);
        $this->staff('Manager');
        $token = $this->postJson('/api/mobile/auth/login', ['email' => $me->email, 'password' => 'secret-pass'])->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/mobile/my-salary?user_id=999')->assertOk()
            ->assertJsonPath('data.current.user_id', $me->id)->assertJsonPath('data.current.base', 12000)->assertJsonCount(0, 'data.payslips');
    }

    public function test_legacy_sale_entry_is_credited(): void
    {
        $u = $this->admin();
        $this->actingAs($u)->post(route('invoices.store'), ['name' => 'Rahim', 'phone' => '01711111111', 'address' => 'Dhaka', 'delivery_type' => 2, 'total' => '100', 'cod' => 100])->assertSessionHasNoErrors();

        $this->assertSame(1, app(Payroll::class)->work(now()->format('Y-m'), $u->id)->count());
    }
}
