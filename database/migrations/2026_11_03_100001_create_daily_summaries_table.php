<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per calendar day, rebuilt from the source tables (never edited by hand). The dashboard reads these
        // instead of scanning invoices, and the reports must keep adding up to them.
        Schema::create('daily_summaries', function (Blueprint $t) {
            $t->date('date')->primary();
            $t->unsignedInteger('orders')->default(0);          // recognised orders created that day
            $t->decimal('revenue', 14, 2)->default(0);          // grand total of those orders
            $t->decimal('discounts', 14, 2)->default(0);
            $t->decimal('tax', 14, 2)->default(0);
            $t->decimal('delivery', 14, 2)->default(0);
            $t->decimal('cogs', 14, 2)->default(0);             // qty x cost snapshot on their lines
            $t->decimal('purchases', 14, 2)->default(0);        // goods received (invoice date)
            $t->unsignedInteger('purchase_count')->default(0);
            $t->decimal('expenses', 14, 2)->default(0);
            $t->decimal('cash_in', 14, 2)->default(0);
            $t->decimal('cash_out', 14, 2)->default(0);
            $t->unsignedInteger('new_customers')->default(0);
            $t->decimal('returns', 14, 2)->default(0);          // sale returns value
            $t->decimal('preorder_deposits', 14, 2)->default(0); // deposits taken (liability, not revenue)
            $t->timestamp('built_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_summaries');
    }
};
