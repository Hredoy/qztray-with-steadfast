<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->string('type', 10)->default('simple'); // simple|variable
            $t->string('status', 12)->default('active');
        });
        Schema::table('product_variants', function (Blueprint $t) {
            $t->string('barcode')->nullable()->unique();
            $t->json('option_values')->nullable();
            $t->string('legacy_variant_name')->nullable();
            $t->integer('reorder_level')->default(0);
            $t->decimal('last_cost', 14, 2)->nullable();
            $t->decimal('avg_cost', 14, 2)->nullable();
            $t->boolean('is_default')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $t) {
            $t->dropUnique(['barcode']);
        });
        Schema::table('product_variants', function (Blueprint $t) {
            $t->dropColumn(['barcode', 'option_values', 'legacy_variant_name', 'reorder_level', 'last_cost', 'avg_cost', 'is_default']);
        });
        Schema::table('products', function (Blueprint $t) {
            $t->dropColumn(['type', 'status']);
        });
    }
};
