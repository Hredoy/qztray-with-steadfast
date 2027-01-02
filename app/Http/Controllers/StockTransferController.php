<?php

namespace App\Http\Controllers;

use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Services\Inventory\StockTransferService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StockTransferController extends Controller
{
    private const PER_PAGE = 25;

    public function index()
    {
        $label = fn (ProductVariant $v) => trim($v->product?->name.($v->variant_name ? " - {$v->variant_name}" : ''));

        $rows = StockTransfer::with('from.product:id,name', 'to.product:id,name', 'user:id,name')->latest('id')->paginate(self::PER_PAGE)
            ->through(fn (StockTransfer $t) => [
                'id' => $t->id, 'at' => (string) $t->created_at, 'from' => $label($t->from), 'to' => $label($t->to),
                'qty' => $t->qty, 'reason' => $t->reason, 'user' => $t->user?->name,
            ]);

        return Inertia::render('inventory/Transfers', [
            'rows' => $rows,
            // What can still be moved (on hand minus reserved); variants not listed have nothing.
            'available' => StockLevel::where('warehouse_id', Warehouse::default()->id)->where('on_hand', '>', 0)
                ->selectRaw('product_variant_id, on_hand - reserved as free')->pluck('free', 'product_variant_id'),
        ]);
    }

    public function store(Request $request, StockTransferService $service)
    {
        $data = $request->validate([
            'from_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'to_variant_id' => ['required', 'integer', 'exists:product_variants,id', 'different:from_variant_id'],
            'qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $service->transfer((int) $data['from_variant_id'], (int) $data['to_variant_id'], (int) $data['qty'], $data['reason']);

        return redirect()->route('inventory.transfers.index')->with('success', __('Stock transferred.'));
    }
}
