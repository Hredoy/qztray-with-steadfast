<?php

namespace App\Http\Controllers;

use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class InventoryOverviewController extends Controller
{
    // shortcut: fixed low-stock threshold, move to a per-variant reorder level when alerts ship.
    private const LOW_STOCK = 5;

    private const PER_PAGE = 25;

    public function overview(Request $request)
    {
        $q = DB::table('product_variants as v')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('stock_levels as s', 's.product_variant_id', '=', 'v.id')
            ->groupBy('v.id', 'p.name', 'v.variant_name', 'v.sku', 'v.cost_price')
            ->selectRaw('v.id, p.name, v.variant_name, v.sku, v.cost_price,
                COALESCE(SUM(s.on_hand),0) as on_hand, COALESCE(SUM(s.reserved),0) as reserved,
                COALESCE(SUM(s.on_hand),0) - COALESCE(SUM(s.reserved),0) as available, COALESCE(SUM(s.damaged),0) as damaged')
            ->orderBy('p.name')->orderBy('v.id');

        if ($term = trim((string) $request->query('search'))) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('v.sku', 'like', $like)->orWhere('v.variant_name', 'like', $like));
        }
        if ($request->boolean('low')) {
            $q->havingRaw('COALESCE(SUM(s.on_hand),0) - COALESCE(SUM(s.reserved),0) <= ?', [self::LOW_STOCK]);
        }

        $rows = $q->paginate(self::PER_PAGE)->withQueryString()->through(fn ($r) => [
            'id' => $r->id, 'name' => $r->name, 'variant_name' => $r->variant_name, 'sku' => $r->sku, 'cost_price' => $r->cost_price,
            'on_hand' => (int) $r->on_hand, 'reserved' => (int) $r->reserved, 'available' => (int) $r->available, 'damaged' => (int) $r->damaged,
        ]);

        return Inertia::render('inventory/Overview', ['rows' => $rows, 'filters' => $request->only('search', 'low'), 'lowStock' => self::LOW_STOCK]);
    }

    public function movements(Request $request)
    {
        $q = StockMovement::query()
            ->join('product_variants as v', 'v.id', '=', 'stock_movements.product_variant_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('users as u', 'u.id', '=', 'stock_movements.user_id')
            ->select('stock_movements.*', 'p.name', 'v.variant_name', 'v.sku', 'u.name as user_name')
            ->orderByDesc('stock_movements.created_at')->orderByDesc('stock_movements.id');

        if ($request->filled('variant')) {
            $q->where('stock_movements.product_variant_id', (int) $request->query('variant'));
        }
        if ($request->filled('type')) {
            $q->where('stock_movements.type', $request->query('type'));
        }
        if ($request->filled('from')) {
            $q->where('stock_movements.created_at', '>=', $request->date('from')->startOfDay());
        }
        if ($request->filled('to')) {
            $q->where('stock_movements.created_at', '<=', $request->date('to')->endOfDay());
        }

        $rows = $q->paginate(self::PER_PAGE)->withQueryString()->through(fn ($m) => [
            'id' => $m->id, 'variant_id' => $m->product_variant_id, 'at' => (string) $m->created_at, 'name' => $m->name, 'variant_name' => $m->variant_name, 'sku' => $m->sku,
            'type' => $m->type, 'qty' => $m->qty, 'on_hand_after' => $m->on_hand_after, 'reserved_delta' => $m->reserved_delta,
            'reason' => $m->reason, 'user' => $m->user_name, 'ref' => $m->ref_type ? "{$m->ref_type} #{$m->ref_id}" : null,
        ]);

        return Inertia::render('inventory/Movements', [
            'rows' => $rows,
            'filters' => $request->only('variant', 'type', 'from', 'to'),
            'types' => StockMovement::distinct()->orderBy('type')->pluck('type'),
        ]);
    }
}
