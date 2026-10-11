<?php

namespace App\Services\Purchasing;

use App\Models\PurchaseImport;
use App\Models\PurchasePayment;
use App\Models\PurchaseReturn;
use App\Models\Supplier;

/** Read-only supplier ledger: balance = purchases - payments - returns (positive = we owe the supplier). */
class SupplierStatementService
{
    /** @return array{opening: float, rows: array<int, array>, closing: float, from: ?string, to: ?string} */
    public function build(Supplier $supplier, ?string $from = null, ?string $to = null): array
    {
        $entries = [];
        $purchases = PurchaseImport::where('supplier_id', $supplier->id)->where('status', '!=', 'cancelled')->get();
        foreach ($purchases as $p) {
            $entries[] = ['date' => ($p->invoice_date ?? $p->created_at)->toDateString(), 'sort' => 0, 'type' => 'purchase',
                'ref' => $p->invoice_number ?? "#{$p->id}", 'debit' => (float) $p->total_amount, 'credit' => 0.0];
        }
        $payments = PurchasePayment::where('supplier_id', $supplier->id)->get();
        foreach ($payments as $p) {
            $entries[] = ['date' => $p->paid_at->toDateString(), 'sort' => 1, 'type' => 'payment',
                'ref' => $p->reference ?: ($p->method ?? "#{$p->id}"), 'debit' => 0.0, 'credit' => (float) $p->amount];
        }
        foreach (PurchaseReturn::where('supplier_id', $supplier->id)->get() as $r) {
            $entries[] = ['date' => $r->returned_at->toDateString(), 'sort' => 1, 'type' => 'return',
                'ref' => $r->number, 'debit' => 0.0, 'credit' => (float) $r->total];
        }
        // Amounts marked paid directly on a purchase (pre-ledger data) with no payment row.
        $direct = round((float) $purchases->sum('amount_paid') - (float) $payments->sum('amount'), 2);
        if ($direct > 0) {
            $entries[] = ['date' => '0000-01-01', 'sort' => 1, 'type' => 'prior_paid', 'ref' => '', 'debit' => 0.0, 'credit' => $direct];
        }

        usort($entries, fn ($a, $b) => [$a['date'], $a['sort']] <=> [$b['date'], $b['sort']]);

        $opening = 0.0;
        $rows = [];
        $balance = 0.0;
        foreach ($entries as $e) {
            $balance = round($balance + $e['debit'] - $e['credit'], 2);
            if ($from && $e['date'] < $from) {
                $opening = $balance;

                continue;
            }
            if ($to && $e['date'] > $to) {
                continue;
            }
            $rows[] = $e + ['balance' => $balance];
        }
        $closing = $rows ? end($rows)['balance'] : $opening;

        return compact('opening', 'rows', 'closing', 'from', 'to');
    }
}
