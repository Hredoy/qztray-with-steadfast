<?php

namespace App\Services\Customers;

use App\Models\Customer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Day 69: customers sharing a phone are usually the same person typed twice. This lists them and folds one record
 * into another: every row that points at the duplicate (invoices, order notes, quotations, ledger, pre-order demand,
 * promotion redemptions, addresses) moves to the kept customer, credit balances add up, and the duplicate is deleted.
 */
class CustomerMerge
{
    /** Tables with a customer_id column that simply re-point to the kept customer. */
    private const REPOINT = ['invoices', 'order_notes', 'sale_quotations', 'customer_ledger', 'preorder_demands', 'promotion_redemptions', 'sale_returns', 'invoice_payments'];

    public function __construct(private CustomerStats $stats) {}

    /** @return Collection<int, Collection<int, Customer>> groups of 2+ customers with the same phone key, biggest spender first */
    public function duplicates(): Collection
    {
        $keys = Customer::whereNotNull('phone_key')->select('phone_key')->groupBy('phone_key')->havingRaw('COUNT(*) > 1')->pluck('phone_key');

        return Customer::whereIn('phone_key', $keys)->orderBy('phone_key')->orderByDesc('orders_count')->orderBy('id')->get()->groupBy('phone_key')->values();
    }

    public function merge(Customer $keep, Customer $drop): Customer
    {
        if ($keep->id === $drop->id) {
            throw ValidationException::withMessages(['merge' => 'Pick two different customers.']);
        }

        return DB::transaction(function () use ($keep, $drop) {
            $keep = Customer::whereKey($keep->id)->lockForUpdate()->firstOrFail();
            $drop = Customer::whereKey($drop->id)->lockForUpdate()->firstOrFail();

            foreach (self::REPOINT as $table) {
                Schema::hasColumn($table, 'customer_id') && DB::table($table)->where('customer_id', $drop->id)->update(['customer_id' => $keep->id]);
            }
            // Addresses: keep distinct text only.
            $have = $keep->addresses()->pluck('address')->map(fn ($a) => mb_strtolower(trim($a)))->all();
            foreach ($drop->addresses as $a) {
                if (in_array(mb_strtolower(trim($a->address)), $have, true)) {
                    $a->delete();
                } else {
                    $a->update(['customer_id' => $keep->id]);
                    $have[] = mb_strtolower(trim($a->address));
                }
            }

            $keep->forceFill([
                'credit_balance' => round((float) $keep->credit_balance + (float) $drop->credit_balance, 2),
                'customer_group_id' => $keep->customer_group_id ?? $drop->customer_group_id,
                'email' => $keep->email ?: $drop->email,
                'notes' => trim(collect([$keep->notes, $drop->notes ? "[merged from {$drop->code}] {$drop->notes}" : null])->filter()->implode("\n")) ?: null,
            ])->save();

            // Ledger balances carry no running state besides balance_after, so recompute it for the combined history.
            $this->rebuildLedgerBalances($keep->id);
            $drop->delete();
            $this->stats->refresh($keep);

            return $keep->fresh();
        });
    }

    private function rebuildLedgerBalances(int $customerId): void
    {
        $balance = 0.0;
        foreach (DB::table('customer_ledger')->where('customer_id', $customerId)->orderBy('created_at')->orderBy('id')->get(['id', 'debit', 'credit']) as $row) {
            $balance = round($balance + (float) $row->debit - (float) $row->credit, 2);
            DB::table('customer_ledger')->where('id', $row->id)->update(['balance_after' => $balance]);
        }
    }
}
