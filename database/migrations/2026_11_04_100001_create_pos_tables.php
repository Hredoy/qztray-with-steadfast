<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A cash-register shift: opened with a float in a drawer (a cash account), closed with a count.
        Schema::create('register_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('cash_account_id')->constrained(); // the drawer: cash payments taken here belong to this account
            $t->decimal('opening_float', 14, 2)->default(0);
            $t->timestamp('opened_at');
            $t->timestamp('closed_at')->nullable();
            $t->decimal('expected_cash', 14, 2)->nullable(); // float + cash taken - cash refunded, fixed when the shift closes
            $t->decimal('counted_cash', 14, 2)->nullable();
            $t->decimal('variance', 14, 2)->nullable();      // counted - expected
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'closed_at']);
        });

        // A cart set aside to serve the next customer; resumed (and deleted) later.
        Schema::create('held_sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('label', 80)->nullable();
            $t->json('cart');
            $t->decimal('total', 14, 2)->default(0); // for the list only; the real total is recomputed on resume
            $t->timestamps();
        });

        Schema::table('invoices', function (Blueprint $t) {
            $t->foreignId('register_session_id')->nullable()->constrained('register_sessions')->nullOnDelete();
        });

        $now = now();
        DB::table('permissions')->insertOrIgnore(['name' => 'pos.use', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('roles')->insertOrIgnore(['name' => 'cashier', 'label' => 'Cashier', 'created_at' => $now, 'updated_at' => $now]);
        $role = DB::table('roles')->where('name', 'cashier')->value('id');
        DB::table('permission_role')->insertOrIgnore(['permission_id' => DB::table('permissions')->where('name', 'pos.use')->value('id'), 'role_id' => $role]);
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropConstrainedForeignId('register_session_id'));
        Schema::dropIfExists('held_sales');
        Schema::dropIfExists('register_sessions');
        DB::table('roles')->where('name', 'cashier')->delete();
        DB::table('permissions')->where('name', 'pos.use')->delete();
    }
};
