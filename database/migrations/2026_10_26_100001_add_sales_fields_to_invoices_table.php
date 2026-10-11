<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            foreach (['subtotal', 'discount_total', 'tax_total', 'delivery_charge', 'grand_total', 'paid_amount', 'due_amount'] as $col) {
                $table->decimal($col, 14, 2)->default(0);
            }
            $table->string('payment_status', 20)->default('unpaid');
            $table->string('sale_type', 20)->default('normal');
            $table->string('stock_state', 20)->default('none'); // none|reserved|deducted|legacy
            $table->string('fulfillment_status', 20)->nullable();
            $table->foreignId('price_list_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
        });

        // Existing columns are never modified; new ones are derived from them.
        DB::table('invoices')->update(['stock_state' => 'legacy']);
        DB::statement('UPDATE invoices SET grand_total = CAST(total AS DECIMAL(14,2))');
        // Only an explicit non-COD method is unambiguously fully paid; COD/other rows stay unpaid.
        DB::statement("UPDATE invoices SET paid_amount = grand_total, due_amount = 0, payment_status = 'paid' WHERE payment_method IN ('cash','bkash','nagad','bank')");
        DB::statement("UPDATE invoices SET due_amount = grand_total WHERE payment_status = 'unpaid'");
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('store_id');
            $table->dropConstrainedForeignId('warehouse_id');
            $table->dropConstrainedForeignId('price_list_id');
            $table->dropColumn(['subtotal', 'discount_total', 'tax_total', 'delivery_charge', 'grand_total', 'paid_amount', 'due_amount', 'payment_status', 'sale_type', 'stock_state', 'fulfillment_status']);
        });
    }
};
