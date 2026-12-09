<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use App\Models\PurchaseImportItem;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Funding\FunderTagging;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Receives a purchase: find/create product+variant, write cost, move stock via InventoryService. Idempotent via received_at. */
class PurchaseReceivingService
{
    public function __construct(private InventoryService $inventory, private CostService $costs) {}

    public function isReceived(PurchaseImport $import): bool
    {
        return $import->received_at !== null || $import->status === 'received';
    }

    /**
     * @param  array<int, array>  $items  validated rows (id < 0 = new manual row)
     * @param  bool  $landed  true: cost includes the value share of extra costs (web); false: plain unit cost (mobile)
     */
    public function receive(PurchaseImport $import, array $items, ?User $user = null, bool $landed = true): void
    {
        DB::transaction(function () use ($import, $items, $user, $landed) {
            $locked = PurchaseImport::whereKey($import->id)->lockForUpdate()->firstOrFail();
            if ($this->isReceived($locked)) {
                throw new DomainException('This import has already been confirmed.');
            }

            $received = [];
            foreach ($items as $d) {
                $fields = [
                    'product_name' => $d['product_name'],
                    'variant_name' => $d['variant_name'] ?? null,
                    'sku' => $d['sku'] ?? null,
                    'quantity' => $d['quantity'],
                    'unit_cost' => $d['unit_cost'],
                    'total_cost' => $d['total_cost'],
                ];
                $item = $d['id'] < 0 ? $import->items()->create($fields) : PurchaseImportItem::findOrFail($d['id']);
                $item->update($fields);

                $product = $this->findOrCreateProduct($fields['product_name'], $fields['sku'], $fields['variant_name']);
                $variant = $this->findOrCreateVariant($product, $fields['variant_name'], $fields['sku'], (float) $fields['unit_cost']);
                $item->update(['product_id' => $product->id, 'product_variant_id' => $variant->id]);
                $received[] = [$item, $variant];
            }

            // One cost-history row per item, weighted against stock BEFORE this receipt, so stock moves after.
            $unit = $landed ? $import->landedUnitCosts() : [];
            foreach ($received as [$item, $variant]) {
                $cost = $unit[$item->id] ?? (float) $item->unit_cost;
                $manual = $this->backOutManualStock($variant, $import, $this->manualInitialStock($variant));
                $this->costs->setLastCost($variant, $cost, 'purchase', $import, $user, (int) $item->quantity);
                $this->inventory->move($variant, 'purchase', (int) $item->quantity, ['purchase', $import->id], $cost);
                $this->backOutManualStock($variant, $import, $manual);
                app(\App\Services\Preorder\PreorderReceipts::class)->received($variant, (int) $item->quantity);
            }

            $import->update(['status' => 'received', 'received_at' => now()]);
            app(FunderTagging::class)->tagFromPurchase($import);
            app(\App\Services\Reports\DailySummaryService::class)->touch($import->invoice_date ?? $import->created_at);
        });
    }

    /**
     * Full or partial receipt for a manual purchase. $lines = [['item_id' => int, 'quantity' => int>0]].
     * Same $key twice returns the first receipt untouched (double submit). Cost changes only for
     * lines flagged set_cost (or a variant with no cost yet) and only when the landed cost differs.
     *
     * @throws DomainException cancelled/received purchase, foreign item, over-receive without $allowOver
     */
    public function receiveLines(PurchaseImport $po, array $lines, ?string $key = null, ?User $user = null, bool $allowOver = false): PurchaseReceipt
    {
        return DB::transaction(function () use ($po, $lines, $key, $user, $allowOver) {
            $locked = PurchaseImport::whereKey($po->id)->lockForUpdate()->firstOrFail();
            if ($key && ($dupe = PurchaseReceipt::where('idempotency_key', $key)->where('purchase_import_id', $po->id)->first())) {
                return $dupe;
            }
            if ($locked->status === 'cancelled' || $this->isReceived($locked)) {
                throw new DomainException("This purchase is {$locked->status} and cannot be received.");
            }

            $items = $locked->items()->get()->keyBy('id');
            $received = PurchaseReceiptItem::whereIn('purchase_import_item_id', $items->keys())
                ->selectRaw('purchase_import_item_id as id, SUM(quantity) as qty')->groupBy('purchase_import_item_id')->pluck('qty', 'id');
            $wanted = collect($lines)->filter(fn ($l) => (int) $l['quantity'] > 0);
            if ($wanted->isEmpty()) {
                throw new DomainException('Nothing to receive.');
            }

            foreach ($wanted as $l) {
                $item = $items[$l['item_id']] ?? throw new DomainException('Line does not belong to this purchase.');
                if (! $allowOver && (int) ($received[$item->id] ?? 0) + (int) $l['quantity'] > $item->quantity) {
                    throw new DomainException("Cannot receive more than ordered for {$item->product_name}.");
                }
            }

            $wh = $locked->warehouse_id ? Warehouse::find($locked->warehouse_id) : null;
            $receipt = PurchaseReceipt::create([
                'purchase_import_id' => $locked->id, 'warehouse_id' => $wh?->id, 'received_at' => now(),
                'user_id' => $user?->id, 'idempotency_key' => $key,
            ]);
            $landed = $locked->landedUnitCosts();

            foreach ($wanted as $l) {
                $item = $items[$l['item_id']];
                $qty = (int) $l['quantity'];
                $variant = $item->product_variant_id
                    ? ProductVariant::findOrFail($item->product_variant_id)
                    : $this->findOrCreateVariant($this->findOrCreateProduct($item->product_name, $item->sku, $item->variant_name), $item->variant_name, $item->sku, (float) $item->unit_cost);
                $item->update(['product_variant_id' => $variant->id, 'product_id' => $variant->product_id]);

                $cost = round($landed[$item->id] ?? (float) $item->unit_cost, 2);
                $noCost = $variant->last_cost === null || (float) $variant->last_cost == 0.0;
                $applies = ($item->set_cost || $noCost) && round((float) $variant->last_cost, 2) !== $cost;
                $manual = $this->backOutManualStock($variant, $locked, $this->manualInitialStock($variant));
                // History is weighted against stock BEFORE this receipt, so it is written first.
                if ($applies) {
                    $this->costs->setLastCost($variant, $cost, 'purchase', $locked, $user, $qty);
                }
                $this->inventory->move($variant, 'purchase', $qty, ['purchase', $locked->id], $applies ? $cost : (float) $variant->fresh()->last_cost, "receipt #{$receipt->id}", $wh);
                $this->backOutManualStock($variant, $locked, $manual);
                $receiptItem = $receipt->items()->create(['purchase_import_item_id' => $item->id, 'product_variant_id' => $variant->id, 'quantity' => $qty, 'unit_cost' => $applies ? $cost : $variant->last_cost ?? $cost]);
                app(\App\Services\Preorder\PreorderReceipts::class)->received($variant, $qty, $receiptItem->id, $wh);
                $received[$item->id] = (int) ($received[$item->id] ?? 0) + $qty;
            }

            $done = $items->every(fn ($i) => (int) ($received[$i->id] ?? 0) >= $i->quantity);
            $locked->update($done ? ['status' => 'received', 'received_at' => now()] : ['status' => 'partial']);
            app(FunderTagging::class)->tagFromPurchase($locked);
            app(\App\Services\Reports\DailySummaryService::class)->touch($locked->invoice_date ?? $locked->created_at);

            return $receipt;
        });
    }

