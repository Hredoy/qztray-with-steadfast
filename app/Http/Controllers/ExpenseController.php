<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\Expense;
use App\Models\Funder;
use App\Services\CashLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ExpenseController extends Controller
{
    public function index(Request $request)
    {
        $expenses = Expense::query()
            ->with(['cashAccount:id,name', 'funder:id,name'])
            ->latest('date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('expenses/Index', [
            'expenses' => $expenses,
            'categories' => Expense::CATEGORIES,
            'totalThisMonth' => (float) Expense::whereMonth('date', now()->month)->whereYear('date', now()->year)->sum('amount'),
        ]);
    }

    public function create()
    {
        return Inertia::render('expenses/Create', [
            'categories' => Expense::CATEGORIES,
            'cashAccounts' => CashAccount::orderBy('name')->get(['id', 'name', 'type']),
            'funders' => Funder::options(),
        ]);
    }

    public function store(Request $request, CashLedgerService $ledger)
    {
        $data = $this->validated($request);

        $expense = Expense::create($data);

        if ($expense->cash_account_id) {
            $ledger->post($expense->cashAccount, CashLedgerEntry::SOURCE_EXPENSE, $expense->id, -(float) $expense->amount);
        }

        return redirect()->route('expenses.index')->with('success', 'Expense logged.');
    }

    public function edit(Expense $expense)
    {
        return Inertia::render('expenses/Edit', [
            'expense' => $expense,
            'categories' => Expense::CATEGORIES,
            'cashAccounts' => CashAccount::orderBy('name')->get(['id', 'name', 'type']),
            'funders' => Funder::options($expense->funder_id),
        ]);
    }

    public function update(Request $request, Expense $expense, CashLedgerService $ledger)
    {
        // The cash account is fixed once saved; a changed amount is corrected with a new ledger row.
        $data = $this->validated($request, $expense->funder_id);
        unset($data['cash_account_id']);

        DB::transaction(function () use ($expense, $data, $ledger) {
            $current = Expense::lockForUpdate()->findOrFail($expense->id);
            $current->update($data);

            if ($current->cash_account_id) {
                $diff = round(-(float) $current->amount - $this->posted($current), 2);
                if ($diff != 0) {
                    $ledger->post($current->cashAccount, CashLedgerEntry::SOURCE_EXPENSE, $current->id, $diff);
                }
            }
        });

        return redirect()->route('expenses.index')->with('success', 'Expense updated.');
    }

    public function destroy(Expense $expense, CashLedgerService $ledger)
    {
        DB::transaction(function () use ($expense, $ledger) {
            $current = Expense::lockForUpdate()->findOrFail($expense->id);

            if ($current->cash_account_id) {
                $ledger->post($current->cashAccount, CashLedgerEntry::SOURCE_EXPENSE, $current->id, -$this->posted($current));
            }
            $current->delete();
        });

        return redirect()->route('expenses.index')->with('success', 'Expense deleted.');
    }

    /** What cash has actually moved for this expense; old edits changed the amount without posting. */
    private function posted(Expense $expense): float
    {
        return (float) CashLedgerEntry::where('source_type', CashLedgerEntry::SOURCE_EXPENSE)->where('source_id', $expense->id)->sum('amount');
    }

    private function validated(Request $request, ?int $currentFunderId = null): array
    {
        return $request->validate([
            'category' => ['required', 'string', 'in:'.implode(',', Expense::CATEGORIES)],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_recurring' => ['boolean'],
            'recurrence_interval' => ['nullable', 'required_if:is_recurring,1', 'string', 'in:weekly,monthly,yearly'],
            'cash_account_id' => ['nullable', 'exists:cash_accounts,id'],
            'funder_id' => ['nullable', Funder::rule($currentFunderId)],
        ]);
    }
}
