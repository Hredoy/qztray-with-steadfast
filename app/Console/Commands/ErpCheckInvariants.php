<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ErpCheckInvariants extends Command
{
    protected $signature = 'erp:check-invariants';

    protected $description = 'Read-only: verify sum(movements) = stock_levels.on_hand = legacy product_variants.stock, and reserved >= 0.';

    public function handle(): int
    {
        $moves = DB::table('stock_movements')->groupBy('product_variant_id')
            ->selectRaw('product_variant_id as id, SUM(qty) as qty, SUM(reserved_delta) as res')->get()->keyBy('id');
        $levels = DB::table('stock_levels')->groupBy('product_variant_id')
            ->selectRaw('product_variant_id as id, SUM(on_hand) as on_hand, SUM(reserved) as res, MIN(on_hand) as min_on_hand, MIN(reserved) as min_res')->get()->keyBy('id');

        $problems = [];
        foreach (DB::table('product_variants')->pluck('stock', 'id') as $id => $stock) {
            $m = (int) ($moves[$id]->qty ?? 0);
            $l = (int) ($levels[$id]->on_hand ?? 0);
            if ($m !== $l || $l !== (int) $stock) {
                $problems[] = "variant #{$id}: movements={$m} on_hand={$l} legacy_stock={$stock}";
            }
            if ((int) ($moves[$id]->res ?? 0) !== (int) ($levels[$id]->res ?? 0)) {
                $problems[] = "variant #{$id}: reserved movements=".(int) ($moves[$id]->res ?? 0).' reserved='.(int) ($levels[$id]->res ?? 0);
            }
        }
        foreach ($levels as $id => $l) {
            if ($l->min_on_hand < 0 || $l->min_res < 0) {
                $problems[] = "variant #{$id}: negative on_hand/reserved";
            }
        }

        foreach ($problems as $p) {
            $this->error($p);
        }
        $problems ? $this->error(count($problems).' invariant violation(s).') : $this->info('All inventory invariants hold.');

        return $problems ? self::FAILURE : self::SUCCESS;
    }
}
