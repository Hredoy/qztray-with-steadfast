<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_imports', function (Blueprint $t) {
            $t->timestamp('received_at')->nullable()->after('status');
        });
        // Existing confirmed purchases already received their stock: mark them so they can never be received twice.
        DB::table('purchase_imports')->where('status', 'confirmed')->update(['received_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('purchase_imports', function (Blueprint $t) {
            $t->dropColumn('received_at');
        });
    }
};
