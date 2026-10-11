<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_returns', function (Blueprint $t) {
            $t->id();
            $t->string('number', 32)->unique();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('purchase_import_id')->constrained('purchase_imports')->restrictOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $t->date('returned_at');
            $t->decimal('total', 14, 2)->default(0);
            $t->decimal('credit_applied', 14, 2)->default(0); // part of total that reduced the purchase's due
            $t->text('notes')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('purchase_return_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_return_id')->constrained('purchase_returns')->cascadeOnDelete();
            $t->foreignId('purchase_import_item_id')->constrained('purchase_import_items')->restrictOnDelete();
            $t->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $t->unsignedInteger('quantity');
            $t->decimal('unit_cost', 14, 2)->default(0);
            $t->decimal('total', 14, 2)->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_items');
        Schema::dropIfExists('purchase_returns');
    }
};
