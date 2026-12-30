<?php

namespace App\Services\Reports\Sales;

use App\Models\InvoiceItem;
use App\Services\Reports\ReportQuery;
use Illuminate\Support\Collection;

/** Units and revenue per variant, from invoice lines. Orders placed before line items existed have no lines and do not appear here. */
class SalesByProduct extends ReportQuery
{
    public static function key(): string
    {
        return 'sales.by_product';
    }

    public function title(): string
    {
        return 'Sales by product';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Product', 'type' => 'text'],
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
            ['key' => 'orders', 'label' => 'Orders', 'type' => 'number', 'sum' => true],
            ['key' => 'qty', 'label' => 'Units', 'type' => 'number', 'sum' => true],
            ['key' => 'discount', 'label' => 'Discounts', 'type' => 'money', 'sum' => true],
            ['key' => 'revenue', 'label' => 'Revenue', 'type' => 'money', 'sum' => true],
        ];
    }

    protected function rows(array $f): Collection
    {
        return InvoiceItem::query()
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->tap($this->scope())
            ->whereBetween('invoices.created_at', $this->bounds($f))
            ->when($f['q'], fn ($q, $s) => $q->where(fn ($w) => $w->where('invoice_items.name', 'like', "%{$s}%")->orWhere('invoice_items.sku', 'like', "%{$s}%")))
            ->selectRaw('COALESCE(invoice_items.product_variant_id, 0) as variant, CASE WHEN invoice_items.product_variant_id IS NULL THEN invoice_items.name ELSE NULL END as nm, MAX(invoice_items.name) as name, MAX(invoice_items.sku) as sku, COUNT(DISTINCT invoices.id) as orders, SUM(invoice_items.qty) as qty, SUM(invoice_items.discount) as discount, SUM(invoice_items.line_total) as revenue')
            ->groupBy('variant', 'nm')->orderByDesc('revenue')->get()
            ->map(fn ($r) => ['name' => $r->name, 'sku' => $r->sku, 'variant_id' => (int) $r->variant ?: null, 'orders' => (int) $r->orders, 'qty' => (int) $r->qty, 'discount' => round((float) $r->discount, 2), 'revenue' => round((float) $r->revenue, 2)]);
    }

    /** Same order rules as every revenue figure: not cancelled / returned, pre-orders only once delivered. */
    private function scope(): \Closure
    {
        return fn ($q) => $q->where(fn ($w) => $w->whereNull('invoices.fulfillment_status')->orWhereNotIn('invoices.fulfillment_status', ['cancelled', 'returned']))
            ->where(fn ($w) => $w->whereNull('invoices.delivery_status')->orWhere('invoices.delivery_status', '!=', 'cancelled'))
            ->where(fn ($w) => $w->where('invoices.sale_type', '!=', 'preorder')->orWhere('invoices.fulfillment_status', 'delivered'));
    }
}
