<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('variant_cost_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $t->decimal('old_cost', 14, 2)->nullable();
            $t->decimal('new_cost', 14, 2);
            $t->string('source', 30)->nullable(); // purchase|manual|import
            $t->nullableMorphs('reference');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('variant_cost_history');
    }
};
