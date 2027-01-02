<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_transfers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('from_variant_id')->constrained('product_variants');
            $t->foreignId('to_variant_id')->constrained('product_variants');
            $t->foreignId('warehouse_id')->constrained();
            $t->unsignedInteger('qty');
            $t->decimal('unit_cost', 14, 2)->nullable(); // source cost carried with the goods
            $t->string('reason');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfers');
    }
};
