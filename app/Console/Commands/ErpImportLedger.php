<?php

namespace App\Console\Commands;

use App\Models\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ErpImportLedger extends Command
{
    protected $signature = 'erp:import-ledger {--dry-run : Report what would be written, write nothing}';

    protected $description = 'Build opening stock ledger: purchase movements from confirmed purchases plus an adjustment so on_hand equals legacy stock. Idempotent.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $wh = Warehouse::default();
        $purchases = $adjustments = 0;

        $items = DB::table('purchase_import_items as i')
            ->join('purchase_imports as p', 'p.id', '=', 'i.purchase_import_id')
            ->whereIn('p.status', ['confirmed', 'received'])->whereNotNull('i.product_variant_id')
            ->orderBy('p.invoice_date')->orderBy('i.id')
            ->get(['i.id', 'i.product_variant_id', 'i.quantity', 'i.unit_cost', 'p.invoice_date', 'p.created_at'])
            ->groupBy('product_variant_id');

        DB::transaction(function () use ($dry, $wh, $items, &$purchases, &$adjustments) {
            foreach (DB::table('product_variants')->orderBy('id')->pluck('stock', 'id') as $vid => $stock) {
                $lvl = DB::table('stock_levels')->where(['product_variant_id' => $vid, 'warehouse_id' => $wh->id])->first();
                $onHand = (int) ($lvl->on_hand ?? 0);
                $reserved = (int) ($lvl->reserved ?? 0);
                $rows = [];

                foreach ($items[$vid] ?? [] as $it) {
                    if (DB::table('stock_movements')->where(['ref_type' => 'purchase_import_item', 'ref_id' => $it->id])->exists()) {
                        continue;
                    }
                    $onHand += $it->quantity;
                    $rows[] = $this->row($vid, $wh->id, 'purchase', $it->quantity, $onHand, $reserved, $it->unit_cost, 'purchase_import_item', $it->id, null, $it->invoice_date ? substr($it->invoice_date, 0, 10).' 00:00:00' : $it->created_at);
                    $purchases++;
                }

                // Legacy stock is the truth: reconcile (sold units, over-stock, no purchase) with one adjustment.
                $diff = (int) $stock - $onHand;
                if ($diff !== 0) {
                    $onHand += $diff;
                    $rows[] = $this->row($vid, $wh->id, 'adjustment', $diff, $onHand, $reserved, null, 'legacy_import', $vid, 'Opening reconciliation to legacy stock', now());
                    $adjustments++;
                }

                if ($dry || ! $rows) {
                    continue;
                }
                DB::table('stock_movements')->insert($rows);
                DB::table('stock_levels')->upsert(
                    [['product_variant_id' => $vid, 'warehouse_id' => $wh->id, 'on_hand' => $onHand, 'reserved' => $reserved, 'damaged' => 0, 'created_at' => now(), 'updated_at' => now()]],
                    ['product_variant_id', 'warehouse_id'], ['on_hand', 'updated_at'],
                );
            }
        });

        $this->info(($dry ? '[dry-run] would write ' : 'Wrote ')."{$purchases} purchase and {$adjustments} adjustment movement(s).");

        return self::SUCCESS;
    }

    private function row(int $vid, int $whId, string $type, int $qty, int $onHandAfter, int $reservedAfter, $unitCost, string $refType, int $refId, ?string $reason, $at): array
    {
        return [
            'product_variant_id' => $vid, 'warehouse_id' => $whId, 'type' => $type, 'qty' => $qty,
            'reserved_delta' => 0, 'on_hand_after' => $onHandAfter, 'reserved_after' => $reservedAfter,
            'unit_cost' => $unitCost, 'ref_type' => $refType, 'ref_id' => $refId, 'reason' => $reason,
            'user_id' => null, 'created_at' => $at,
        ];
    }
}
