<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_receipts', function (Blueprint $t) {
            $t->string('idempotency_key', 64)->nullable()->unique(); // duplicate submit of the same receipt is a no-op
        });
    }

    public function down(): void
    {
        Schema::table('purchase_receipts', function (Blueprint $t) {
            $t->dropUnique(['idempotency_key']);
            $t->dropColumn('idempotency_key');
        });
    }
};
