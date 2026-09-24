<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wholesale_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number')->unique();
            $table->string('movedrop_order_id')->nullable()->index();
            $table->string('movedrop_product_id')->nullable()->index();
            $table->string('movedrop_variation_id')->nullable();
            $table->string('sku')->nullable();
            $table->string('product_name');
            $table->string('variation_name')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('delivery_charge', 12, 2)->default(0);
            $table->decimal('local_delivery_charge', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->string('customer_name');
            $table->string('customer_phone')->index();
            $table->string('customer_email')->nullable();
            $table->text('customer_address');
            $table->string('status')->default('pending')->index();
            $table->string('tracking_code')->nullable()->index();
            $table->string('tracking_status')->nullable();
            $table->json('tracking_payload')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wholesale_orders');
    }
};
