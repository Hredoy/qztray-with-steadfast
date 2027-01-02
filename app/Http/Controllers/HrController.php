<?php

namespace App\Http\Controllers;

use App\Models\Designation;
use App\Models\EmployeeSalary;
use App\Models\Payslip;
use App\Models\SalaryAdjustment;
use App\Models\SalaryTemplate;
use App\Models\User;
use App\Services\Hr\Payroll;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** HR management. Every route here needs payroll.manage; a person's own salary lives in SalaryController. */
class HrController extends Controller
{
    private const MONEY = ['numeric', 'min:0', 'max:10000000'];

    public function __construct(private Payroll $payroll) {}

    public function payroll(Request $request)
    {
        $month = $this->month($request, now(Payroll::TZ)->format('Y-m'));

        return Inertia::render('hr/Payroll', [
            'month' => $month,
            'rows' => $this->payroll->sheet($month),
            'canFinalise' => Payroll::range($month)[1]->isPast(),
        ]);
    }

    public function generate(Request $request)
    {
        $d = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $n = $this->payroll->generate($d['month'], $request->user()->id);

        return back()->with('success', "{$n} payslip(s) finalised.");
    }

    public function pay(Request $request, Payslip $payslip)
    {
        $d = $request->validate(['paid_at' => ['required', 'date', 'before_or_equal:'.now(Payroll::TZ)->toDateString()], 'paid_method' => ['required', 'in:cash,bkash,nagad,bank']]);
        $done = Payslip::whereKey($payslip->id)->where('status', 'finalised')->update($d + ['status' => 'paid', 'paid_by' => $request->user()->id]);

        return back()->with($done ? 'success' : 'error', $done ? 'Marked as paid.' : 'This payslip is already paid.');
    }

    public function reopen(Payslip $payslip)
    {
        $done = Payslip::whereKey($payslip->id)->where('status', 'finalised')->delete();

        return back()->with($done ? 'success' : 'error', $done ? 'Payslip reopened.' : 'A paid payslip cannot be reopened.');
    }

