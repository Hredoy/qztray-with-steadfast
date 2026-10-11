<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $t->decimal('old_price', 14, 2)->nullable();
            $t->decimal('new_price', 14, 2);
            $t->string('source', 16); // manual|copy|import
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['product_variant_id', 'price_list_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_changes');
    }
};
