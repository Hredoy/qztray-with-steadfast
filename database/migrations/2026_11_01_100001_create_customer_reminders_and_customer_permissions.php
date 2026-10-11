<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $perms = ['customers.merge', 'loyalty.adjust'];

    public function up(): void
    {
        Schema::create('customer_reminders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->string('channel', 12)->default('whatsapp');
            $t->decimal('amount_due', 14, 2)->default(0);
            $t->text('message');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->index(['customer_id', 'id']);
        });

        // Merging customers and adjusting points change records people rely on, so they get their own permissions.
        // Existing users are already super admins (see the roles migration); new staff get them through a role.
        $now = now();
        foreach ($this->perms as $p) {
            DB::table('permissions')->insertOrIgnore(['name' => $p, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('roles')->insertOrIgnore(['name' => 'customer_manager', 'label' => 'Customer Manager', 'created_at' => $now, 'updated_at' => $now]);
        $role = DB::table('roles')->where('name', 'customer_manager')->value('id');
        foreach (DB::table('permissions')->whereIn('name', $this->perms)->pluck('id') as $pid) {
            DB::table('permission_role')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $role]);
        }
    }

    public function down(): void
    {
        DB::table('roles')->where('name', 'customer_manager')->delete();
        DB::table('permissions')->whereIn('name', $this->perms)->delete();
        Schema::dropIfExists('customer_reminders');
    }
};
