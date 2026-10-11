<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_quotations', function (Blueprint $t) {
            $t->id();
            $t->string('number', 32)->unique();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('phone');
            $t->string('address');
            $t->string('status', 16)->default('draft'); // draft|sent|accepted|rejected|expired|converted
            $t->date('valid_until')->nullable();
            $t->text('notes')->nullable();
            // inputs + totals snapshot (SaleTotalsCalculator at save time)
            $t->decimal('order_discount', 14, 2)->default(0);
            $t->string('order_discount_type', 8)->default('fixed');
            $t->decimal('delivery_charge', 14, 2)->default(0);
            $t->decimal('subtotal', 14, 2)->default(0);
            $t->decimal('discount_total', 14, 2)->default(0);
            $t->decimal('tax_total', 14, 2)->default(0);
            $t->decimal('grand_total', 14, 2)->default(0);
            $t->foreignId('converted_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $t->foreignId('order_note_id')->nullable()->unique()->constrained('order_notes')->nullOnDelete(); // set on migrated rows
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index('status');
        });

        Schema::create('sale_quotation_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_quotation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete(); // null = free-text note line
            $t->text('name');
            $t->string('sku')->nullable();
            $t->unsignedInteger('qty');
            $t->decimal('unit_price', 14, 2)->default(0);
            $t->decimal('discount', 14, 2)->default(0);
            $t->string('discount_type', 8)->default('fixed');
            $t->decimal('tax_rate', 8, 2)->nullable(); // null = default tax
            $t->decimal('line_total', 14, 2)->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_quotation_items');
        Schema::dropIfExists('sale_quotations');
    }
};
