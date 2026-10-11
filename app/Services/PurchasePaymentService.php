<?php

namespace App\Services;

use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\PurchaseImport;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;

class PurchasePaymentService
{
    public function __construct(private CashLedgerService $ledger) {}

    /**
     * Record one lump-sum payment against several of a supplier's due invoices,
     * auto-allocating oldest-invoice-first until the amount is exhausted. Any
     * leftover or shortfall against the total actually due is recorded against
     * the last invoice touched rather than silently absorbed.
     */
    public function recordBulkPayment(Supplier $supplier, array $purchaseImportIds, float $amount, ?string $method, string $paidAt, ?string $notes, ?CashAccount $cashAccount = null, ?string $reference = null): PurchasePayment
    {
        return DB::transaction(function () use ($supplier, $purchaseImportIds, $amount, $method, $paidAt, $notes, $cashAccount, $reference) {
            $payment = PurchasePayment::create([
                'supplier_id' => $supplier->id,
                'cash_account_id' => $cashAccount?->id,
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
                'paid_at' => $paidAt,
                'notes' => $notes,
            ]);

            if ($cashAccount) {
                $this->ledger->post($cashAccount, CashLedgerEntry::SOURCE_PURCHASE_PAYMENT, $payment->id, -$amount);
            }

            $imports = PurchaseImport::whereIn('id', $purchaseImportIds)
                ->where('supplier_id', $supplier->id)
                ->orderBy('invoice_date')
                ->orderBy('id')
                ->get();

            $remaining = $amount;
            $lastImport = null;

            foreach ($imports as $import) {
                if ($remaining <= 0) {
                    break;
                }

                $due = (float) $import->due;
                $allocate = min($due, $remaining);

                if ($allocate > 0) {
                    $payment->allocations()->create([
                        'purchase_import_id' => $import->id,
                        'allocated_amount' => $allocate,
                    ]);

                    $import->update([
                        'amount_paid' => (float) $import->amount_paid + $allocate,
                        'due' => $due - $allocate,
                    ]);

                    $remaining -= $allocate;
                }

                $lastImport = $import;
            }

            // Shortfall (amount < total due) or leftover (amount > total due) —
            // book the difference explicitly against the last invoice touched.
            if (abs($remaining) > 0.001 && $lastImport) {
                $lastImport->refresh();
                $lastImport->update([
                    'amount_paid' => (float) $lastImport->amount_paid + $remaining,
                    'due' => (float) $lastImport->due - $remaining,
                ]);
            }

            return $payment;
        });
    }
}
