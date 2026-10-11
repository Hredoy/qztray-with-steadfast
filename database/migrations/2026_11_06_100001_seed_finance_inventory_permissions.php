<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Existing users are super admins (roles migration), so nothing changes for them; new staff get these through a role.
        $now = now();
        foreach (['finance.manage', 'inventory.manage'] as $p) {
            DB::table('permissions')->insertOrIgnore(['name' => $p, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', ['finance.manage', 'inventory.manage'])->delete();
    }
};
