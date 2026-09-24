<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('courier')->nullable()->after('stead_fast_id');
            $table->string('pathao_consignment_id')->nullable()->after('courier');
            $table->json('pathao_meta')->nullable()->after('pathao_consignment_id');
        });

        // Backfill: invoices already booked with Steadfast before this column
        // existed must keep being tracked by the sync command / shown correctly.
        DB::table('invoices')
            ->whereNotNull('stead_fast_id')
            ->whereNull('courier')
            ->update(['courier' => 'steadfast']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['courier', 'pathao_consignment_id', 'pathao_meta']);
        });
    }
};
