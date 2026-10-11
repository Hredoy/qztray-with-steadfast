<?php

namespace App\Http\Controllers;

use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Day 75: turn a selection of low-stock variants into a draft purchase (costs prefilled from the last purchase cost; review before ordering). */
class ReorderController extends Controller
{
    public function store(Request $request, PurchaseController $purchases)
    {
        \Illuminate\Support\Facades\Gate::authorize('reports.view');
        \Illuminate\Support\Facades\Gate::authorize('reports.view');
        $d = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.variant_id' => ['required', 'exists:product_variants,id'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
        ]);
        $variants = ProductVariant::findMany(collect($d['lines'])->pluck('variant_id'))->keyBy('id');

        $po = DB::transaction(fn () => $purchases->save(new PurchaseImport(['source' => 'manual', 'original_filename' => 'reorder']), [
            'supplier_id' => $d['supplier_id'], 'status' => 'draft', 'invoice_date' => now()->toDateString(), 'notes' => 'Created from the low-stock report.',
            'items' => collect($d['lines'])->map(fn ($l) => [
                'product_variant_id' => (int) $l['variant_id'], 'quantity' => (int) $l['quantity'], 'set_cost' => false,
                'unit_cost' => (float) ($variants[$l['variant_id']]->last_cost ?: $variants[$l['variant_id']]->cost_price ?: 0),
            ])->all(),
        ]));

        return redirect()->route('purchases.edit', $po)->with('success', 'Draft purchase created. Check the costs, then order it.');
    }
}
