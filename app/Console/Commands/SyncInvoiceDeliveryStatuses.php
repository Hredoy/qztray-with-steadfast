<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Services\CarrybeeCourierService;
use App\Services\PathaoCourierService;
use Illuminate\Console\Command;
use SabitAhmad\SteadFast\Exceptions\SteadfastException;
use SabitAhmad\SteadFast\SteadFast;

class SyncInvoiceDeliveryStatuses extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'invoices:sync-delivery-status';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check Steadfast for the latest delivery status of every booked invoice and update it.';

    /**
     * Delivery statuses that will never change again, so they no longer need checking.
     */
    private const TERMINAL_STATUSES = ['delivered', 'partial_delivered', 'cancelled'];

    public function handle(SteadFast $steadfast, PathaoCourierService $pathao, CarrybeeCourierService $carrybee): int
    {
        [$updated, $failed] = $this->syncSteadfast($steadfast);
        [$pathaoUpdated, $pathaoFailed] = $this->syncPathao($pathao);
        [$carrybeeUpdated, $carrybeeFailed] = $this->syncCarrybee($carrybee);

        $this->info("Done. Updated: {$updated} steadfast / {$pathaoUpdated} pathao / {$carrybeeUpdated} carrybee. Failed: {$failed} steadfast / {$pathaoFailed} pathao / {$carrybeeFailed} carrybee.");

        return self::SUCCESS;
    }

    private function syncSteadfast(SteadFast $steadfast): array
    {
        $invoices = Invoice::query()
            ->where('delivery_type', 2)
            ->where('courier', 'steadfast')
            ->whereNotNull('stead_fast_id')
            ->where(function ($query) {
                $query->whereNull('delivery_status')
                    ->orWhereNotIn('delivery_status', self::TERMINAL_STATUSES);
            })
            ->get();

        $this->info("Checking Steadfast delivery status for {$invoices->count()} invoice(s)...");

        $updated = 0;
        $failed = 0;

        foreach ($invoices as $invoice) {
            try {
                $response = $steadfast->checkStatusByConsignmentId((int) $invoice->stead_fast_id);

                if (! $response->isSuccessful()) {
                    $failed++;

                    continue;
                }

                $previousStatus = $invoice->delivery_status;

                $invoice->delivery_status = $response->delivery_status;
                $invoice->delivery_status_checked_at = now();

                if ($previousStatus !== $response->delivery_status) {
                    $invoice->tracking_logs = [
                        ...($invoice->tracking_logs ?? []),
                        [
                            'status' => $response->delivery_status,
                            'message' => $response->getStatusDescription(),
                            'checked_at' => now()->toIso8601String(),
                        ],
                    ];
                }

                $invoice->save();
                $updated++;
            } catch (SteadfastException $e) {
                $failed++;
                $this->warn("Invoice #{$invoice->invoice_id}: {$e->getMessage()}");
            }
        }

        return [$updated, $failed];
    }

    private function syncPathao(PathaoCourierService $pathao): array
    {
        if (! $pathao->configured()) {
            return [0, 0];
        }

        $invoices = Invoice::query()
            ->where('courier', 'pathao')
            ->whereNotNull('pathao_consignment_id')
            ->where(function ($query) {
                $query->whereNull('delivery_status')
                    ->orWhereNotIn('delivery_status', self::TERMINAL_STATUSES);
            })
            ->get();

        $this->info("Checking Pathao delivery status for {$invoices->count()} invoice(s)...");

        $updated = 0;
        $failed = 0;

        foreach ($invoices as $invoice) {
            try {
                $info = $pathao->orderInfo($invoice->pathao_consignment_id);
                $status = $info['order_status'] ?? null;

                if (! $status) {
                    $failed++;

                    continue;
                }

                $previousStatus = $invoice->delivery_status;

                $invoice->delivery_status = $status;
                $invoice->delivery_status_checked_at = now();

                if ($previousStatus !== $status) {
                    $invoice->tracking_logs = [
                        ...($invoice->tracking_logs ?? []),
                        ['status' => $status, 'checked_at' => now()->toIso8601String()],
                    ];
                }

                $invoice->save();
                $updated++;
            } catch (\Throwable $e) {
                $failed++;
                $this->warn("Invoice #{$invoice->invoice_id}: {$e->getMessage()}");
            }
        }

        return [$updated, $failed];
    }

    private function syncCarrybee(CarrybeeCourierService $carrybee): array
    {
        if (! $carrybee->configured()) {
            return [0, 0];
        }

        $invoices = Invoice::query()
            ->where('courier', 'carrybee')
            ->whereNotNull('carrybee_consignment_id')
            ->where(function ($query) {
                $query->whereNull('delivery_status')
                    ->orWhereNotIn('delivery_status', self::TERMINAL_STATUSES);
            })
            ->get();

        $this->info("Checking Carrybee delivery status for {$invoices->count()} invoice(s)...");

        $updated = 0;
        $failed = 0;

        foreach ($invoices as $invoice) {
            try {
                $info = $carrybee->orderInfo($invoice->carrybee_consignment_id);
                $status = $info['transfer_status'] ?? null;

                if (! $status) {
                    $failed++;

                    continue;
                }

                $previousStatus = $invoice->delivery_status;

                $invoice->delivery_status = $status;
                $invoice->delivery_status_checked_at = now();

                if ($previousStatus !== $status) {
                    $invoice->tracking_logs = [
                        ...($invoice->tracking_logs ?? []),
                        ['status' => $status, 'checked_at' => now()->toIso8601String()],
                    ];
                }

                $invoice->save();
                $updated++;
            } catch (\Throwable $e) {
                $failed++;
                $this->warn("Invoice #{$invoice->invoice_id}: {$e->getMessage()}");
            }
        }

        return [$updated, $failed];
    }
}
