<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Settings are JSON; 255 characters cannot hold the shop's payment numbers and bank text.
        Schema::table('business_settings', fn (Blueprint $t) => $t->text('value')->change());

        Schema::create('web_orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->nullable()->unique();
            $t->uuid('client_key')->unique();
            $t->char('token_hash', 64)->unique();
            $t->string('type', 10)->default('normal');
            $t->string('status', 12)->default('pending')->index();
            $t->string('name', 120);
            $t->string('phone', 20)->index();
            $t->string('address', 500);
            $t->string('thana', 100);
            $t->string('district', 100);
            $t->string('zone', 10);
            $t->string('payment_method', 10);
            foreach (['subtotal', 'discount_total', 'tax_total', 'delivery_charge', 'total'] as $money) {
                $t->decimal($money, 12, 2)->default(0);
            }
            $t->string('coupon', 40)->nullable();
            // Exactly what was priced at checkout, so approval bills the same even if prices or offers change.
            $t->json('pricing');
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->string('reject_reason')->nullable();
            $t->timestamps();
        });
        Schema::create('web_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('web_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->unsignedInteger('qty');
            $t->decimal('unit_price', 12, 2);
            $t->decimal('line_total', 12, 2);
        });
        Schema::create('web_payment_proofs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('web_order_id')->constrained()->cascadeOnDelete();
            $t->string('path');
            $t->char('file_hash', 64)->index();
            $t->string('method', 10);
            $t->string('trx_id', 40)->nullable()->index();
            $t->string('sender', 20)->nullable();
            $t->decimal('claimed_amount', 12, 2);
            $t->decimal('verified_amount', 12, 2)->nullable();
            $t->string('status', 12)->default('pending');
            // Why a balance payment was refused; a refused first payment is recorded on the order.
            $t->string('reject_reason')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_payment_proofs');
        Schema::dropIfExists('web_order_items');
        Schema::dropIfExists('web_orders');
    }
};
