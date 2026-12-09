<?php

namespace App\Http\Controllers;

use App\Services\Reports\ReportQuery;
use App\Services\Reports\ReportRegistry;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ReportController extends Controller
{
    public function __construct(private ReportRegistry $registry) {}

    /** @gate per-report (lists only the reports the user may open) */
    /** @gate per-report (lists only the reports the user may open) */
    public function index(Request $request)
    {
        return Inertia::render('reports/Index', ['groups' => $this->registry->catalogue($request->user())]);
    }

    /** @gate per-report (ReportQuery::permission) */
    /** @gate per-report (ReportQuery::permission) */
    public function show(Request $request, string $key)
    {
        $report = $this->find($request, $key);

        return Inertia::render('reports/Show', [
            'report' => $report->run($request->query()),
            'catalogue' => $this->registry->catalogue($request->user()),
            'purchases' => $report instanceof \App\Services\Reports\Inventory\StockValuation ? \App\Services\Reports\Inventory\StockValuation::purchaseOptions() : [],
            'suppliers' => $report instanceof \App\Services\Reports\Inventory\LowStock ? \App\Models\Supplier::orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    /** @gate per-report (ReportQuery::permission) */
    /** @gate per-report (ReportQuery::permission) */
    public function export(Request $request, string $key, string $format)
    {
        abort_unless(in_array($format, ['csv', 'pdf'], true), 404);
        $report = $this->find($request, $key);
        $name = str_replace('.', '-', $key).'-'.now()->format('Ymd');

        if ($format === 'csv') {
            return response($report->csv($request->query()), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$name}.csv\""]);
        }

        return Pdf::loadView('prints.pdf.report', ['r' => $report->run($request->query())])
            ->setPaper('a4', 'landscape')->setOptions(['defaultFont' => 'DejaVu Sans'])->download($name.'.pdf');
    }

    private function find(Request $request, string $key): ReportQuery
    {
        $report = $this->registry->find($key);
        abort_if($report === null, 404);
        abort_unless($request->user()?->can($report->permission()), 403);

        return $report;
    }
}
