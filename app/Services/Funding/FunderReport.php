<?php

namespace App\Services\Funding;

use App\Models\Funder;
use App\Models\FunderLedgerEntry;
use App\Models\InvoiceItem;
use App\Services\Reports\Profit\ProfitReport;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Per-funder sales, profit and amount owed.
 *  Sales use the funder snapshot on each sale line (a later retag never moves past profit) and the same order rules
 *  and money rules as the Profit report, so the funders' profit adds up to its total. Untagged lines / products /
 *  purchases count as the owner. A date range filters sales (invoice date) and ledger entries (entry date);
 *  invested and in-stock cost are always all-time / current.
 *  capital_due = return_capital ? cost : 0; profit_due = max(0, profit) x share%; paid = capital returned + profit paid;
 *  owed = capital_due + profit_due - paid + adjustments, and the owner never owes.
 */
class FunderReport
{
    /**
     * One row per funder, owner first.
     *
     * With a range, sales and ledger figures cover that period only: `capital_due`, `profit_due`, `paid` and `owed` are
     * PERIOD figures (period dues minus period payments, which can be negative), NOT the outstanding balance. For what
     * each funder is actually owed (paying out, free cash) use outstanding().
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function summary(?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        $ownerId = Funder::owner()->id;
        $sales = $this->inRange($this->sales(), $from, $to)
            ->selectRaw('COALESCE(invoice_items.funder_id, ?) as fid, '.$this->sums(), [$ownerId])
            ->groupBy('fid')->get()->keyBy('fid');
        $ledger = $this->ledger($from, $to);
        $invested = $this->invested($ownerId);
        $stock = $this->inStock($ownerId);

        return Funder::orderByDesc('is_owner')->orderBy('name')->get()->map(function (Funder $f) use ($sales, $ledger, $invested, $stock) {
            $m = $this->money($sales->get($f->id));
            $l = $ledger->get($f->id, collect());
            $capitalDue = $f->return_capital ? $m['cost'] : 0.0;
            $profitDue = round(max(0, $m['profit']) * (float) $f->profit_share_pct / 100, 2);
            $paid = round((float) $l->get(FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 0) + (float) $l->get(FunderLedgerEntry::TYPE_PROFIT_PAID, 0), 2);
            $adjust = (float) $l->get(FunderLedgerEntry::TYPE_ADJUSTMENT, 0);

            return [
                'funder_id' => $f->id,
                'name' => $f->name,
                'is_owner' => $f->is_owner,
                'invested' => round((float) $invested->get($f->id, 0), 2),
                'in_stock_cost' => round((float) $stock->get($f->id, 0), 2),
                'sold_qty' => $m['qty'],
                'revenue' => $m['revenue'],
                'cost' => $m['cost'],
                'profit' => $m['profit'],
                'capital_due' => $capitalDue,
                'profit_due' => $profitDue,
                'contributed' => round((float) $l->get(FunderLedgerEntry::TYPE_CAPITAL_IN, 0), 2),
                'paid' => $paid,
                'capital_returned' => round((float) $l->get(FunderLedgerEntry::TYPE_CAPITAL_RETURNED, 0), 2),
                'profit_paid' => round((float) $l->get(FunderLedgerEntry::TYPE_PROFIT_PAID, 0), 2),
                'adjustments' => round($adjust, 2),
                'owed' => $f->is_owner ? 0.0 : round($capitalDue + $profitDue - $paid + $adjust, 2),
            ];
        })->values();
    }

    /** @return Collection<int, float> all-time amount owed per funder id (owner 0): summary()'s `owed` with no range */
    public function outstanding(): Collection
    {
        return $this->summary()->mapWithKeys(fn (array $r) => [$r['funder_id'] => (float) $r['owed']]);
    }

    /** @return Collection<int, array<string, mixed>> the funder's sales by product, best profit first */
    public function products(Funder $f, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        $q = $this->inRange($this->sales(), $from, $to)
            ->leftJoin('product_variants', 'product_variants.id', '=', 'invoice_items.product_variant_id')
            ->leftJoin('products', 'products.id', '=', 'product_variants.product_id')
            ->selectRaw('product_variants.product_id as product_id, MAX(COALESCE(products.name, invoice_items.name)) as name, '.$this->sums())
            ->groupBy('product_variants.product_id')
            ->groupByRaw('CASE WHEN product_variants.product_id IS NULL THEN invoice_items.name END');
        $f->is_owner
            ? $q->where(fn ($w) => $w->where('invoice_items.funder_id', $f->id)->orWhereNull('invoice_items.funder_id'))
            : $q->where('invoice_items.funder_id', $f->id);

        return $q->get()
            ->map(fn ($r) => ['product_id' => $r->product_id === null ? null : (int) $r->product_id, 'name' => $r->name] + $this->money($r))
            ->sortByDesc('profit')->values();
    }

