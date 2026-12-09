<?php

namespace App\Support;

use App\Models\Funder;
use Illuminate\Support\Facades\DB;

class FundingBackfill
{
    /** Idempotent: only fills rows whose funder_id is still null. */
    public static function run(): void
    {
        $owner = Funder::owner();
        $investor = Funder::oldInvestor();

        DB::table('products')->whereNull('funder_id')->update(['funder_id' => $investor->id]);

        DB::table('invoice_items')
            ->whereNull('funder_id')
            ->whereNotNull('product_variant_id')
            ->update(['funder_id' => DB::raw(
                '(select products.funder_id from product_variants join products on products.id = product_variants.product_id'
                .' where product_variants.id = invoice_items.product_variant_id)'
            )]);

        DB::table('invoice_items')->whereNull('funder_id')->update(['funder_id' => $owner->id]);
        DB::table('purchase_imports')->whereNull('funder_id')->update(['funder_id' => $owner->id]);
    }
}
