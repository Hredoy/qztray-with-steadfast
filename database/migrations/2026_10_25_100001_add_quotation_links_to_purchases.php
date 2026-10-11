<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_imports', function (Blueprint $t) {
            $t->foreignId('quotation_id')->nullable()->unique()->constrained('purchase_quotations')->nullOnDelete();
        });
        Schema::table('purchase_import_items', function (Blueprint $t) {
            $t->unsignedBigInteger('demand_id')->nullable(); // FK once preorder tables exist
            $t->boolean('is_free_stock')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('purchase_import_items', fn (Blueprint $t) => $t->dropColumn(['demand_id', 'is_free_stock']));
        Schema::table('purchase_imports', fn (Blueprint $t) => $t->dropUnique(['quotation_id']));
        Schema::table('purchase_imports', fn (Blueprint $t) => $t->dropConstrainedForeignId('quotation_id'));
    }
};
