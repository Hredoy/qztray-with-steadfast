<?php

namespace App\Console\Commands;

use App\Models\CustomerLedgerEntry;
use App\Models\Invoice;
use App\Services\CustomerLedgerService;
use Illuminate\Console\Command;

class BackfillCustomerLedger extends Command
{
    protected $signature = 'erp:backfill-customer-ledger {--dry-run : Report only} {--apply : Write ledger entries} {--assume-delivered-cod-paid : Also add legacy delivered invoices as sale + COD collected (net zero). Default off: legacy COD collection is unknown.}';

    protected $description = 'Build customer_ledger sale/payment entries from existing invoices (idempotent, never edits invoices). Legacy invoices are skipped unless --assume-delivered-cod-paid.';

    public function handle(CustomerLedgerService $ledger): int
    {
        if ($this->option('dry-run') === $this->option('apply')) {
            $this->error('Pass exactly one of --dry-run or --apply.');

            return self::INVALID;
        }

        $apply = $this->option('apply');
        $assume = $this->option('assume-delivered-cod-paid');
        $sales = $payments = $skippedLegacy = 0;

        Invoice::with('customer')->whereNotNull('customer_id')->where('grand_total', '>', 0)->orderBy('id')->each(function (Invoice $inv) use ($ledger, $apply, $assume, &$sales, &$payments, &$skippedLegacy) {
            $legacy = $inv->stock_state === 'legacy';
            if ($legacy && (! $assume || ! in_array(strtolower((string) $inv->delivery_status), ['delivered', 'partial_delivered'], true))) {
                $skippedLegacy++;

                return;
            }
            if (CustomerLedgerEntry::where(['ref_type' => 'invoice', 'ref_id' => $inv->id, 'type' => 'sale'])->exists()) {
                return;
            }
            $sales++;
            $apply && $ledger->postSale($inv);

            if ($legacy) {
                $payments++;
                $apply && $ledger->post($inv->customer, 'payment', 0, (float) $inv->grand_total, 'invoice', $inv->id, $inv->invoice_id.' (assumed COD collected)', $inv->created_at);

                return;
            }
            foreach ($inv->payments()->where('type', 'payment')
                // Paid from advance: the advance already credited the ledger.
                ->where(fn ($q) => $q->whereNull('method')->orWhere('method', '!=', 'advance'))->orderBy('id')->get() as $p) {
                $payments++;
                $apply && $ledger->postPayment($inv, $p);
            }
        });

        $this->info(($apply ? 'Applied' : 'Dry run').": {$sales} sale entries, {$payments} payment entries, {$skippedLegacy} legacy invoices skipped.");

        return self::SUCCESS;
    }
}
