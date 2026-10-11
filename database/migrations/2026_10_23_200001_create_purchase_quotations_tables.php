<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_quotations', function (Blueprint $t) {
            $t->id();
            $t->string('number', 32)->unique();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->string('status', 16)->default('draft'); // draft|sent|quoted|accepted|rejected|expired
            $t->date('valid_until')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index('status');
        });

        Schema::create('purchase_quotation_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_quotation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->string('draft_product_name')->nullable(); // new-product draft when variant_id is null
            $t->json('draft_options')->nullable();
            $t->unsignedInteger('qty');
            $t->decimal('quoted_price', 14, 2)->nullable();
            $t->unsignedInteger('moq')->nullable();
            $t->unsignedInteger('lead_time_days')->nullable();
            $t->unsignedBigInteger('demand_id')->nullable(); // FK added once preorder tables exist
            $t->boolean('is_free_stock')->default(false);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_quotation_items');
        Schema::dropIfExists('purchase_quotations');
    }
};