    public function addAdjustment(Request $request)
    {
        $d = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'], 'month' => ['required', 'date_format:Y-m'],
            'type' => ['required', 'in:bonus,deduction'], 'amount' => ['required', 'numeric', 'min:0.01', 'max:10000000'], 'note' => ['required', 'string', 'max:255'],
        ]);
        DB::transaction(function () use ($d, $request) {
            $this->payroll->assertOpen((int) $d['user_id'], $d['month']);
            if (! ($this->payroll->employees((int) $d['user_id'])->first()['on_payroll'] ?? false)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['user_id' => 'This person is not on payroll.']);
            }
            SalaryAdjustment::create($d + ['created_by' => $request->user()->id]);
        });

        return back()->with('success', 'Saved.');
    }

    public function deleteAdjustment(SalaryAdjustment $adjustment)
    {
        DB::transaction(function () use ($adjustment) {
            $this->payroll->assertOpen($adjustment->user_id, $adjustment->month);
            $adjustment->delete();
        });

        return back()->with('success', 'Removed.');
    }

    public function employees()
    {
        $templates = SalaryTemplate::all()->keyBy('designation_id');

        return Inertia::render('hr/Employees', [
            'employees' => $this->payroll->employees(),
            'designations' => Designation::orderBy('name')->get(['id', 'name'])->map(fn (Designation $d) => [
                'id' => $d->id, 'name' => $d->name,
                'template' => $templates->has($d->id) ? [
                    'base' => (float) $templates[$d->id]->base,
                    'entry_rate' => (float) $templates[$d->id]->entry_rate,
                    'packaging_rate' => (float) $templates[$d->id]->packaging_rate,
                ] : null,
            ]),
            'canAssignDesignation' => (bool) request()->user()->can('roles.manage'),
        ]);
    }

    public function saveEmployee(Request $request, User $user)
    {
        $d = $request->validate([
            'on_payroll' => ['required', 'boolean'],
            'base' => ['nullable', ...self::MONEY], 'entry_rate' => ['nullable', ...self::MONEY], 'packaging_rate' => ['nullable', ...self::MONEY],
        ]);
        EmployeeSalary::updateOrCreate(['user_id' => $user->id], $d + ['base' => null, 'entry_rate' => null, 'packaging_rate' => null]);

        return back()->with('success', "Saved {$user->name}.");
    }

    public function saveTemplate(Request $request, Designation $designation)
    {
        $d = $request->validate([
            'base' => ['required', ...self::MONEY], 'entry_rate' => ['required', ...self::MONEY], 'packaging_rate' => ['required', ...self::MONEY],
        ]);
        SalaryTemplate::updateOrCreate(['designation_id' => $designation->id], $d);

        return back()->with('success', "Saved {$designation->name}.");
    }

    public function report(Request $request)
    {
        $month = $this->month($request, now(Payroll::TZ)->format('Y-m'));

        return Inertia::render('hr/Report', ['month' => $month, 'rows' => $this->reportRows($month)]);
    }

    public function export(Request $request)
    {
        $month = $this->month($request, now(Payroll::TZ)->format('Y-m'));
        $rows = $this->reportRows($month);
        $detail = $request->boolean('detail');

        $out = fopen('php://temp', 'r+');
        // Names and invoice numbers are user input: a leading = + - @ would run as a formula in Excel.
        $put = fn (array $cells) => fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $cells), ',', '"', '');
        if ($detail) {
            $put(['Employee', 'Activity', 'Invoice', 'Date']);
            foreach ($rows as $r) {
                foreach ($r['invoices'] as $i) {
                    $put([$r['name'], $i['activity'], $i['number'], $i['at']]);
                }
            }
        } else {
            $put(['Employee', 'Designation', 'On payroll', 'Order entries', 'Packagings']);
            foreach ($rows as $r) {
                $put([$r['name'], $r['designation'], $r['on_payroll'] ? 'yes' : 'no', $r['entries'], $r['packagings']]);
            }
        }
        rewind($out);
        $name = 'work-report-'.($detail ? 'detail-' : '').$month.'.csv';

        return response("\xEF\xBB\xBF".stream_get_contents($out), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$name}\""]);
    }

    /** Everyone who did work that month, plus payroll staff who did none. */
    private function reportRows(string $month): array
    {
        $work = $this->payroll->work($month)->groupBy('user_id');
        $people = $this->payroll->employees()->keyBy('id');

        return $people->filter(fn ($e) => $e['on_payroll'])->keys()->merge($work->keys())->unique()
            ->map(function ($id) use ($work, $people) {
                $mine = $work->get($id, collect());
                $e = $people->get($id);

                return [
                    'user_id' => (int) $id, 'name' => $e['name'] ?? "User #{$id}", 'designation' => $e['designation'] ?? null, 'on_payroll' => $e['on_payroll'] ?? false,
                    'entries' => $mine->where('type', Payroll::ENTRY)->count(),
                    'packagings' => $mine->where('type', Payroll::PACKAGING)->count(),
                    'invoices' => $mine->map(fn ($w) => [
                        'id' => $w->invoice_pk, 'number' => (string) $w->invoice_id, 'at' => \Carbon\CarbonImmutable::parse($w->created_at, 'UTC')->setTimezone(Payroll::TZ)->format('Y-m-d H:i'),
                        'activity' => $w->type === Payroll::ENTRY ? 'entry' : 'packaging',
                    ])->values()->all(),
                ];
            })
            ->sortBy([fn ($a, $b) => ($b['entries'] + $b['packagings']) <=> ($a['entries'] + $a['packagings']), fn ($a, $b) => strcasecmp($a['name'], $b['name'])])
            ->values()->all();
    }

    private function month(Request $request, string $default): string
    {
        $m = $request->query('month');

        return is_string($m) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) ? $m : $default;
    }
}
