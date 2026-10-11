<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_payments', function (Blueprint $t) {
            $t->string('reference', 100)->nullable()->after('method');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_payments', function (Blueprint $t) {
            $t->dropColumn('reference');
        });
    }
};
