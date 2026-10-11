<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use App\Models\PurchaseImportItem;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Receives a purchase: find/create product+variant, write cost, move stock via InventoryService. Idempotent via received_at. */
class PurchaseReceivingService
{
    public function __construct(private InventoryService $inventory, private CostService $costs) {}

    public function isReceived(PurchaseImport $import): bool
    {
        return $import->received_at !== null || $import->status === 'confirmed';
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
                $this->costs->setLastCost($variant, $cost, 'purchase', $import, $user, (int) $item->quantity);
                $this->inventory->move($variant, 'purchase', (int) $item->quantity, ['purchase', $import->id], $cost);
            }

            $import->update(['status' => 'confirmed', 'received_at' => now()]);
        });
    }

    private function findOrCreateProduct(string $name, ?string $sku, ?string $variantName): Product
    {
        if ($sku && ! $variantName && ($product = Product::where('sku', $sku)->first())) {
            return $product;
        }

        return Product::whereRaw('LOWER(name) = ?', [strtolower($name)])->first()
            ?? Product::create(['name' => $name, 'sku' => (! $variantName && $sku) ? $sku : null]);
    }

    private function findOrCreateVariant(Product $product, ?string $variantName, ?string $sku, float $costPrice): ProductVariant
    {
        if ($sku && ($variant = ProductVariant::where('sku', $sku)->first())) {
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
