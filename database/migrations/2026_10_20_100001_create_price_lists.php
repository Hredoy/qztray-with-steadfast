<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_lists', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });

        Schema::create('variant_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $t->decimal('price', 14, 2);
            $t->decimal('compare_at', 14, 2)->nullable();
            $t->unsignedInteger('min_qty')->default(1);
            $t->timestamps();
            $t->unique(['product_variant_id', 'price_list_id', 'min_qty']);
        });

        Schema::create('customer_groups', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->foreignId('price_list_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('default_discount_percent', 5, 2)->default(0);
            $t->decimal('credit_limit', 14, 2)->default(0);
            $t->unsignedInteger('terms_days')->default(0);
            $t->timestamps();
        });

        Schema::table('customers', function (Blueprint $t) {
            $t->foreignId('customer_group_id')->nullable()->constrained('customer_groups')->nullOnDelete();
        });

        $now = now();
        $retail = DB::table('price_lists')->insertGetId(['code' => 'retail', 'name' => 'Retail', 'is_default' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('price_lists')->insert(['code' => 'wholesale', 'name' => 'Wholesale', 'is_default' => false, 'created_at' => $now, 'updated_at' => $now]);

        // Mirror existing sale_price verbatim (zeros included; Day 29 fixes them). sale_price is never modified.
        DB::table('product_variants')->orderBy('id')->chunkById(500, function ($rows) use ($retail, $now) {
            DB::table('variant_prices')->insert($rows->map(fn ($v) => [
                'product_variant_id' => $v->id, 'price_list_id' => $retail, 'price' => $v->sale_price ?? 0,
                'min_qty' => 1, 'created_at' => $now, 'updated_at' => $now,
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('customer_group_id');
        });
        Schema::dropIfExists('customer_groups');
        Schema::dropIfExists('variant_prices');
        Schema::dropIfExists('price_lists');
    }
};
