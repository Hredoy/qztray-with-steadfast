<?php

namespace App\Services\Funding;

use App\Models\Expense;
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
        // whereDate for the same SQLite reason as ledger()
        $spent = Expense::query()->whereNotNull('funder_id')
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from->toDateString()))
            ->when($to, fn ($q) => $q->whereDate('date', '<=', $to->toDateString()))
            ->selectRaw('funder_id, SUM(amount) as total')->groupBy('funder_id')->pluck('total', 'funder_id');

        return Funder::orderByDesc('is_owner')->orderBy('name')->get()->map(function (Funder $f) use ($sales, $ledger, $invested, $stock, $spent) {
            $m = $this->money($sales->get($f->id));
            $l = $ledger->get($f->id, collect());
            $capitalDue = $f->return_capital ? $m['cost'] : 0.0;
            $expenses = round((float) $spent->get($f->id, 0), 2);
            // tagged expenses are shared: they come off the profit before it is split
            $profitDue = round(max(0, $m['profit'] - $expenses) * (float) $f->profit_share_pct / 100, 2);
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
                'expenses' => $expenses,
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

    /**
     * Plain-language position for the detail page, derived ONLY from one summary() row (no new money rules):
     *  recovered = cost of goods sold, out of money spent on stock (`invested`) as recovered_pct (null if nothing spent);
     *  money_back = sales revenue; not_yet_spent = max(0, contributed - invested - expenses), overspent = the other side.
     *  `bar` splits the money into recovered / still in unsold stock / not yet spent (segments never negative); the
     *  shares are of the bar's own total because in_stock_cost uses average cost, a different basis from `invested`.
     *
     * @param  array<string, mixed>  $r
     * @return array<string, mixed>
     */
    public static function position(array $r): array
    {
        $contributed = (float) ($r['contributed'] ?? 0);
        $spent = (float) ($r['invested'] ?? 0);
        $cost = (float) ($r['cost'] ?? 0);
        $stock = (float) ($r['in_stock_cost'] ?? 0);
        $expenses = (float) ($r['expenses'] ?? 0);
        $notYetSpent = round(max(0, $contributed - $spent - $expenses), 2);

        $parts = ['recovered' => max(0, $cost), 'in_stock' => max(0, $stock), 'expenses' => max(0, $expenses), 'not_yet_spent' => $notYetSpent];
        $total = round(array_sum($parts), 2);
        $bar = [];
        foreach ($parts as $key => $amount) {
            $bar[] = ['key' => $key, 'amount' => round($amount, 2), 'pct' => $total > 0 ? round($amount / $total * 100, 1) : 0.0];
        }

        return [
            'recovered' => round($cost, 2),
            'recovered_pct' => $spent > 0 ? round($cost / $spent * 100, 1) : null,
            'money_back' => round((float) ($r['revenue'] ?? 0), 2),
            'profit' => round((float) ($r['profit'] ?? 0), 2),
            'in_stock' => round($stock, 2),
            'not_yet_spent' => $notYetSpent,
            'overspent' => round(max(0, $spent + $expenses - $contributed), 2),
            'expenses' => round($expenses, 2),
            'bar' => $bar,
            'bar_total' => $total,
        ];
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
        return $this->receivedLines()
            ->selectRaw('COALESCE(purchase_imports.funder_id, ?) as fid, SUM('.$this->receivedValue().') as total', [$ownerId, 'received'])
            ->groupBy('fid')->pluck('total', 'fid');
    }

    /** Purchase lines joined to their purchase and received quantity (see invested()). */
    private function receivedLines(): \Illuminate\Database\Query\Builder
    {
        $received = DB::table('purchase_receipt_items')
            ->selectRaw('purchase_import_item_id, SUM(quantity) as qty')->groupBy('purchase_import_item_id');

        return DB::table('purchase_import_items')
            ->join('purchase_imports', 'purchase_imports.id', '=', 'purchase_import_items.purchase_import_id')
            ->leftJoinSub($received, 'received', 'received.purchase_import_item_id', '=', 'purchase_import_items.id');
    }

    /** SQL for a line's received quantity x unit cost; binds one 'received' status. */
    private function receivedValue(): string
    {
        return 'COALESCE(received.qty, CASE WHEN purchase_imports.status = ? THEN purchase_import_items.quantity ELSE 0 END) * purchase_import_items.unit_cost';
    }

    /**
     * The funder's combined ledger, oldest first: cash put in, stock bought with it (received qty x unit cost), sales of
     * their stock (one row per invoice, same order rules as the Profit report) and payouts / adjustments. Running totals
     * are cumulative over the whole history; the range only chooses which rows are shown (`to` day inclusive).
     * The owner also gets purchases and sales that carry no funder.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function statement(Funder $f, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        $rows = collect();
        $row = fn (string $date, string $kind, string $ref, string $desc, ?int $qty, float $amount, ?float $cost = null, ?float $profit = null, float $in = 0, float $out = 0, int $id = 0) => [
            'date' => $date, 'kind' => $kind, 'ref' => $ref, 'description' => $desc, 'qty' => $qty, 'amount' => round($amount, 2),
            'cost' => $cost, 'profit' => $profit, 'money_in' => round($in, 2), 'money_out' => round($out, 2), '_id' => $id,
        ];
        $labels = [
            FunderLedgerEntry::TYPE_CAPITAL_IN => 'Capital received', FunderLedgerEntry::TYPE_CAPITAL_RETURNED => 'Capital returned',
            FunderLedgerEntry::TYPE_PROFIT_PAID => 'Profit paid', FunderLedgerEntry::TYPE_ADJUSTMENT => 'Adjustment',
        ];

        foreach ($f->ledgerEntries()->get() as $e) {
            $kind = match ($e->type) {
                FunderLedgerEntry::TYPE_CAPITAL_IN => 'investment',
                FunderLedgerEntry::TYPE_ADJUSTMENT => 'adjustment',
                default => 'payout',
            };
            $amount = (float) $e->amount;
            $rows->push($row($e->date->toDateString(), $kind, '#'.$e->id, trim(($labels[$e->type] ?? $e->type).($e->notes ? ': '.$e->notes : '')), null, $amount, null, null, $kind === 'investment' ? $amount : 0, 0, $e->id));
        }

        foreach (Expense::where('funder_id', $f->id)->get() as $x) {
            $label = str_replace('_', ' ', $x->category).($x->description ? ': '.$x->description : '');
            // money_in/out stay 0 so the "stock bought" totals are not changed by expenses
            $rows->push($row($x->date->toDateString(), 'expense', '#'.$x->id, $label, null, (float) $x->amount, null, null, 0, 0, $x->id));
        }

        $purchases = $this->receivedLines()
            ->selectRaw('purchase_imports.id, purchase_imports.supplier, purchase_imports.invoice_number, purchase_imports.invoice_date, purchase_imports.received_at, purchase_imports.created_at, '
                .'SUM(COALESCE(received.qty, CASE WHEN purchase_imports.status = ? THEN purchase_import_items.quantity ELSE 0 END)) as qty, SUM('.$this->receivedValue().') as total', ['received', 'received'])
            ->where(fn ($w) => $f->is_owner
                ? $w->where('purchase_imports.funder_id', $f->id)->orWhereNull('purchase_imports.funder_id')
                : $w->where('purchase_imports.funder_id', $f->id))
            ->groupBy('purchase_imports.id', 'purchase_imports.supplier', 'purchase_imports.invoice_number', 'purchase_imports.invoice_date', 'purchase_imports.received_at', 'purchase_imports.created_at')
            ->get();
        foreach ($purchases as $p) {
            if ((int) $p->qty <= 0) {
                continue;
            }
            $date = substr((string) ($p->invoice_date ?: $p->received_at ?: $p->created_at), 0, 10);
            $rows->push($row($date, 'purchase', $p->invoice_number ?: '#'.$p->id, (string) $p->supplier, (int) $p->qty, (float) $p->total, null, null, 0, (float) $p->total, (int) $p->id));
        }

        $sales = $this->sales()
            ->selectRaw('invoices.id, invoices.invoice_id as number, invoices.created_at as sold_at, '.$this->sums())
            ->where(fn ($w) => $f->is_owner
                ? $w->where('invoice_items.funder_id', $f->id)->orWhereNull('invoice_items.funder_id')
                : $w->where('invoice_items.funder_id', $f->id))
            ->groupBy('invoices.id', 'invoices.invoice_id', 'invoices.created_at')
            ->get();
        foreach ($sales as $s) {
            $m = $this->money($s);
            $rows->push($row(substr((string) $s->sold_at, 0, 10), 'sale', $s->number ?: '#'.$s->id, 'Sale', $m['qty'], $m['revenue'], $m['cost'], $m['profit'], 0, 0, (int) $s->id));
        }

        $order = ['investment' => 0, 'purchase' => 1, 'expense' => 1, 'sale' => 2, 'payout' => 3, 'adjustment' => 3];
        $invested = 0.0;
        $bought = 0.0;

        return $rows
            ->sortBy([['date', 'asc'], fn ($a, $b) => $order[$a['kind']] <=> $order[$b['kind']], fn ($a, $b) => $a['_id'] <=> $b['_id']])
            ->map(function (array $r) use (&$invested, &$bought) {
                $invested += $r['money_in'];
                $bought += $r['money_out'];
                unset($r['_id']);

                return $r + ['running_invested' => round($invested, 2), 'running_stock_bought' => round($bought, 2)];
            })
            ->filter(fn (array $r) => (! $from || $r['date'] >= $from->toDateString()) && (! $to || $r['date'] <= $to->toDateString()))
            ->values();
    }

    /** Unsold on-hand stock of the funder's products at today's sale price (an estimate of what is still to be earned). */
    public function unsoldValue(Funder $f): float
    {
        $ownerId = $f->is_owner ? $f->id : (int) Funder::where('is_owner', true)->value('id');

        return round((float) ($this->inStock($ownerId, 'product_variants.sale_price')[$f->id] ?? 0), 2);
    }

    /** @return Collection<int, float> on-hand (all warehouses) x unit price (default: cost), by product funder */
    private function inStock(int $ownerId, string $price = 'COALESCE(product_variants.avg_cost, product_variants.last_cost, product_variants.cost_price, 0)'): Collection
    {
        return DB::table('stock_levels')
            ->join('product_variants', 'product_variants.id', '=', 'stock_levels.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->selectRaw('COALESCE(products.funder_id, ?) as fid, '
                ."SUM(stock_levels.on_hand * {$price}) as total", [$ownerId])
            ->groupBy('fid')->pluck('total', 'fid');
    }
}
