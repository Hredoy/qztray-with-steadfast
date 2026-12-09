<?php

namespace App\Services\Funding;

use App\Models\CapitalTransaction;
use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\Funder;
use App\Models\FunderLedgerEntry;
use App\Services\CashLedgerService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Pays investors out (capital returned / profit paid) and records capital they put in; each call is one transaction. */
class FunderSettlementService
{
    public function __construct(private CashLedgerService $cash, private FunderReport $report)
    {
    }

    public function pay(Funder $funder, string $type, float $amount, CashAccount $account, string $date, ?string $notes = null): FunderLedgerEntry
    {
        if (! in_array($type, [FunderLedgerEntry::TYPE_CAPITAL_RETURNED, FunderLedgerEntry::TYPE_PROFIT_PAID], true)) {
            throw new InvalidArgumentException('A payment must be capital returned or profit paid.');
        }
        if ($funder->is_owner) {
            throw new InvalidArgumentException('The owner is not paid through funder settlements.');
        }
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        return DB::transaction(function () use ($funder, $type, $amount, $account, $date, $notes) {
            // all-time balance, never a date-ranged summary
            $owed = round((float) ($this->report->outstanding()[$funder->id] ?? 0), 2);
            if ($amount > $owed) {
                throw new InvalidArgumentException("Amount exceeds what is owed ({$owed}).");
            }

            $entry = FunderLedgerEntry::create([
                'funder_id' => $funder->id, 'type' => $type, 'amount' => $amount, 'date' => $date,
                'cash_account_id' => $account->id, 'notes' => $notes,
            ]);
            $this->cash->post($account, CashLedgerEntry::SOURCE_FUNDER_PAYMENT, $entry->id, -$amount);

            return $entry;
        });
    }

    public function recordCapitalIn(Funder $funder, float $amount, CashAccount $account, string $date, ?string $notes = null): FunderLedgerEntry
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        return DB::transaction(function () use ($funder, $amount, $account, $date, $notes) {
            $capital = CapitalTransaction::create([
                'cash_account_id' => $account->id, 'type' => 'deposit', 'amount' => $amount, 'date' => $date,
                'notes' => $notes, 'funder_id' => $funder->id,
            ]);
            $this->cash->post($account, CashLedgerEntry::SOURCE_CAPITAL, $capital->id, $amount);

            return FunderLedgerEntry::create([
                'funder_id' => $funder->id, 'type' => FunderLedgerEntry::TYPE_CAPITAL_IN, 'amount' => $amount, 'date' => $date,
                'cash_account_id' => $account->id, 'notes' => $notes,
            ]);
        });
    }
}