    /**
     * Stock added by hand before a variant's first purchase (opening stock / manual adjustment, no reference), per warehouse.
     * Empty once the variant has any purchase movement, so a variant is replaced only once.
     *
     * @return array<int, int> warehouse_id => manual qty
     */
    private function manualInitialStock(ProductVariant $variant): array
    {
        if (DB::table('stock_movements')->where('product_variant_id', $variant->id)->where('type', 'purchase')->exists()) {
            return [];
        }

        return DB::table('stock_movements')->where('product_variant_id', $variant->id)->where('type', 'adjust')
            ->whereNull('ref_type')->where('qty', '>', 0)->selectRaw('warehouse_id, SUM(qty) as qty')->groupBy('warehouse_id')
            ->pluck('qty', 'warehouse_id')->map(fn ($q) => (int) $q)->all();
    }

    /**
     * Backs the manual quantity out so the purchase replaces it instead of adding to it. Sales already made stay deducted,
     * so it takes what the free stock allows now and the rest after the purchase lands (call it before and after the move).
     *
     * @param  array<int, int>  $manual  warehouse_id => qty still to back out
     * @return array<int, int> what is still left to back out
     */
    private function backOutManualStock(ProductVariant $variant, PurchaseImport $po, array $manual): array
    {
        foreach ($manual as $whId => $qty) {
            $level = \App\Models\StockLevel::where('product_variant_id', $variant->id)->where('warehouse_id', $whId)->first();
            $back = min($qty, $level ? max(0, $level->on_hand - $level->reserved) : 0);
            if ($back > 0) {
                $this->inventory->move($variant, 'adjust', -$back, [], null, "Initial manual stock replaced by purchase #{$po->id}", Warehouse::find($whId));
            }
            if ($qty - $back > 0) {
                $manual[$whId] = $qty - $back;
            } else {
                unset($manual[$whId]);
            }
        }

        return $manual;
    }

    private function findOrCreateProduct(string $name, ?string $sku, ?string $variantName): Product
    {
        // Archived (inactive) products are never matched: a product typed again starts a fresh record (see erp:archive-products).
        if ($sku && ! $variantName && ($product = Product::where('sku', $sku)->where('status', '!=', 'inactive')->first())) {
            return $product;
        }

        return Product::whereRaw('LOWER(name) = ?', [strtolower($name)])->where('status', '!=', 'inactive')->first()
            ?? Product::create(['name' => $name, 'sku' => (! $variantName && $sku) ? $sku : null]);
    }

    private function findOrCreateVariant(Product $product, ?string $variantName, ?string $sku, float $costPrice): ProductVariant
    {
        if ($sku && ($variant = ProductVariant::where('sku', $sku)->where('is_active', true)->first())) {
            return $variant;
        }

        $query = $product->variants();
        $variant = $variantName
            ? $query->whereRaw('LOWER(variant_name) = ?', [strtolower($variantName)])->first()
            : $query->whereNull('variant_name')->first();

        if (! $variant) {
            return $product->variants()->create([
                'variant_name' => $variantName, 'sku' => $sku, 'cost_price' => $costPrice, 'sale_price' => 0, 'stock' => 0,
            ]);
        }
        $variant->update(['cost_price' => $costPrice]);

        return $variant;
    }
}
