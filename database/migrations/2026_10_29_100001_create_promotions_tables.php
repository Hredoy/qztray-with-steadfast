<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code', 40)->nullable()->unique(); // coupon: only applies when the code is entered
            $t->string('kind', 16)->default('line'); // line | bxgy | order | free_delivery
            $t->string('value_type', 8)->default('percent'); // percent | fixed (fixed on a line = per unit)
            $t->decimal('value', 14, 2)->default(0);
            $t->unsignedInteger('buy_qty')->nullable(); // bxgy: buy X ...
            $t->unsignedInteger('get_qty')->nullable(); // ... get Y at `value` % off (100 = free)
            $t->unsignedInteger('min_qty')->nullable(); // line kind: line quantity needed
            $t->decimal('min_order_amount', 14, 2)->nullable(); // subtotal needed (order, free_delivery, optionally line)
            $t->decimal('max_discount', 14, 2)->nullable(); // cap across the whole promotion
            $t->string('scope', 12)->default('all'); // all | product | category | brand (rows in promotion_targets)
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->unsignedInteger('usage_limit')->nullable();
            $t->unsignedInteger('per_customer_limit')->nullable();
            $t->integer('priority')->default(100); // lower runs first
            $t->boolean('stackable')->default(true); // false = applies alone: skips what another promotion already discounted and blocks later ones
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->index(['active', 'starts_at', 'ends_at']);
        });

        Schema::create('promotion_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $t->string('target_type', 12); // product | category | brand
            $t->unsignedBigInteger('target_id');
            $t->index(['promotion_id', 'target_type']);
        });

        Schema::create('promotion_redemptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('amount', 14, 2)->default(0);
            $t->timestamps();
            $t->index(['promotion_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_redemptions');
        Schema::dropIfExists('promotion_targets');
        Schema::dropIfExists('promotions');
    }
};
