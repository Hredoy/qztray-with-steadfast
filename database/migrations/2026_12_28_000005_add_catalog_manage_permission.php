<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Roles that already manage inventory keep their catalogue access. */
    public function up(): void
    {
        $now = now();
        DB::table('permissions')->insertOrIgnore(['name' => 'catalog.manage', 'created_at' => $now, 'updated_at' => $now]);
        $id = DB::table('permissions')->where('name', 'catalog.manage')->value('id');
        $roles = DB::table('permission_role')->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('permissions.name', 'inventory.manage')->pluck('permission_role.role_id');
        foreach ($roles as $role) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $role, 'permission_id' => $id]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'catalog.manage')->delete();
    }
};
