<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->integer('loyalty_points')->default(0); // cached balance of loyalty_entries
        });

        Schema::create('loyalty_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->string('type', 12); // earn | redeem | reverse | adjust
            $t->integer('points'); // signed
            $t->integer('balance_after');
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->index(['customer_id', 'id']);
            $t->index(['invoice_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_entries');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('loyalty_points'));
    }
};
