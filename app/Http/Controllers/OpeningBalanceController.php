<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\OpeningBatch;
use App\Models\Supplier;
use App\Services\Finance\OpeningBalanceExcel;
use App\Services\Finance\OpeningBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class OpeningBalanceController extends Controller
{
    public function show()
    {
        return Inertia::render('finance/OpeningBalances', [
            'preview' => session('preview'),
            'accounts' => CashAccount::orderBy('name')->get(['id', 'name', 'type', 'current_balance']),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name'])->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'due' => $s->totalDue()]),
            'applied' => OpeningBatch::latest('applied_at')->limit(5)->get(['batch_id', 'applied_at']),
        ]);
    }

    public function template(OpeningBalanceExcel $excel)
    {
        $path = tempnam(sys_get_temp_dir(), 'ob').'.xlsx';
        $excel->template($path);

        return response()->download($path, 'opening-balances-template.xlsx')->deleteFileAfterSend();
    }

    /** Form JSON payload or an uploaded .xlsx -> validation result. Never writes. */
    public function preview(Request $request, OpeningBalanceService $service, OpeningBalanceExcel $excel)
    {
        $errors = [];
        if ($request->hasFile('file')) {
            $request->validate(['file' => ['file', 'mimes:xlsx', 'max:5120']]);
            try {
                ['payload' => $payload, 'errors' => $errors] = $excel->parse($request->file('file')->getRealPath());
            } catch (\Throwable) {
                $payload = [];
                $errors = ['Could not read the file as .xlsx'];
            }
        } else {
            $payload = $request->validate(['payload' => ['required', 'array']])['payload'];
            foreach (['accounts', 'capital', 'supplier_payments'] as $k) {
                foreach ($payload[$k] ?? [] as $i => $row) {
                    $payload[$k][$i]['_row'] = $i + 1;
                }
            }
        }
        $errors = [...$errors, ...(! $errors ? $service->validate($payload) : [])];

        return back()->with('preview', ['batch_id' => (string) Str::uuid(), 'payload' => $payload, 'errors' => $errors]);
    }

    public function apply(Request $request, OpeningBalanceService $service)
    {
        $data = $request->validate(['batch_id' => ['required', 'string', 'max:64'], 'payload' => ['required', 'array']]);
        try {
            $service->apply($data['batch_id'], $data['payload']);
        } catch (\InvalidArgumentException $e) {
            return back()->with('preview', ['batch_id' => $data['batch_id'], 'payload' => $data['payload'], 'errors' => explode("\n", $e->getMessage())]);
        }

        return redirect()->route('finance.opening-balances.show')->with('success', 'Opening balances applied.');
    }
}
