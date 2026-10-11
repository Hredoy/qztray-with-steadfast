<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Services\CashLedgerService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AssetController extends Controller
{
    public function index()
    {
        $assets = Asset::with('cashAccount:id,name')->latest('purchase_date')->latest('id')->get();

        return Inertia::render('assets/Index', [
            'assets' => $assets,
            'statuses' => Asset::STATUSES,
            'totalValue' => (float) Asset::where('status', 'in_use')->sum('cost'),
        ]);
    }

    public function create()
    {
        return Inertia::render('assets/Create', [
            'cashAccounts' => CashAccount::orderBy('name')->get(['id', 'name', 'type']),
        ]);
    }

    public function store(Request $request, CashLedgerService $ledger)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:255'],
            'cost' => ['required', 'numeric', 'min:0'],
            'purchase_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'cash_account_id' => ['nullable', 'exists:cash_accounts,id'],
        ]);

        $asset = Asset::create($data + ['status' => 'in_use']);

        if ($asset->cash_account_id) {
            $ledger->post($asset->cashAccount, CashLedgerEntry::SOURCE_ASSET_PURCHASE, $asset->id, -(float) $asset->cost);
        }

        return redirect()->route('assets.index')->with('success', 'Asset added.');
    }

    public function update(Request $request, Asset $asset)
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', Asset::STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $asset->update($data);

        return back()->with('success', 'Asset status updated.');
    }

    public function destroy(Asset $asset)
    {
        $asset->delete();

        return redirect()->route('assets.index')->with('success', 'Asset removed.');
    }
}
