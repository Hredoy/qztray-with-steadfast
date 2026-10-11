<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_account_id')->constrained()->cascadeOnDelete();
            $table->string('source_type'); // sale, purchase_payment, expense, asset_purchase, capital
            $table->unsignedBigInteger('source_id');
            $table->decimal('amount', 12, 2); // signed: positive = in, negative = out
            $table->decimal('balance_after', 12, 2);
            $table->timestamps();

            $table->index(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_ledger_entries');
    }
};
