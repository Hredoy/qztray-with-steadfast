<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_imports', function (Blueprint $table) {
            $table->decimal('amount_paid', 12, 2)->default(0)->after('total_amount');
            $table->decimal('due', 12, 2)->default(0)->after('amount_paid');
        });

        // Existing confirmed imports have no payment history yet — due starts at the full total.
        \DB::table('purchase_imports')->update(['due' => \DB::raw('total_amount')]);
    }

    public function down(): void
    {
        Schema::table('purchase_imports', function (Blueprint $table) {
            $table->dropColumn(['amount_paid', 'due']);
        });
    }
};