    /** @return Builder<InvoiceItem> sale lines passing the Profit report's order rules */
    private function sales(): Builder
    {
        return ProfitReport::eligible(InvoiceItem::query()->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id'));
    }

    private function inRange(Builder $q, ?CarbonInterface $from, ?CarbonInterface $to): Builder
    {
        return $q->when($from, fn ($w) => $w->where('invoices.created_at', '>=', $from->copy()->startOfDay()->format('Y-m-d H:i:s')))
            ->when($to, fn ($w) => $w->where('invoices.created_at', '<=', $to->copy()->endOfDay()->format('Y-m-d H:i:s')));
    }

    /** Same money rules as ProfitReport::sums(): revenue ex tax, cost from the sale-time snapshot. */
    private function sums(): string
    {
        return 'SUM(invoice_items.qty) as qty, SUM(invoice_items.line_total - invoice_items.tax_amount) as revenue, SUM(invoice_items.qty * invoice_items.cost_snapshot) as cost';
    }

    /** @return array{qty:int, revenue:float, cost:float, profit:float} rounded like ProfitReport::money() */
    private function money(?object $r): array
    {
        $rev = round((float) ($r->revenue ?? 0), 2);
        $cost = round((float) ($r->cost ?? 0), 2);

        return ['qty' => (int) ($r->qty ?? 0), 'revenue' => $rev, 'cost' => $cost, 'profit' => round($rev - $cost, 2)];
    }

    /** @return Collection<int, Collection<string, float>> funder id => type => total */
    private function ledger(?CarbonInterface $from, ?CarbonInterface $to): Collection
    {
        return FunderLedgerEntry::query()
            // whereDate: the date cast stores "Y-m-d 00:00:00" on SQLite, so a plain string compare would drop the `to` day
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from->toDateString()))
            ->when($to, fn ($q) => $q->whereDate('date', '<=', $to->toDateString()))
            ->selectRaw('funder_id, type, SUM(amount) as total')->groupBy('funder_id', 'type')->get()
            ->groupBy('funder_id')->map(fn ($rows) => $rows->mapWithKeys(fn ($r) => [$r->type => (float) $r->total]));
    }

    /**
     * Received purchase cost per funder: received quantity x the purchase line's unit cost. Received quantity is the
     * sum of the line's receipt rows; a purchase marked received with no receipt rows (from before receipts existed)
     * counts its ordered quantity. Untagged purchases are the owner's.
     *
     * @return Collection<int, float>
     */
    private function invested(int $ownerId): Collection
    {
        $received = DB::table('purchase_receipt_items')
            ->selectRaw('purchase_import_item_id, SUM(quantity) as qty')->groupBy('purchase_import_item_id');

        return DB::table('purchase_import_items')
            ->join('purchase_imports', 'purchase_imports.id', '=', 'purchase_import_items.purchase_import_id')
            ->leftJoinSub($received, 'received', 'received.purchase_import_item_id', '=', 'purchase_import_items.id')
            ->selectRaw('COALESCE(purchase_imports.funder_id, ?) as fid, '
                .'SUM(COALESCE(received.qty, CASE WHEN purchase_imports.status = ? THEN purchase_import_items.quantity ELSE 0 END) * purchase_import_items.unit_cost) as total',
                [$ownerId, 'received'])
            ->groupBy('fid')->pluck('total', 'fid');
    }

    /** @return Collection<int, float> on-hand (all warehouses) x (avg_cost ?? last_cost ?? cost_price), by product funder */
    private function inStock(int $ownerId): Collection
    {
        return DB::table('stock_levels')
            ->join('product_variants', 'product_variants.id', '=', 'stock_levels.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->selectRaw('COALESCE(products.funder_id, ?) as fid, '
                .'SUM(stock_levels.on_hand * COALESCE(product_variants.avg_cost, product_variants.last_cost, product_variants.cost_price, 0)) as total', [$ownerId])
            ->groupBy('fid')->pluck('total', 'fid');
    }
}
