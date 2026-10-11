<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 'preorder_only' (13 chars) does not fit the original string(12).
        Schema::table('products', fn (Blueprint $t) => $t->string('status', 20)->default('active')->change());

        Schema::create('preorder_demands', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_item_id')->nullable()->constrained('invoice_items')->nullOnDelete();
            $t->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('qty');
            $t->unsignedInteger('qty_allocated')->default(0);
            $t->timestamp('deposit_at')->nullable(); // first paid, first served
            $t->string('status', 16)->default('open'); // open|quoted|ordered|partial|allocated|cancelled
            $t->foreignId('purchase_quotation_item_id')->nullable()->constrained('purchase_quotation_items')->nullOnDelete();
            $t->foreignId('purchase_item_id')->nullable()->constrained('purchase_import_items')->nullOnDelete();
            $t->timestamps();
            $t->index(['variant_id', 'status', 'deposit_at']);
        });

        Schema::create('preorder_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('demand_id')->constrained('preorder_demands')->cascadeOnDelete();
            $t->foreignId('purchase_receipt_item_id')->nullable()->constrained('purchase_receipt_items')->nullOnDelete();
            $t->unsignedInteger('qty');
            $t->foreignId('overridden_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('purchase_quotation_items', fn (Blueprint $t) => $t->foreign('demand_id')->references('id')->on('preorder_demands')->nullOnDelete());
        Schema::table('purchase_import_items', fn (Blueprint $t) => $t->foreign('demand_id')->references('id')->on('preorder_demands')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('purchase_import_items', fn (Blueprint $t) => $t->dropForeign(['demand_id']));
        Schema::table('purchase_quotation_items', fn (Blueprint $t) => $t->dropForeign(['demand_id']));
        Schema::dropIfExists('preorder_allocations');
        Schema::dropIfExists('preorder_demands');
        Schema::table('products', fn (Blueprint $t) => $t->string('status', 12)->default('active')->change());
    }
};
