<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_import_items', function (Blueprint $t) {
            $t->boolean('set_cost')->default(false); // true = "set new cost": last_cost changes at receive
        });
    }

    public function down(): void
    {
        Schema::table('purchase_import_items', fn (Blueprint $t) => $t->dropColumn('set_cost'));
    }
};
