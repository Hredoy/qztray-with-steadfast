<?php

namespace App\Services;

use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use Illuminate\Support\Facades\DB;

class CashLedgerService
{
    /**
     * Post a signed amount (positive = money in, negative = money out) against a cash account,
     * updating its running balance and recording the audit-trail ledger row.
     */
    public function post(CashAccount $account, string $sourceType, int $sourceId, float $amount): CashLedgerEntry
    {
        return DB::transaction(function () use ($account, $sourceType, $sourceId, $amount) {
            $account = CashAccount::lockForUpdate()->findOrFail($account->id);
            $balanceAfter = (float) $account->current_balance + $amount;

            $account->update(['current_balance' => $balanceAfter]);

            return CashLedgerEntry::create([
                'cash_account_id' => $account->id,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'amount' => $amount,
                'balance_after' => $balanceAfter,
            ]);
        });
    }
}
