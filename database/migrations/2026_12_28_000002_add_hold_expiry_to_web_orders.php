<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', fn (Blueprint $table) => $table->timestamp('hold_expires_at')->nullable()->index());
        // Orders already waiting get a full window from now.
        DB::table('web_orders')->where('status', 'pending')->update(['hold_expires_at' => now()->addHours(24)]);
    }

    public function down(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropIndex(['hold_expires_at']);
            $table->dropColumn('hold_expires_at');
        });
    }
};
