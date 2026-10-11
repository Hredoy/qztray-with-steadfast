<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_takes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('warehouse_id')->constrained();
            $t->string('status', 12)->default('draft'); // draft -> applied
            $t->string('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->timestamp('applied_at')->nullable();
            $t->timestamps();
        });
        Schema::create('stock_take_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_take_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_variant_id')->constrained();
            $t->integer('system_qty')->default(0);
            $t->integer('counted_qty')->nullable(); // null = not counted, left untouched
            $t->integer('diff')->default(0);
            $t->unique(['stock_take_id', 'product_variant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_take_items');
        Schema::dropIfExists('stock_takes');
    }
};
