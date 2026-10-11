<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_levels', function (Blueprint $t) {
            $t->foreignId('product_variant_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->integer('on_hand')->default(0);
            $t->integer('reserved')->default(0);
            $t->integer('damaged')->default(0);
            $t->timestamps();
            $t->primary(['product_variant_id', 'warehouse_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_levels');
    }
};
