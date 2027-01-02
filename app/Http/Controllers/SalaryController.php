<?php

namespace App\Http\Controllers;

use App\Models\Payslip;
use App\Services\Hr\Payroll;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A signed-in person's own salary. No user id is ever taken from the request. */
class SalaryController extends Controller
{
    public function __construct(private Payroll $payroll) {}

    public function mine(Request $request)
    {
        return Inertia::render('hr/MySalary', $this->payroll->own($request->user()));
    }

    public function api(Request $request)
    {
        return response()->json(['data' => $this->payroll->own($request->user())]);
    }

    /** Printable payslip: the owner's own, or any for someone who runs payroll. */
    public function payslip(Request $request, Payslip $payslip)
    {
        abort_unless($payslip->user_id === $request->user()->id || $request->user()->can('payroll.manage'), 404);

        return view('prints.payslip', ['p' => $this->payroll->slipRow($payslip)]);
    }
}
