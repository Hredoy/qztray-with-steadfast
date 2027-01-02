<?php

namespace App\Services\Hr;

use App\Models\EmployeeSalary;
use App\Models\InvoiceEvent;
use App\Models\Payslip;
use App\Models\SalaryAdjustment;
use App\Models\SalaryTemplate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Salary = monthly base + order entries x rate + packagings x rate + bonuses - deductions.
 * Work comes from invoice_events, so nothing is counted that the audit trail does not show.
 */
class Payroll
{
    public const ENTRY = 'created';

    public const PACKAGING = 'fulfillment.startFulfilling';

    /** The shop's clock: records are stored in UTC, but a working day and month are Bangladesh's. */
    public const TZ = 'Asia/Dhaka';

    /** Bangladesh month boundaries, expressed in UTC for the queries. */
    public static function range(string $month): array
    {
        $start = CarbonImmutable::parse($month.'-01', self::TZ)->startOfMonth();

        return [$start->utc(), $start->endOfMonth()->utc()];
    }

    /**
     * Paid work of a month: one row per invoice and activity. Only the first event with a user counts
     * (a repeat never pays twice, even in a later month). Cancelled invoices pay nothing; returned ones still do.
     */
    public function work(string $month, ?int $userId = null): Collection
    {
        $first = InvoiceEvent::query()->selectRaw('MIN(id) as id')
            ->whereIn('type', [self::ENTRY, self::PACKAGING])->whereNotNull('user_id')->groupBy('invoice_id', 'type');

        return DB::table('invoice_events as e')
            ->joinSub($first, 'f', 'f.id', '=', 'e.id')
            ->join('invoices as i', 'i.id', '=', 'e.invoice_id')
            ->whereBetween('e.created_at', self::range($month))
            ->when($userId, fn ($q) => $q->where('e.user_id', $userId))
            ->where(fn ($q) => $q->whereNull('i.fulfillment_status')->orWhereNotIn('i.fulfillment_status', ['cancelled', 'canceled']))
            ->where(fn ($q) => $q->whereNull('i.delivery_status')->orWhere('i.delivery_status', 'not like', '%cancel%'))
            ->orderBy('e.id')
            ->get(['e.user_id', 'e.type', 'e.created_at', 'i.id as invoice_pk', 'i.invoice_id']);
    }

    /** What an employee is paid on: own override, else the designation template. */
    public function terms(User $user, Collection $templates, ?EmployeeSalary $own): array
    {
        $template = $templates->get($user->designation_id);

        return [
            'on_payroll' => $own?->on_payroll !== null ? (bool) $own->on_payroll : $template !== null,
            'has_template' => $template !== null,
            'base' => (float) ($own?->base ?? $template?->base ?? 0),
            'entry_rate' => (float) ($own?->entry_rate ?? $template?->entry_rate ?? 0),
            'packaging_rate' => (float) ($own?->packaging_rate ?? $template?->packaging_rate ?? 0),
        ];
    }

