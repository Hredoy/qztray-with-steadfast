<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Go-live backfill, run once by the funding migration. Seeds with the query builder (not the Funder model) so later
 * model changes cannot break the old migration.
 *  - Owner row (100% profit, no capital return) and "Investor 1" (the old investor) with return_capital = false and
 *    profit_share_pct = 0: it owes nothing until the owner sets the real terms.
 *  - Every existing product -> Investor 1; every existing sale line -> its product's funder (owner when no product).
 *  - Existing purchases stay NULL ("not specified"), so receiving an old open purchase never retags products.
 */
class FundingBackfill
{
    public const OLD_INVESTOR_NAME = 'Investor 1';

    /** Idempotent: existing funder rows are kept as they are and only rows whose funder_id is still null are filled. */
    public static function run(): void
    {
        $now = now();

        $ownerId = DB::table('funders')->where('is_owner', true)->value('id')
            ?? DB::table('funders')->insertGetId([
                'name' => 'Owner', 'is_owner' => true, 'return_capital' => false, 'profit_share_pct' => 100,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);

        $investorId = DB::table('funders')->where('name', self::OLD_INVESTOR_NAME)->where('is_owner', false)->value('id')
            ?? DB::table('funders')->insertGetId([
                'name' => self::OLD_INVESTOR_NAME, 'is_owner' => false, 'return_capital' => false, 'profit_share_pct' => 0,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);

        DB::table('products')->whereNull('funder_id')->update(['funder_id' => $investorId]);

        DB::table('invoice_items')
            ->whereNull('funder_id')
            ->whereNotNull('product_variant_id')
            ->update(['funder_id' => DB::raw(
                '(select products.funder_id from product_variants join products on products.id = product_variants.product_id'
                .' where product_variants.id = invoice_items.product_variant_id)'
            )]);

        DB::table('invoice_items')->whereNull('funder_id')->update(['funder_id' => $ownerId]);
    }
}
