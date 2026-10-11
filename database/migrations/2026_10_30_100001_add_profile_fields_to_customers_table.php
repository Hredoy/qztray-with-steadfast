<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->string('code', 20)->nullable()->unique(); // CUS-000123, assigned on create / by erp:backfill-customers
            $t->string('type', 12)->default('retail'); // retail | wholesale | business
            $t->string('email')->nullable();
            $t->text('notes')->nullable();
            // Cached stats (CustomerStats). Never edited by hand; erp:backfill-customers rebuilds them.
            $t->unsignedInteger('orders_count')->default(0);
            $t->decimal('total_spent', 14, 2)->default(0);
            $t->timestamp('first_order_at')->nullable();
            $t->timestamp('last_order_at')->nullable();
            $t->string('phone_key', 15)->nullable()->index(); // normalised phone, for duplicate detection
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->dropIndex(['phone_key']);
            $t->dropUnique(['code']);
            $t->dropColumn(['code', 'type', 'email', 'notes', 'orders_count', 'total_spent', 'first_order_at', 'last_order_at', 'phone_key']);
        });
    }
};