    /** Every staff user with their effective terms and any override. */
    public function employees(?int $userId = null): Collection
    {
        $templates = SalaryTemplate::all()->keyBy('designation_id');
        $own = EmployeeSalary::all()->keyBy('user_id');

        return User::query()->leftJoin('designations as d', 'd.id', '=', 'users.designation_id')
            ->when($userId, fn ($q) => $q->where('users.id', $userId))
            ->orderBy('users.name')->get(['users.id', 'users.name', 'users.designation_id', 'users.created_at', 'd.name as designation'])
            ->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'designation' => $u->designation, 'created_at' => $u->created_at,
                'override' => $own->has($u->id) ? $own[$u->id]->only('base', 'entry_rate', 'packaging_rate') : null,
            ] + $this->terms($u, $templates, $own->get($u->id)));
    }

    /**
     * The payroll of a month: frozen payslips as they are, everyone else on payroll computed live.
     */
    public function sheet(string $month, ?int $userId = null): Collection
    {
        $slips = Payslip::where('month', $month)->when($userId, fn ($q) => $q->where('user_id', $userId))->get();
        [, $end] = self::range($month);
        $work = $this->work($month, $userId)->groupBy('user_id');
        $adjustments = SalaryAdjustment::where('month', $month)->when($userId, fn ($q) => $q->where('user_id', $userId))->orderBy('id')->get()->groupBy('user_id');

        $drafts = $this->employees($userId)
            ->filter(fn ($e) => $e['on_payroll'] && ! $slips->contains('user_id', $e['id']) && (! $e['created_at'] || $e['created_at'] <= $end))
            ->map(function (array $e) use ($work, $adjustments) {
                $mine = $work->get($e['id'], collect());
                $adj = $adjustments->get($e['id'], collect());
                $row = [
                    'user_id' => $e['id'], 'employee_name' => $e['name'], 'designation' => $e['designation'],
                    'base' => $e['base'], 'entry_rate' => $e['entry_rate'], 'packaging_rate' => $e['packaging_rate'],
                    'entries' => $mine->where('type', self::ENTRY)->count(),
                    'packagings' => $mine->where('type', self::PACKAGING)->count(),
                    'bonus' => round((float) $adj->where('type', 'bonus')->sum('amount'), 2),
                    'deduction' => round((float) $adj->where('type', 'deduction')->sum('amount'), 2),
                    'adjustments' => $adj->map(fn ($a) => ['id' => $a->id, 'type' => $a->type, 'amount' => (float) $a->amount, 'note' => $a->note])->values()->all(),
                ];
                $row['net'] = round($row['base'] + $row['entries'] * $row['entry_rate'] + $row['packagings'] * $row['packaging_rate'] + $row['bonus'] - $row['deduction'], 2);

                return $row + ['status' => 'draft', 'payslip_id' => null, 'paid_at' => null, 'paid_method' => null];
            });

        return $slips->map(fn (Payslip $p) => $this->slipRow($p))->concat($drafts)->sortBy('employee_name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    public function slipRow(Payslip $p): array
    {
        $money = fn ($v) => (float) $v;

        return [
            'user_id' => $p->user_id, 'employee_name' => $p->employee_name, 'designation' => $p->designation, 'month' => $p->month,
            'base' => $money($p->base), 'entry_rate' => $money($p->entry_rate), 'packaging_rate' => $money($p->packaging_rate),
            'entries' => (int) $p->entries, 'packagings' => (int) $p->packagings,
            'bonus' => $money($p->bonus), 'deduction' => $money($p->deduction), 'net' => $money($p->net),
            'adjustments' => $p->adjustments ?? [],
            'status' => $p->status, 'payslip_id' => $p->id, 'paid_at' => $p->paid_at?->toDateString(), 'paid_method' => $p->paid_method,
        ];
    }

    /** Freezes every draft row of a finished month. Returns how many payslips were made. */
    public function generate(string $month, ?int $by): int
    {
        if (self::range($month)[1]->isFuture()) {
            throw ValidationException::withMessages(['month' => 'A month can be finalised once it has ended; work is still being added to this one.']);
        }

        return DB::transaction(function () use ($month, $by) {
            User::query()->lockForUpdate()->get(['id']); // one generation or adjustment at a time
            $drafts = $this->sheet($month)->where('status', 'draft');
            if ($drafts->isEmpty()) {
                throw ValidationException::withMessages(['month' => 'There is nothing left to finalise for this month.']);
            }
            if ($short = $drafts->first(fn ($row) => $row['net'] < 0)) {
                throw ValidationException::withMessages(['month' => "{$short['employee_name']}'s deductions are more than the pay. Reduce the deduction before finalising."]);
            }
            foreach ($drafts as $row) {
                Payslip::create(\Illuminate\Support\Arr::except($row, ['status', 'payslip_id', 'paid_at', 'paid_method']) + ['month' => $month, 'generated_by' => $by]);
            }

            return $drafts->count();
        });
    }

    /** Bonuses and deductions close once the employee's payslip for that month exists. */
    public function assertOpen(int $userId, string $month): void
    {
        User::query()->whereKey($userId)->lockForUpdate()->first(['id']);
        if (Payslip::where(['user_id' => $userId, 'month' => $month])->exists()) {
            throw ValidationException::withMessages(['month' => 'This month is already finalised. Reopen the payslip first.']);
        }
    }

    /** What a person may see about themselves. */
    public function own(User $user): array
    {
        $month = now(self::TZ)->format('Y-m');
        $work = $this->work($month, $user->id);

        return [
            'month' => $month,
            'entries' => $work->where('type', self::ENTRY)->count(),
            'packagings' => $work->where('type', self::PACKAGING)->count(),
            'current' => $this->sheet($month, $user->id)->first(), // null: not on payroll
            'payslips' => Payslip::where('user_id', $user->id)->orderByDesc('month')->limit(36)->get()->map(fn (Payslip $p) => $this->slipRow($p))->all(),
        ];
    }
}
