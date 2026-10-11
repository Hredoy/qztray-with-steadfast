<?php

namespace App\Services\Finance;

use App\Models\CapitalTransaction;
use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\OpeningBatch;
use App\Models\Supplier;
use App\Services\CashLedgerService;
use App\Services\PurchasePaymentService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Payload: ['accounts' => [{name,type,opening_balance}], 'capital' => [{account,type,amount,date,investor?,notes?}],
 *           'supplier_payments' => [{supplier,account,amount,paid_at,method?,notes?}]]. Rows may carry '_row' for error messages.
 */
class OpeningBalanceService
{
    private const TYPES = ['cash_in_hand', 'bank', 'mobile_banking'];

    public function __construct(private CashLedgerService $ledger, private PurchasePaymentService $payments) {}

    /** @return list<string> human-readable errors; empty = safe to apply. Writes nothing. */
    public function validate(array $p): array
    {
        $errors = [];
        $err = function (string $sheet, array $r, string $msg) use (&$errors) {
            $errors[] = "{$sheet} row ".($r['_row'] ?? '?').": {$msg}";
        };
        $accounts = [];
        foreach (CashAccount::pluck('name') as $n) {
            $accounts[mb_strtolower($n)] = true;
        }
        $known = function ($r, $k) use (&$accounts) {
            return isset($accounts[mb_strtolower(trim((string) ($r[$k] ?? '')))]);
        };

        foreach ($p['accounts'] ?? [] as $r) {
            $name = trim((string) ($r['name'] ?? ''));
            if ($name === '') {
                $err('Accounts', $r, 'name is required');
            }
            if (! in_array($r['type'] ?? null, self::TYPES, true)) {
                $err('Accounts', $r, 'type must be one of '.implode(', ', self::TYPES));
            }
            if (! is_numeric($r['opening_balance'] ?? 0) || (float) ($r['opening_balance'] ?? 0) < 0) {
                $err('Accounts', $r, 'opening_balance must be a number >= 0');
            }
            $accounts[mb_strtolower($name)] = true;
        }

        foreach ($p['capital'] ?? [] as $r) {
            if (! $known($r, 'account')) {
                $err('Capital', $r, 'unknown account "'.($r['account'] ?? '').'"');
            }
            if (! in_array($r['type'] ?? null, ['deposit', 'withdrawal'], true)) {
                $err('Capital', $r, 'type must be deposit or withdrawal');
            }
            if (! is_numeric($r['amount'] ?? null) || (float) $r['amount'] <= 0) {
                $err('Capital', $r, 'amount must be a number > 0');
            }
            if (! $this->isDate($r['date'] ?? null)) {
                $err('Capital', $r, 'date must be YYYY-MM-DD');
            }
        }

        $due = [];
        foreach ($p['supplier_payments'] ?? [] as $r) {
            $supplier = Supplier::whereRaw('lower(name) = ?', [mb_strtolower(trim((string) ($r['supplier'] ?? '')))])->first();
            if (! $supplier) {
                $err('SupplierPayments', $r, 'unknown supplier "'.($r['supplier'] ?? '').'"');
            }
            if (! $known($r, 'account')) {
                $err('SupplierPayments', $r, 'unknown account "'.($r['account'] ?? '').'"');
            }
            if (! is_numeric($r['amount'] ?? null) || (float) $r['amount'] <= 0) {
                $err('SupplierPayments', $r, 'amount must be a number > 0');
            } elseif ($supplier) {
                $due[$supplier->id] ??= $supplier->totalDue();
                if ((float) $r['amount'] > $due[$supplier->id] + 0.001) {
                    $err('SupplierPayments', $r, "amount exceeds supplier due ({$due[$supplier->id]})");
                }
                $due[$supplier->id] -= (float) $r['amount'];
            }
            if (! $this->isDate($r['paid_at'] ?? null)) {
                $err('SupplierPayments', $r, 'paid_at must be YYYY-MM-DD');
            }
        }

        return $errors;
    }

    /** Applies the payload once per $batchId; a repeat call is a no-op returning the original batch. */
    public function apply(string $batchId, array $p): OpeningBatch
    {
        if ($existing = OpeningBatch::where('batch_id', $batchId)->first()) {
            return $existing;
        }
        if ($errors = $this->validate($p)) {
            throw new InvalidArgumentException(implode("\n", $errors));
        }

        return DB::transaction(function () use ($batchId, $p) {
            $find = fn (string $n) => CashAccount::whereRaw('lower(name) = ?', [mb_strtolower(trim($n))])->first();

            foreach ($p['accounts'] ?? [] as $r) {
                $open = round((float) ($r['opening_balance'] ?? 0), 2);
                $acc = $find($r['name']) ?? CashAccount::create(['name' => trim($r['name']), 'type' => $r['type'], 'opening_balance' => $open, 'current_balance' => 0]);
                if ($open > 0) {
                    $this->ledger->post($acc, CashLedgerEntry::SOURCE_OPENING, $acc->id, $open);
                }
            }

            foreach ($p['capital'] ?? [] as $r) {
                $acc = $find($r['account']);
                $amount = round((float) $r['amount'], 2);
                $note = trim(($r['investor'] ?? '') !== '' ? 'Investor: '.$r['investor'].'. '.($r['notes'] ?? '') : ($r['notes'] ?? '')) ?: 'Opening capital';
                $capital = CapitalTransaction::create(['cash_account_id' => $acc->id, 'type' => $r['type'], 'amount' => $amount, 'date' => $r['date'], 'notes' => $note]);
                $this->ledger->post($acc, CashLedgerEntry::SOURCE_CAPITAL, $capital->id, $r['type'] === 'deposit' ? $amount : -$amount);
            }

            foreach ($p['supplier_payments'] ?? [] as $r) {
                $supplier = Supplier::whereRaw('lower(name) = ?', [mb_strtolower(trim($r['supplier']))])->firstOrFail();
                $ids = $supplier->purchaseImports()->where('due', '>', 0)->pluck('id')->all();
                $this->payments->recordBulkPayment($supplier, $ids, round((float) $r['amount'], 2), $r['method'] ?? null, $r['paid_at'], $r['notes'] ?? "Opening payment (batch {$batchId})", $find($r['account']));
            }

            return OpeningBatch::create(['batch_id' => $batchId, 'payload' => $p, 'applied_at' => now()]);
        });
    }

    private function isDate(mixed $v): bool
    {
        return is_string($v) && (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4));
    }
}
