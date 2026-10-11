<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_variant_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->string('type', 24);
            $t->integer('qty');
            $t->integer('reserved_delta')->default(0);
            $t->integer('on_hand_after');
            $t->integer('reserved_after');
            $t->decimal('unit_cost', 14, 2)->nullable();
            $t->string('ref_type', 40)->nullable();
            $t->unsignedBigInteger('ref_id')->nullable();
            $t->string('reason')->nullable();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['product_variant_id', 'created_at']);
            $t->index(['ref_type', 'ref_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
