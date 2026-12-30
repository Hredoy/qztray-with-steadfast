<?php

namespace App\Services\Reports\Inventory;

use App\Models\InvoiceItem;
use App\Services\Reports\ReportQuery;
use Illuminate\Support\Collection;

/**
 * ABC classification by revenue in the period: A = the products that make the first 80% of revenue, B = the next 15%,
 * C = the long tail. Revenue is ex-tax, with the usual order rules. Focus buying and counting effort on A.
 */
class AbcAnalysis extends ReportQuery
{
    public static function key(): string
    {
        return 'inventory.abc';
    }

    public function title(): string
    {
        return 'ABC analysis';
    }

    public function group(): string
    {
        return 'inventory';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Product', 'type' => 'text'],
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
            ['key' => 'qty', 'label' => 'Units', 'type' => 'number', 'sum' => true],
            ['key' => 'revenue', 'label' => 'Revenue (ex tax)', 'type' => 'money', 'sum' => true],
            ['key' => 'share', 'label' => 'Share of revenue', 'type' => 'percent'],
            ['key' => 'cumulative', 'label' => 'Cumulative', 'type' => 'percent'],
            ['key' => 'class', 'label' => 'Class', 'type' => 'text'],
        ];
    }

    protected function rows(array $f): Collection
    {
        $items = InvoiceItem::query()->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where(fn ($w) => $w->whereNull('invoices.fulfillment_status')->orWhereNotIn('invoices.fulfillment_status', ['cancelled', 'returned']))
            ->where(fn ($w) => $w->whereNull('invoices.delivery_status')->orWhere('invoices.delivery_status', '!=', 'cancelled'))
            ->where(fn ($w) => $w->where('invoices.sale_type', '!=', 'preorder')->orWhere('invoices.fulfillment_status', 'delivered'))
            ->whereBetween('invoices.created_at', $this->bounds($f))
            ->when($f['q'], fn ($q, $s) => $q->where(fn ($w) => $w->where('invoice_items.name', 'like', "%{$s}%")->orWhere('invoice_items.sku', 'like', "%{$s}%")))
            ->selectRaw('COALESCE(invoice_items.product_variant_id, 0) as variant, CASE WHEN invoice_items.product_variant_id IS NULL THEN invoice_items.name ELSE NULL END as nm, MAX(invoice_items.name) as name, MAX(invoice_items.sku) as sku, SUM(invoice_items.qty) as qty, SUM(invoice_items.line_total - invoice_items.tax_amount) as revenue')
            ->groupBy('variant', 'nm')->orderByDesc('revenue')->get();

        $total = (float) $items->sum('revenue');
        $running = 0.0;

        return $items->map(function ($r) use ($total, &$running) {
            $before = $running;
            $running += (float) $r->revenue;
            // A product belongs to the class its revenue starts in, so the product that crosses 80% is still an A.
            $class = $total <= 0 ? 'C' : ($before / $total < 0.80 ? 'A' : ($before / $total < 0.95 ? 'B' : 'C'));

            return [
                'name' => $r->name, 'sku' => $r->sku, 'variant_id' => (int) $r->variant ?: null, 'qty' => (int) $r->qty, 'revenue' => round((float) $r->revenue, 2),
                'share' => $total > 0 ? round((float) $r->revenue / $total * 100, 1) : 0, 'cumulative' => $total > 0 ? round($running / $total * 100, 1) : 0, 'class' => $class,
            ];
        });
    }
}
