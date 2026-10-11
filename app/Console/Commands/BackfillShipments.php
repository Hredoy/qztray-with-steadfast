<?php

namespace App\Console\Commands;

use App\Models\Courier;
use App\Models\Invoice;
use App\Models\Shipment;
use Illuminate\Console\Command;

class BackfillShipments extends Command
{
    protected $signature = 'erp:backfill-shipments {--dry-run : Report only} {--apply : Write shipments}';

    protected $description = 'Create one shipment per invoice that has a courier booking id (idempotent, never edits invoices).';

    public function handle(): int
    {
        if ($this->option('dry-run') === $this->option('apply')) {
            $this->error('Pass exactly one of --dry-run or --apply.');

            return self::INVALID;
        }

        $couriers = Courier::pluck('id', 'code');
        $counts = [];
        $created = 0;

        Invoice::query()->orderBy('id')->each(function (Invoice $inv) use ($couriers, &$counts, &$created) {
            // Legacy precedence mirrors InvoiceController::refreshTracking.
            [$code, $consignment, $meta] = match (true) {
                $inv->courier === 'pathao' && $inv->pathao_consignment_id => ['pathao', $inv->pathao_consignment_id, $inv->pathao_meta],
                $inv->courier === 'carrybee' && $inv->carrybee_consignment_id => ['carrybee', $inv->carrybee_consignment_id, $inv->carrybee_meta],
                (bool) $inv->stead_fast_id => ['steadfast', $inv->stead_fast_id, null],
                default => [null, null, null],
            };
            if (! $code || ! isset($couriers[$code])) {
                return;
            }

            $status = Shipment::statusFromDelivery($inv->delivery_status);
            $key = ['invoice_id' => $inv->id, 'courier_id' => $couriers[$code], 'consignment_id' => (string) $consignment];
            $counts[$status] = ($counts[$status] ?? 0) + 1;

            if (Shipment::where($key)->exists()) {
                return;
            }
            $created++;
            if ($this->option('apply')) {
                Shipment::create($key + [
                    'tracking_code' => (string) $consignment,
                    'status' => $status,
                    'cod_amount' => (float) $inv->cod,
                    'cost' => $meta['delivery_fee'] ?? null,
                    'payload' => ['backfilled' => true, 'delivery_status' => $inv->delivery_status, 'meta' => $meta],
                    'booked_at' => $inv->created_at,
                ]);
            }
        });

        ksort($counts);
        $this->info(($this->option('apply') ? 'Created ' : 'Would create ')."{$created} shipments. By status: ".json_encode($counts));

        return self::SUCCESS;
    }
}
