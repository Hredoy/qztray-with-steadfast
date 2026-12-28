<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\Funder;
use App\Models\FunderLedgerEntry;
use App\Models\Product;
use App\Services\Funding\FunderReport;
use App\Services\Funding\FunderSettlementService;
use App\Services\Funding\FunderTagging;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;

/**
 * Funders (owner + investors): list with report totals, terms, detail with payouts and capital-in, and the bulk
 * "assign products to a funder" screen. Ranged figures from FunderReport::summary() are period figures; "owed now"
 * always comes from outstanding() (all-time).
 */
class FunderController extends Controller
{
    public function index(Request $request, FunderReport $report)
    {
        [$from, $to] = $this->range($request);

        return Inertia::render('funders/Index', [
            'rows' => $report->summary($from, $to),
            'outstanding' => $report->outstanding(),
            'filters' => ['from' => $from?->toDateString(), 'to' => $to?->toDateString()],
            'totalCash' => (float) CashAccount::sum('current_balance'),
        ]);
    }

    public function create()
    {
        return Inertia::render('funders/Form', ['funder' => null]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, false);
        $funder = Funder::create($data + ['is_owner' => false]);

        return redirect()->route('funders.show', $funder)->with('success', "Investor \"{$funder->name}\" created.");
    }

    public function edit(Funder $funder)
    {
        return Inertia::render('funders/Form', [
            'funder' => $funder->only(['id', 'name', 'is_owner', 'return_capital', 'profit_share_pct', 'is_active', 'notes']),
        ]);
    }

    /** The owner's terms are locked (100% profit, no capital return, always active): only name and notes change. */
    public function update(Request $request, Funder $funder)
    {
        $data = $this->validated($request, $funder->is_owner);
        if ($funder->is_owner) {
            $data = array_intersect_key($data, array_flip(['name', 'notes']));
        }
        $funder->update($data);

        return redirect()->route('funders.show', $funder)->with('success', 'Saved.');
    }

    public function show(Request $request, Funder $funder, FunderReport $report)
    {
        [$from, $to] = $this->range($request);
        $allTime = $report->summary();
        $overall = $allTime->firstWhere('funder_id', $funder->id);

        return Inertia::render('funders/Show', [
            'funder' => $funder->only(['id', 'name', 'is_owner', 'return_capital', 'profit_share_pct', 'is_active', 'notes']),
            // `report` follows the date filter (period figures); `overall` + `position` are always all-time
            'report' => ($from || $to) ? $report->summary($from, $to)->firstWhere('funder_id', $funder->id) : $overall,
            'overall' => $overall,
            'position' => FunderReport::position($overall ?? []),
            // same as outstanding()[id]: summary()'s all-time `owed`
            'owedNow' => (float) ($overall['owed'] ?? 0),
            'products' => $report->products($funder, $from, $to),
            'statement' => $report->statement($funder),
            'unsoldValue' => $report->unsoldValue($funder),
            'ledger' => $funder->ledgerEntries()->with('cashAccount:id,name')->orderByDesc('date')->orderByDesc('id')->get()
                ->map(fn (FunderLedgerEntry $e) => [
                    'id' => $e->id, 'type' => $e->type, 'amount' => (float) $e->amount, 'date' => $e->date?->toDateString(),
                    'cash_account' => $e->cashAccount?->name, 'notes' => $e->notes,
                ]),
            'cashAccounts' => CashAccount::orderBy('name')->get(['id', 'name', 'current_balance']),
            'canPay' => ! $funder->is_owner,
            'today' => Carbon::today()->toDateString(),
            'filters' => ['from' => $from?->toDateString(), 'to' => $to?->toDateString()],
        ]);
    }

    public function pay(Request $request, Funder $funder, FunderSettlementService $settlement)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in([FunderLedgerEntry::TYPE_CAPITAL_RETURNED, FunderLedgerEntry::TYPE_PROFIT_PAID])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'cash_account_id' => ['required', 'exists:cash_accounts,id'],
            'date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->settle(fn () => $settlement->pay(
            $funder, $data['type'], (float) $data['amount'], CashAccount::findOrFail($data['cash_account_id']), $data['date'], $data['notes'] ?? null,
        ));

        return back()->with('success', 'Payment recorded.');
    }

    public function capitalIn(Request $request, Funder $funder, FunderSettlementService $settlement)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'cash_account_id' => ['required', 'exists:cash_accounts,id'],
            'date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->settle(fn () => $settlement->recordCapitalIn(
            $funder, (float) $data['amount'], CashAccount::findOrFail($data['cash_account_id']), $data['date'], $data['notes'] ?? null,
        ));

        return back()->with('success', 'Capital received recorded.');
    }

    /** Opening balance / adjustment: no cash moves; negative = already repaid (e.g. before go-live). */
    public function adjust(Request $request, Funder $funder, FunderSettlementService $settlement)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric'],
            'date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->settle(fn () => $settlement->recordAdjustment($funder, (float) $data['amount'], $data['date'], $data['notes'] ?? null));

        return back()->with('success', 'Adjustment recorded.');
    }

    public function assign()
    {
        return Inertia::render('funders/AssignProducts', [
            'products' => Product::with('funder:id,name')->orderBy('name')->get(['id', 'name', 'funder_id'])
                ->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->name, 'funder_id' => $p->funder_id, 'funder' => $p->funder?->name]),
            'funders' => Funder::options(),
        ]);
    }

    public function assignStore(Request $request, FunderTagging $tagging)
    {
        $data = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'funder_id' => ['required', Funder::rule()],
            'update_past_sales' => ['boolean'],
        ]);

        $changed = $tagging->assignProducts($data['product_ids'], (int) $data['funder_id'], (bool) ($data['update_past_sales'] ?? false));

        return back()->with('success', "{$changed} product(s) moved to the selected funder.");
    }

    /** An investor's profit share is required (a blank must not save as 0%); the owner's terms are locked anyway. */
    private function validated(Request $request, bool $isOwner): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'return_capital' => ['boolean'],
            'profit_share_pct' => [$isOwner ? 'nullable' : 'required', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        return [
            'name' => $data['name'],
            'return_capital' => (bool) ($data['return_capital'] ?? false),
            'profit_share_pct' => (float) ($data['profit_share_pct'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'notes' => $data['notes'] ?? null,
        ];
    }

    /** @return array{0: ?Carbon, 1: ?Carbon} */
    private function range(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return [
            $request->filled('from') ? Carbon::parse($request->query('from')) : null,
            $request->filled('to') ? Carbon::parse($request->query('to')) : null,
        ];
    }

    /** Service rule failures (over-paying, paying the owner, bad amount) become a form error on `amount`. */
    private function settle(callable $fn): void
    {
        try {
            $fn();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }
    }
}
