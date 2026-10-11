<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $perms = ['prices.view', 'prices.edit'];

    public function up(): void
    {
        $now = now();
        foreach ($this->perms as $p) {
            DB::table('permissions')->insertOrIgnore(['name' => $p, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('roles')->insertOrIgnore(['name' => 'pricing_manager', 'label' => 'Pricing Manager', 'created_at' => $now, 'updated_at' => $now]);
        $role = DB::table('roles')->where('name', 'pricing_manager')->value('id');
        foreach (DB::table('permissions')->whereIn('name', $this->perms)->pluck('id') as $pid) {
            DB::table('permission_role')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $role]);
        }
    }

    public function down(): void
    {
        DB::table('roles')->where('name', 'pricing_manager')->delete();
        DB::table('permissions')->whereIn('name', $this->perms)->delete();
    }
};
