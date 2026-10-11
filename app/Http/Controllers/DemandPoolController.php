<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Services\Preorder\DemandPool;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DemandPoolController extends Controller
{
    public function index(DemandPool $pool)
    {
        return Inertia::render('demand-pool/Index', [
            'groups' => $pool->groups(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function requestQuotation(Request $request, DemandPool $pool)
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'demand_ids' => ['required', 'array', 'min:1'],
            'demand_ids.*' => ['integer', 'exists:preorder_demands,id'],
        ]);
        $q = $pool->requestQuotation((int) $data['supplier_id'], $data['demand_ids'], $request->user()?->id);

        return redirect()->route('purchase-quotations.show', $q)->with('success', 'Draft quotation created from pre-order demand.');
    }
}
