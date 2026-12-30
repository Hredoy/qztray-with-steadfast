<?php

namespace App\Services\Reports\Inventory;

use App\Models\InvoiceItem;
use App\Models\PurchaseImport;
use App\Models\PurchaseReceiptItem;
use App\Services\Reports\Profit\ProfitReport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What the stock on the shelf is worth, at cost and at retail price, right now. */
class StockValuation extends InventoryReport
{
    public static function key(): string
    {
        return 'inventory.valuation';
    }

    public function title(): string
    {
        return 'Stock valuation';
    }

    public function usesDates(): bool
    {
        return false;
    }

    /** True while a run is limited to chosen purchase invoices (batch view: purchased vs sold, realized and expected profit). */
    private bool $batch = false;

    public function filters(): array
    {
        return [['name' => 'stock', 'type' => 'select', 'options' => ['in_stock', 'out']], ['name' => 'purchases', 'type' => 'purchases']];
    }

    /** @return list<int> purchase ids from "22,23" or [22, 23] */
    private function purchaseIds(array $in): array
    {
        $raw = $in['purchases'] ?? [];
        $raw = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_unique(array_filter(array_map('intval', $raw), fn ($i) => $i > 0)));
    }

    public function run(array $input = []): array
    {
        $this->batch = $this->purchaseIds($input) !== [];
        $out = parent::run($input);
        $out['batch'] = $this->batch;
        $out['summary'] = $this->batch ? $this->summary($out['rows']) : null;

        return $out;
    }

    /** Headline numbers for the cards above the table. */
    private function summary(array $rows): array
    {
        $r = collect($rows);
        $sum = fn ($k) => round((float) $r->sum($k), 2);
        $cost = $sum('purchase_cost');
        $revenue = $sum('revenue');

        return [
            'purchased' => (int) $r->sum('purchased'), 'purchase_cost' => $cost, 'sale_value' => $sum('sale_value'), 'sold' => (int) $r->sum('sold'), 'revenue' => $revenue,
            'realized' => $sum('realized'), 'remaining' => (int) $r->sum('remaining'), 'expected' => $sum('expected'), 'total_profit' => round($sum('realized') + $sum('expected'), 2),
            'margin' => $revenue > 0 ? round($sum('realized') / $revenue * 100, 1) : 0,
            'no_cost' => $r->where('unit_purchase', 0)->count(), // lines bought at 0: their profit is overstated
        ];
    }

    public function columns(): array
    {
        if ($this->batch) {
            return [
                ['key' => 'name', 'label' => 'Product', 'type' => 'text'],
                ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
                ['key' => 'purchased', 'label' => 'Purchased', 'type' => 'number', 'sum' => true],
                ['key' => 'unit_purchase', 'label' => 'Purchase rate', 'type' => 'money'],
                ['key' => 'purchase_cost', 'label' => 'Total purchase cost', 'type' => 'money', 'sum' => true],
                ['key' => 'sold', 'label' => 'Sold', 'type' => 'number', 'sum' => true],
                ['key' => 'unit_sale', 'label' => 'Sale rate', 'type' => 'money'],
                ['key' => 'revenue', 'label' => 'Sales (ex tax)', 'type' => 'money', 'sum' => true],
                ['key' => 'sale_value', 'label' => 'Total sale value', 'type' => 'money', 'sum' => true],
                ['key' => 'realized', 'label' => 'Realized profit', 'type' => 'money', 'sum' => true],
                ['key' => 'remaining', 'label' => 'Remaining', 'type' => 'number', 'sum' => true],
                ['key' => 'expected', 'label' => 'Expected profit', 'type' => 'money', 'sum' => true],
                ['key' => 'total_profit', 'label' => 'Total profit', 'type' => 'money', 'sum' => true],
                ['key' => 'on_hand', 'label' => 'On hand', 'type' => 'number', 'sum' => true],
            ];
        }

        return [
            ['key' => 'name', 'label' => 'Product', 'type' => 'text'],
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
            ['key' => 'on_hand', 'label' => 'On hand', 'type' => 'number', 'sum' => true],
            ['key' => 'reserved', 'label' => 'Reserved', 'type' => 'number', 'sum' => true],
            ['key' => 'available', 'label' => 'Available', 'type' => 'number', 'sum' => true],
            ['key' => 'unit_cost', 'label' => 'Unit cost', 'type' => 'money'],
            ['key' => 'value', 'label' => 'Value at cost', 'type' => 'money', 'sum' => true],
            ['key' => 'retail', 'label' => 'Value at retail', 'type' => 'money', 'sum' => true],
        ];
    }

    protected function rows(array $f): Collection
    {
        return $this->batch ? $this->batchRows($f) : $this->stockRows($f);
    }

    /**
     * Per product across the chosen purchases. Stock is not tracked per batch, so units sold are the product's eligible sales
     * from the earliest chosen invoice date onward, capped at what was purchased. Realized profit = sold x (sale rate - purchase rate);
     * expected profit = unsold units still on hand x (current sale price - purchase rate).
     */
    private function batchRows(array $f): Collection
    {
        $ids = $this->purchaseIds(['purchases' => $f['purchases'] ?? null]);
        $imports = PurchaseImport::with('items')->whereIn('id', $ids)->whereIn('status', ['received', 'partial'])->get();
        if ($imports->isEmpty()) {
            return collect();
        }
        $received = PurchaseReceiptItem::whereIn('purchase_import_item_id', $imports->pluck('items')->flatten()->pluck('id'))
            ->selectRaw('purchase_import_item_id as id, SUM(quantity) as qty')->groupBy('purchase_import_item_id')->pluck('qty', 'id');

        $bought = [];
        foreach ($imports as $po) {
            foreach ($po->items as $i) {
                if (! $i->product_variant_id) {
                    continue;
                }
                $qty = $po->status === 'received' ? (int) $i->quantity : (int) ($received[$i->id] ?? 0);
                $b = &$bought[$i->product_variant_id];
                $b['qty'] = ($b['qty'] ?? 0) + $qty;
                $b['cost'] = ($b['cost'] ?? 0) + $qty * (float) $i->unit_cost;
                unset($b);
            }
        }
        $since = $imports->map(fn ($po) => ($po->invoice_date ?? $po->created_at)->copy()->startOfDay())->min();

        $sales = ProfitReport::eligible(InvoiceItem::query()->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id'))
            ->whereIn('invoice_items.product_variant_id', array_keys($bought))->where('invoices.created_at', '>=', $since)
            ->selectRaw('invoice_items.product_variant_id as vid, SUM(invoice_items.qty) as qty, SUM(invoice_items.line_total - invoice_items.tax_amount) as revenue')
            ->groupBy('invoice_items.product_variant_id')->get()->keyBy('vid');

        $variants = $this->variants($f['q'])->whereIn('product_variants.id', array_keys($bought))->selectRaw($this->select())->get()->keyBy('vid');
        $stockFilter = $f['stock'] ?? null;

        return collect($bought)->map(function ($b, $vid) use ($variants, $sales) {
            $v = $variants[$vid] ?? null;
            if (! $v || $b['qty'] <= 0) {
                return null;
            }
            $purchased = (int) $b['qty'];
            $rate = $b['cost'] / $purchased;
            $s = $sales[$vid] ?? null;
            $soldAll = $s ? (int) $s->qty : 0;
            $sold = min($soldAll, $purchased);
            $unitSale = $soldAll > 0 ? (float) $s->revenue / $soldAll : 0.0;
            $revenue = $sold * $unitSale;
            $realized = $revenue - $sold * $rate;
            $remaining = max(0, min($purchased - $sold, (int) $v->on_hand));
            $expected = $remaining * ((float) $v->sale_price - $rate);

            return [
                'name' => $this->label($v), 'sku' => $v->sku, 'variant_id' => (int) $vid, 'purchased' => $purchased, 'unit_purchase' => round($rate, 2), 'purchase_cost' => round($purchased * $rate, 2), 'sold' => $sold,
                'unit_sale' => round($unitSale, 2), 'revenue' => round($revenue, 2), 'sale_value' => round($revenue + $remaining * (float) $v->sale_price, 2), 'realized' => round($realized, 2), 'remaining' => $remaining,
                'expected' => round($expected, 2), 'total_profit' => round($realized + $expected, 2), 'on_hand' => (int) $v->on_hand,
            ];
        })->filter()->when($stockFilter === 'in_stock', fn ($c) => $c->where('on_hand', '>', 0))->when($stockFilter === 'out', fn ($c) => $c->where('on_hand', '<=', 0))
            ->sortByDesc('total_profit');
    }

    /** Purchases offered in the picker. @return list<array<string,mixed>> */
    public static function purchaseOptions(): array
    {
        return PurchaseImport::whereIn('status', ['received', 'partial'])->orderByDesc(DB::raw('COALESCE(invoice_date, created_at)'))->orderByDesc('id')->limit(300)
            ->withCount('items')->get(['id', 'supplier', 'invoice_number', 'invoice_date', 'created_at', 'total_amount', 'status'])
            ->map(fn ($p) => ['id' => $p->id, 'supplier' => $p->supplier, 'number' => $p->invoice_number, 'date' => ($p->invoice_date ?? $p->created_at)->toDateString(), 'total' => (float) $p->total_amount, 'items' => $p->items_count, 'status' => $p->status])->all();
    }

    private function stockRows(array $f): Collection
    {
        $q = $this->variants($f['q'])->selectRaw($this->select());
        $f['stock'] === 'in_stock' && $q->havingRaw('COALESCE(SUM(stock_levels.on_hand), 0) > 0');
        $f['stock'] === 'out' && $q->havingRaw('COALESCE(SUM(stock_levels.on_hand), 0) <= 0');

        return $q->get()->map(fn ($r) => [
            'name' => $this->label($r), 'sku' => $r->sku, 'variant_id' => (int) $r->vid, 'on_hand' => (int) $r->on_hand, 'reserved' => (int) $r->reserved, 'available' => (int) $r->on_hand - (int) $r->reserved,
            'unit_cost' => round((float) $r->unit_cost, 2), 'value' => round((int) $r->on_hand * (float) $r->unit_cost, 2), 'retail' => round((int) $r->on_hand * (float) $r->sale_price, 2),
        ])->sortByDesc('value');
    }
}
