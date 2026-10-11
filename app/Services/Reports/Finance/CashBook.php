<?php

namespace App\Services\Reports\Finance;

use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Services\Reports\ReportQuery;
use Illuminate\Support\Collection;

/** Every cash movement in the period, per account if you pick one, with money in, money out and the running balance. */
class CashBook extends ReportQuery
{
    public static function key(): string
    {
        return 'finance.cash_book';
    }

    public function title(): string
    {
        return 'Cash book';
    }

    public function group(): string
    {
        return 'finance';
    }

    public function filters(): array
    {
        return [['name' => 'account', 'type' => 'select', 'options' => CashAccount::orderBy('name')->pluck('name')->all()]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'at', 'label' => 'When', 'type' => 'text'],
            ['key' => 'account', 'label' => 'Account', 'type' => 'text'],
            ['key' => 'source', 'label' => 'Source', 'type' => 'text'],
            ['key' => 'in', 'label' => 'Money in', 'type' => 'money', 'sum' => true],
            ['key' => 'out', 'label' => 'Money out', 'type' => 'money', 'sum' => true],
            ['key' => 'balance', 'label' => 'Balance after', 'type' => 'money'],
        ];
    }

    protected function rows(array $f): Collection
    {
        return CashLedgerEntry::query()->join('cash_accounts', 'cash_accounts.id', '=', 'cash_ledger_entries.cash_account_id')
            ->whereBetween('cash_ledger_entries.created_at', $this->bounds($f))
            ->when($f['account'] ?? null, fn ($q, $a) => $q->where('cash_accounts.name', $a))
            ->when($f['q'], fn ($q, $s) => $q->where('cash_ledger_entries.source_type', 'like', "%{$s}%"))
            ->orderBy('cash_ledger_entries.id')->limit(3000)
            ->get(['cash_ledger_entries.*', 'cash_accounts.name as account_name'])
            ->map(fn ($e) => [
                'at' => substr((string) $e->created_at, 0, 16), 'account' => $e->account_name, 'source' => str_replace('_', ' ', $e->source_type).' #'.$e->source_id,
                'in' => (float) $e->amount > 0 ? round((float) $e->amount, 2) : 0, 'out' => (float) $e->amount < 0 ? round(-(float) $e->amount, 2) : 0, 'balance' => round((float) $e->balance_after, 2),
            ]);
    }
}
