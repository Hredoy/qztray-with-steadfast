<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStock;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Services\Inventory\StockCountExcel;
use App\Services\Inventory\StockTakeService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StockCountController extends Controller
{
    public function show()
    {
        $onHand = StockLevel::where('warehouse_id', Warehouse::default()->id)->pluck('on_hand', 'product_variant_id');

        return Inertia::render('inventory/StockCount', [
            'variants' => ProductVariant::with('product:id,name')->countable()->orderBy('id')->get()->map(fn ($v) => [
                'id' => $v->id, 'name' => $v->product?->name, 'variant_name' => $v->variant_name, 'sku' => $v->sku,
                'system_qty' => (int) ($onHand[$v->id] ?? 0),
            ]),
            'preview' => session('preview'),
        ]);
    }

    public function template(Request $request, StockCountExcel $excel)
    {
        $path = tempnam(sys_get_temp_dir(), 'sc').'.xlsx';
        $excel->template($path, $request->boolean('hide_system'));

        return response()->download($path, 'stock-count-template.xlsx')->deleteFileAfterSend();
    }

    /** Parse an uploaded sheet; never writes. */
    public function preview(Request $request, StockCountExcel $excel)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx', 'max:5120']]);
        try {
            $res = $excel->parse($request->file('file')->getRealPath());
        } catch (\Throwable) {
            $res = ['counts' => [], 'errors' => ['Could not read the file as .xlsx']];
        }

        return back()->with('preview', $res);
    }

    public function apply(Request $request, StockTakeService $service)
    {
        $data = $request->validate([
            'counts' => ['required', 'array', 'min:1'],
            'counts.*' => ['nullable', 'integer', 'min:0'],
        ]);
        $counts = collect($data['counts'])->filter(fn ($c) => $c !== null);
        abort_unless($counts->isNotEmpty() && ProductVariant::whereIn('id', $counts->keys())->count() === $counts->count(), 422);

        try {
            $service->apply($service->draft($counts->all()));
        } catch (InsufficientStock $e) {
            return back()->withErrors(['counts' => $e->getMessage()]);
        }

        return redirect()->route('inventory.stock-count.show')->with('success', 'Stock count applied.');
    }
}
