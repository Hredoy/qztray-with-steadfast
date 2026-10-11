<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Settings and access management become permissioned. Existing users are super admins (roles migration), so nothing
        // changes for them; new staff get these only through a role.
        $now = now();
        foreach (['settings.manage', 'roles.manage'] as $p) {
            DB::table('permissions')->insertOrIgnore(['name' => $p, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', ['settings.manage', 'roles.manage'])->delete();
    }
};
