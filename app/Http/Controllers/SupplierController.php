<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\Supplier;
use App\Services\Purchasing\SupplierStatementService;
use App\Services\PurchasePaymentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SupplierController extends Controller
{
    public function index()
    {
        $suppliers = Supplier::withSum('purchaseImports as total_due', 'due')
            ->orderBy('name')
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'phone' => $s->phone,
                'address' => $s->address,
                'total_due' => (float) ($s->total_due ?? 0),
            ]);

        return Inertia::render('suppliers/Index', compact('suppliers'));
    }

    public function create()
    {
        return Inertia::render('suppliers/Create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $supplier = Supplier::create($data);

        return redirect()->route('suppliers.show', $supplier)->with('success', 'Supplier created.');
    }

    public function show(Supplier $supplier)
    {
        $imports = $supplier->purchaseImports()
            ->orderBy('invoice_date')
            ->get(['id', 'invoice_number', 'invoice_date', 'total_amount', 'amount_paid', 'due', 'status']);

        $payments = $supplier->purchasePayments()
            ->with('allocations.purchaseImport:id,invoice_number')
            ->latest('paid_at')
            ->get();

        return Inertia::render('suppliers/Show', [
            'supplier' => $supplier,
            'imports' => $imports,
            'payments' => $payments,
            'totalDue' => (float) $imports->sum('due'),
            'cashAccounts' => CashAccount::orderBy('name')->get(['id', 'name', 'type']),
            'preselect' => request()->integer('purchase') ?: null,
        ]);
    }

    public function statement(Request $request, Supplier $supplier, SupplierStatementService $service)
    {
        $range = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return Inertia::render('suppliers/Statement', [
            'supplier' => $supplier->only('id', 'name', 'phone', 'address'),
            'statement' => $service->build($supplier, $range['from'] ?? null, $range['to'] ?? null),
        ]);
    }

    public function statementPdf(Request $request, Supplier $supplier, SupplierStatementService $service)
    {
        $range = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return Pdf::loadView('prints.pdf.supplier-statement', [
            'supplier' => $supplier, 's' => $service->build($supplier, $range['from'] ?? null, $range['to'] ?? null),
        ])->setPaper('a4')->setOptions(['defaultFont' => 'DejaVu Sans'])->download('statement-supplier-'.$supplier->id.'.pdf');
    }

    public function edit(Supplier $supplier)
    {
        return Inertia::render('suppliers/Edit', ['supplier' => $supplier]);
    }

    public function update(Request $request, Supplier $supplier)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $supplier->update($data);

        return redirect()->route('suppliers.show', $supplier)->with('success', 'Supplier updated.');
    }

    public function bulkPayment(Request $request, Supplier $supplier, PurchasePaymentService $service)
    {
        $data = $request->validate([
            'purchase_import_ids' => ['required', 'array', 'min:1'],
            'purchase_import_ids.*' => ['integer', 'exists:purchase_imports,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['nullable', 'string', 'max:255'],
            'paid_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'reference' => ['nullable', 'string', 'max:100'],
            'cash_account_id' => ['nullable', 'exists:cash_accounts,id'],
        ]);

        $cashAccount = isset($data['cash_account_id']) ? CashAccount::find($data['cash_account_id']) : null;

        $service->recordBulkPayment(
            $supplier,
            $data['purchase_import_ids'],
            (float) $data['amount'],
            $data['method'] ?? null,
            $data['paid_at'],
            $data['notes'] ?? null,
            $cashAccount,
            $data['reference'] ?? null
        );

        return back()->with('success', 'Payment recorded and allocated across selected invoices.');
    }
}
