<?php

namespace App\Http\Controllers;

use App\Models\CapitalTransaction;
use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Services\CashLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class CashAccountController extends Controller
{
    public function index()
    {
        $accounts = CashAccount::withCount('ledgerEntries')->orderBy('name')->get();

        return Inertia::render('cash-accounts/Index', [
            'accounts' => $accounts,
            'totalCash' => (float) CashAccount::sum('current_balance'),
        ]);
    }

    public function create()
    {
        return Inertia::render('cash-accounts/Create');
    }

    /**
     * Creating an account with an opening balance IS the cutover step: it posts a single
     * "Opening Capital" capital_transaction (the owner's best estimate of money already
     * invested), rather than trying to reconstruct every past transaction.
     */
    public function store(Request $request, CashLedgerService $ledger)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:cash_in_hand,bank,mobile_banking'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
        ]);

        $openingBalance = (float) ($data['opening_balance'] ?? 0);

        $account = DB::transaction(function () use ($data, $openingBalance, $ledger) {
            $account = CashAccount::create([
                'name' => $data['name'],
                'type' => $data['type'],
                'opening_balance' => $openingBalance,
                'current_balance' => 0,
            ]);

            if ($openingBalance > 0) {
                $capital = CapitalTransaction::create([
                    'cash_account_id' => $account->id,
                    'type' => 'deposit',
                    'amount' => $openingBalance,
                    'date' => now()->toDateString(),
                    'notes' => 'Opening Capital',
                ]);

                $ledger->post($account, CashLedgerEntry::SOURCE_CAPITAL, $capital->id, $openingBalance);
            }

            return $account;
        });

        return redirect()->route('cash-accounts.index')->with('success', "Cash account \"{$account->name}\" created.");
    }

    public function storeCapitalTransaction(Request $request, CashAccount $cashAccount, CashLedgerService $ledger)
    {
        $data = $request->validate([
            'type' => ['required', 'string', 'in:deposit,withdrawal'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($cashAccount, $data, $ledger) {
            $capital = CapitalTransaction::create($data + ['cash_account_id' => $cashAccount->id]);

            $signedAmount = $data['type'] === 'deposit' ? (float) $data['amount'] : -(float) $data['amount'];

            $ledger->post($cashAccount, CashLedgerEntry::SOURCE_CAPITAL, $capital->id, $signedAmount);
        });

        return back()->with('success', 'Capital transaction recorded.');
    }
}
