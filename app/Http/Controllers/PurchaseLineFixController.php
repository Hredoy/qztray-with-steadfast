<?php

namespace App\Http\Controllers;

use App\Services\Purchasing\PurchaseLineCleanupService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Super-admin only wrapper around erp:fix-purchase-lines (preview, then apply). */
class PurchaseLineFixController extends Controller
{
    public function __construct(private PurchaseLineCleanupService $service) {}

    public function index(Request $request)
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        return Inertia::render('purchasing/LineFix', ['rows' => $this->service->run(false, $this->links($request)), 'links' => $request->query('links', '')]);
    }

    public function apply(Request $request)
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        $rows = $this->service->run(true, $this->links($request));

        return redirect()->route('purchase-line-fix.index')->with('success', count($rows).' row(s) processed.');
    }

    /** "ITEM:VARIANT" per line / comma. */
    private function links(Request $request): array
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', (string) ($request->input('links') ?? $request->query('links', '')), -1, PREG_SPLIT_NO_EMPTY) as $pair) {
            if (preg_match('/^(\d+):(\d+)$/', $pair, $m)) {
                $out[(int) $m[1]] = (int) $m[2];
            }
        }

        return $out;
    }
}
