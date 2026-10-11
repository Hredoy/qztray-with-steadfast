<?php

namespace App\Services\Purchasing;

use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use App\Models\PurchaseImportItem;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * One-off cleanup of legacy purchase lines: delivery/shipping/carton lines become purchase_costs
 * (landed cost) and real unlinked products can be linked to a variant. Purchase totals / amount_paid / due
 * are never touched and no stock is moved (ledger stock is already reconciled by erp:import-ledger).
 * Idempotent: converted lines are deleted, linked lines are no longer "unlinked".
 */
class PurchaseLineCleanupService
{
    /** name pattern => purchase_costs type (first match wins) */
    private const CHARGES = [
        '/deliver|courier/i' => 'bd_to_local_delivery',
        '/shipping|freight/i' => 'china_to_bd_freight',
        '/carton/i' => 'other',
    ];

    public const COLUMNS = ['purchase_id', 'item_id', 'action', 'name', 'amount', 'cost_type', 'variant_id', 'before_unit_cost', 'after_unit_cost', 'before_last_cost', 'after_last_cost'];

    /**
     * Run the cleanup. $apply=false executes everything then rolls back, so the preview is exactly what apply does.
     *
     * @param  array<int,int>  $links  purchase_import_item id => product_variant id
     * @return array<int, array<string, mixed>> preview rows (keys = COLUMNS)
     */
    public function run(bool $apply, array $links = []): array
    {
        $rows = [];
        DB::beginTransaction();
        try {
            $unlinked = PurchaseImportItem::whereNull('product_variant_id')->whereNull('product_id')->orderBy('id')->get();
            $byPurchase = $unlinked->groupBy('purchase_import_id');

            foreach ($byPurchase as $purchaseId => $items) {
                $import = PurchaseImport::find($purchaseId);
                $touched = $items->filter(fn ($i) => $this->costType($i) || isset($links[$i->id]));
                if (! $import || $touched->isEmpty()) {
                    foreach ($items as $i) {
                        $rows[] = $this->row($purchaseId, $i, 'needs_link');
                    }

                    continue;
                }

                $beforeUnit = $import->landedUnitCosts();
                $variantCost = $import->items()->pluck('product_variant_id')->filter()->unique()
                    ->mapWithKeys(fn ($id) => [$id => (float) ProductVariant::find($id)?->last_cost]);

                $new = [];
                foreach ($items as $i) {
                    if ($type = $this->costType($i)) {
                        $import->purchaseCosts()->create([
                            'type' => $type, 'amount' => (float) $i->total_cost,
                            'notes' => "Converted from purchase line #{$i->id}: {$i->product_name}",
                        ]);
                        $new[] = $this->row($purchaseId, $i, 'convert_to_cost') + ['cost_type' => $type];
                        $i->delete();
                    } elseif (isset($links[$i->id])) {
                        $variant = ProductVariant::findOrFail($links[$i->id]);
                        $i->update(['product_id' => $variant->product_id, 'product_variant_id' => $variant->id]);
                        $new[] = $this->row($purchaseId, $i, 'link') + ['variant_id' => $variant->id, 'before_last_cost' => (float) $variant->last_cost];
                    } else {
                        $rows[] = $this->row($purchaseId, $i, 'needs_link');
                    }
                }

                $import->refresh();
                $afterUnit = $import->landedUnitCosts();
                if ($import->received_at || $import->status === 'received') {
                    $import->applyLandedCosts();
                }

                foreach ($new as $r) {
                    if ($r['action'] === 'link') {
                        $r['before_unit_cost'] = round($beforeUnit[$r['item_id']] ?? 0, 2);
                        $r['after_unit_cost'] = round($afterUnit[$r['item_id']] ?? 0, 2);
                        $r['after_last_cost'] = (float) ProductVariant::find($r['variant_id'])->last_cost;
                    }
                    $rows[] = $r;
                }
                // Items that were already linked: show how their landed cost moves.
                foreach ($import->items()->get() as $item) {
                    $b = round($beforeUnit[$item->id] ?? 0, 2);
                    $a = round($afterUnit[$item->id] ?? 0, 2);
                    if ($b !== $a && ! collect($new)->contains('item_id', $item->id)) {
                        $rows[] = $this->row($purchaseId, $item, 'recost') + [
                            'variant_id' => $item->product_variant_id, 'before_unit_cost' => $b, 'after_unit_cost' => $a,
                            'before_last_cost' => $variantCost[$item->product_variant_id] ?? null,
                            'after_last_cost' => $item->product_variant_id ? (float) ProductVariant::find($item->product_variant_id)?->last_cost : null,
                        ];
                    }
                }
            }

            foreach ($links as $itemId => $_) {
                if (! $unlinked->contains('id', $itemId)) {
                    throw new InvalidArgumentException("Line #{$itemId} is not an unlinked purchase line.");
                }
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        $apply ? DB::commit() : DB::rollBack();

        return array_map(fn ($r) => array_merge(array_fill_keys(self::COLUMNS, null), $r), $rows);
    }

    public function csv(array $rows): string
    {
        $fh = fopen('php://temp', 'w+');
        fputcsv($fh, self::COLUMNS);
        foreach ($rows as $r) {
            fputcsv($fh, array_map(fn ($c) => $r[$c], self::COLUMNS));
        }
        rewind($fh);

        return stream_get_contents($fh);
    }

    private function costType(PurchaseImportItem $i): ?string
    {
        foreach (self::CHARGES as $pattern => $type) {
            if (preg_match($pattern, $i->product_name)) {
                return $type;
            }
        }

        return null;
    }

    private function row(int $purchaseId, PurchaseImportItem $i, string $action): array
    {
        return ['purchase_id' => $purchaseId, 'item_id' => $i->id, 'action' => $action, 'name' => $i->product_name, 'amount' => (float) $i->total_cost];
    }
}
