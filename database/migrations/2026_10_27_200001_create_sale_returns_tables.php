<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_returns', function (Blueprint $t) {
            $t->id();
            $t->string('number', 32)->unique();
            $t->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('reason', 500)->nullable();
            $t->decimal('total', 14, 2)->default(0); // value of goods returned
            $t->string('refund_method', 20)->default('none'); // cash_account|customer_credit|exchange|none
            $t->decimal('refund_amount', 14, 2)->default(0);
            $t->foreignId('cash_account_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 20)->default('completed');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('sale_return_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_return_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_item_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('qty');
            $t->decimal('unit_price', 14, 2)->default(0);
            $t->decimal('total', 14, 2)->default(0);
            $t->string('condition', 10)->default('restock'); // restock|damaged
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_return_items');
        Schema::dropIfExists('sale_returns');
    }
};
