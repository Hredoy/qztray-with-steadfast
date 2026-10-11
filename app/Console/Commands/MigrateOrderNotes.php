<?php

namespace App\Console\Commands;

use App\Models\OrderNote;
use App\Models\ProductVariant;
use App\Models\SaleQuotation;
use App\Services\Sales\SaleQuotationService;
use Illuminate\Console\Command;

/**
 * Day 47: copies order_notes into sale_quotations. Idempotent (skips notes that already have a quotation), never edits order_notes.
 *
 * Status map: note with invoice_id -> converted (converted_invoice_id linked); otherwise draft.
 * product_list parsing (best effort, all-or-nothing): every non-empty line must look like "<name> x <qty>" or
 * "<qty> x <name>" and <name> must match exactly ONE variant by SKU, barcode, or "product variant" name (case-insensitive).
 * Then the quotation gets one catalog line per row at the current sale price. Otherwise the whole free text is kept
 * as ONE note line (qty 1, price = the note total, tax 0) that must be replaced by catalog lines before converting.
 * The original note total is always appended to the quotation notes.
 */
class MigrateOrderNotes extends Command
{
    protected $signature = 'erp:migrate-order-notes {--dry-run : Report only} {--apply : Write sale quotations}';

    protected $description = 'Copy order notes into sale quotations (idempotent, never edits order notes).';

    public function handle(SaleQuotationService $service): int
    {
        if ($this->option('dry-run') === $this->option('apply')) {
            $this->error('Pass exactly one of --dry-run or --apply.');

            return self::INVALID;
        }
        $apply = $this->option('apply');
        $done = SaleQuotation::whereNotNull('order_note_id')->pluck('order_note_id')->all();
        $stat = ['migrated' => 0, 'skipped' => 0, 'converted' => 0, 'parsed' => 0, 'single_line' => 0];

        OrderNote::orderBy('id')->each(function (OrderNote $n) use (&$stat, $done, $apply, $service) {
            if (in_array($n->id, $done, true)) {
                return $stat['skipped']++;
            }
            $items = $this->parse((string) $n->product_list) ?? [[
                'product_variant_id' => null, 'name' => trim((string) $n->product_list), 'qty' => 1, 'unit_price' => (float) $n->total, 'tax_rate' => 0,
            ]];
            $stat[$items[0]['product_variant_id'] ? 'parsed' : 'single_line']++;
            $stat['migrated']++;
            $n->invoice_id && $stat['converted']++;
            if (! $apply) {
                return;
            }

            $q = $service->save([
                'customer_id' => $n->customer_id, 'name' => $n->name, 'phone' => $n->phone, 'address' => $n->address,
                'notes' => 'Migrated from order note #'.$n->id.' (original total '.number_format((float) $n->total, 2, '.', '').', paid '.number_format((float) $n->paid, 2, '.', '').')',
                'items' => $items,
            ], null, null, ['order_note_id' => $n->id]);
            $q->forceFill([
                'status' => $n->invoice_id ? 'converted' : 'draft', 'converted_invoice_id' => $n->invoice_id,
                'created_at' => $n->created_at, 'updated_at' => $n->updated_at,
            ])->save();
        });

        $this->table(array_keys($stat), [array_values($stat)]);
        $this->info($apply ? 'Applied.' : 'Dry run, nothing written.');

        return self::SUCCESS;
    }

    /** @return list<array>|null null when any line cannot be matched to exactly one variant */
    private function parse(string $text): ?array
    {
        $rows = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text))));
        if (! $rows) {
            return null;
        }
        $items = [];
        foreach ($rows as $row) {
            if (! preg_match('/^(.+?)\s*[x×*]\s*(\d+)$/iu', $row, $m) && ! preg_match('/^(\d+)\s*[x×*]\s*(.+)$/iu', $row, $m)) {
                return null;
            }
            [$name, $qty] = ctype_digit($m[1]) && ! ctype_digit($m[2]) ? [$m[2], $m[1]] : [$m[1], $m[2]];
            $v = $this->match(trim($name));
            if (! $v || (int) $qty < 1) {
                return null;
            }
            $label = trim(($v->product?->name ?? '').' '.($v->variant_name ?? '')) ?: $v->sku;
            $items[] = ['product_variant_id' => $v->id, 'name' => $label, 'sku' => $v->sku, 'qty' => (int) $qty, 'unit_price' => (float) $v->sale_price];
        }

        return $items;
    }

    private function match(string $name): ?ProductVariant
    {
        $needle = mb_strtolower($name);
        $hits = ProductVariant::with('product')->get()->filter(fn ($v) => in_array($needle, array_filter([
            mb_strtolower((string) $v->sku), mb_strtolower((string) $v->barcode),
            mb_strtolower(trim(($v->product?->name ?? '').' '.($v->variant_name ?? ''))),
        ]), true));

        return $hits->count() === 1 ? $hits->first() : null;
    }
}
