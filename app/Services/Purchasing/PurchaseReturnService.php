<?php

namespace App\Services\Purchasing;

use App\Exceptions\InsufficientStock;
use App\Models\PurchaseImport;
use App\Models\PurchaseImportItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\User;
use App\Services\IdGenerateService;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseReturnService
{
    public function __construct(private InventoryService $inventory, private IdGenerateService $ids) {}

    /** Units of this line still returnable (purchased - already returned). */
    public function returnable(PurchaseImportItem $item): int
    {
        return max(0, (int) $item->quantity - (int) PurchaseReturnItem::where('purchase_import_item_id', $item->id)->sum('quantity'));
    }

    /**
     * Return goods to the supplier. All-or-nothing: if any line lacks stock, nothing is written.
     * The returned value credits the supplier: it first reduces the purchase's due, any excess shows
     * as a negative supplier balance on the statement.
     *
     * @param  array<int,int>  $qtyByItem  purchase_import_item id => quantity (zeros ignored)
     */
    public function create(PurchaseImport $purchase, array $qtyByItem, string $returnedAt, ?string $notes = null, ?User $user = null): PurchaseReturn
    {
        $qtyByItem = array_filter(array_map('intval', $qtyByItem), fn ($q) => $q > 0);
        if (! $qtyByItem) {
            throw ValidationException::withMessages(['items' => 'Enter a quantity to return.']);
        }
        if (! $purchase->supplier_id) {
            throw ValidationException::withMessages(['purchase' => 'This purchase has no supplier to credit.']);
        }

        return DB::transaction(function () use ($purchase, $qtyByItem, $returnedAt, $notes, $user) {
            $purchase = PurchaseImport::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($purchase->received_at === null && $purchase->status !== 'received') {
                throw ValidationException::withMessages(['purchase' => 'Only received purchases can be returned.']);
            }

            $return = PurchaseReturn::create([
                'number' => $this->ids->generateNextPurchaseReturnNo(), 'supplier_id' => $purchase->supplier_id,
                'purchase_import_id' => $purchase->id, 'returned_at' => $returnedAt, 'notes' => $notes, 'user_id' => $user?->id,
            ]);

            $total = 0.0;
            foreach ($qtyByItem as $itemId => $qty) {
                $item = $purchase->items()->whereKey($itemId)->first();
                if (! $item || ! $item->product_variant_id) {
                    throw ValidationException::withMessages(["items.$itemId" => 'Line not found or not linked to a product.']);
                }
                if ($qty > $this->returnable($item)) {
                    throw ValidationException::withMessages(["items.$itemId" => "Cannot return more than {$this->returnable($item)} unit(s) of {$item->product_name}."]);
                }
                try {
                    $this->inventory->move($item->variant, 'purchase_return', -$qty, ['purchase_return', $return->id], (float) $item->unit_cost, "Return {$return->number}");
                } catch (InsufficientStock $e) {
                    throw ValidationException::withMessages(["items.$itemId" => "Not enough stock to return {$qty} of {$item->product_name} (available {$e->available})."]);
                }
                $line = round($qty * (float) $item->unit_cost, 2);
                $return->items()->create(['purchase_import_item_id' => $item->id, 'product_variant_id' => $item->product_variant_id, 'quantity' => $qty, 'unit_cost' => $item->unit_cost, 'total' => $line]);
                $total += $line;
            }

            $applied = min((float) $purchase->due, $total);
            $purchase->update(['due' => (float) $purchase->due - $applied]);
            $return->update(['total' => $total, 'credit_applied' => $applied]);

            return $return;
        });
    }
}
