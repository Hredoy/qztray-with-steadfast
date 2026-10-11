<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $perms = ['reports.view', 'reports.profit'];

    public function up(): void
    {
        $now = now();
        foreach ($this->perms as $p) {
            DB::table('permissions')->insertOrIgnore(['name' => $p, 'created_at' => $now, 'updated_at' => $now]);
        }
        // Profit and cost figures are sensitive, so the everyday viewer role only gets reports.view.
        DB::table('roles')->insertOrIgnore(['name' => 'report_viewer', 'label' => 'Report Viewer', 'created_at' => $now, 'updated_at' => $now]);
        $role = DB::table('roles')->where('name', 'report_viewer')->value('id');
        $view = DB::table('permissions')->where('name', 'reports.view')->value('id');
        DB::table('permission_role')->insertOrIgnore(['permission_id' => $view, 'role_id' => $role]);
    }

    public function down(): void
    {
        DB::table('roles')->where('name', 'report_viewer')->delete();
        DB::table('permissions')->whereIn('name', $this->perms)->delete();
    }
};
