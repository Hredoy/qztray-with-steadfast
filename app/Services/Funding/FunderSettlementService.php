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

/**
 * Pays investors out (capital returned / profit paid), records capital they put in, and records adjustments
 * (opening balances / repayments made before go-live, no cash movement); each call is one transaction.
 */
class FunderSettlementService
{
    public function __construct(private CashLedgerService $cash, private FunderReport $report)
    {
    }

    /**
     * Limits (all-time, from FunderReport::summary()):
     *  - total: amount <= owed (capital_due + profit_due - paid + adjustments);
     *  - capital_returned: amount <= capital_due + max(0, net adjustments) - capital already returned;
     *  - profit_paid: amount <= profit_due - profit already paid.
     * Adjustments are not split by type: a net positive balance (e.g. an opening balance still owed) is added to the
     * capital bucket; a net negative balance (repaid before go-live) only lowers the total, which caps both types.
     */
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
            // serialise payouts to one funder so two concurrent payments cannot both pass the check
            Funder::whereKey($funder->id)->lockForUpdate()->firstOrFail();

            // all-time balance, never a date-ranged summary
            $row = $this->report->summary()->firstWhere('funder_id', $funder->id);
            $owed = round((float) ($row['owed'] ?? 0), 2);
            if ($amount > $owed) {
                throw new InvalidArgumentException("Amount exceeds what is owed ({$owed}).");
            }

            $limit = $type === FunderLedgerEntry::TYPE_CAPITAL_RETURNED
                ? round((float) $row['capital_due'] + max(0, (float) $row['adjustments']) - (float) $row['capital_returned'], 2)
                : round((float) $row['profit_due'] - (float) $row['profit_paid'], 2);
            if ($amount > $limit) {
                $label = $type === FunderLedgerEntry::TYPE_CAPITAL_RETURNED ? 'capital still due' : 'profit still due';
                throw new InvalidArgumentException('Amount exceeds the '.$label.' ('.max(0, $limit).').');
            }

            $entry = FunderLedgerEntry::create([
                'funder_id' => $funder->id, 'type' => $type, 'amount' => $amount, 'date' => $date,
                'cash_account_id' => $account->id, 'notes' => $notes,
            ]);
            $this->cash->post($account, CashLedgerEntry::SOURCE_FUNDER_PAYMENT, $entry->id, -$amount);

            return $entry;
        });
    }

    /**
     * Opening balance / adjustment: no cash moves. Same sign as FunderReport (adjustments add to owed), so a positive
     * amount is extra owed to the investor and a negative amount records money already repaid (e.g. before go-live).
     */
    public function recordAdjustment(Funder $funder, float $signedAmount, string $date, ?string $notes = null): FunderLedgerEntry
    {
        if ($funder->is_owner) {
            throw new InvalidArgumentException('The owner never owes or is owed, so it has no adjustments.');
        }
        $amount = round($signedAmount, 2);
        if ($amount == 0) {
            throw new InvalidArgumentException('Amount must not be zero.');
        }

        return FunderLedgerEntry::create([
            'funder_id' => $funder->id, 'type' => FunderLedgerEntry::TYPE_ADJUSTMENT, 'amount' => $amount, 'date' => $date,
            'cash_account_id' => null, 'notes' => $notes,
        ]);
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
