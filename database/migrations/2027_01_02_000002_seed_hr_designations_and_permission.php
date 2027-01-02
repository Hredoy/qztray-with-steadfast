<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Placeholder defaults, editable in HR > Employees. Nothing existing is overwritten. */
    private const TEMPLATES = [
        // designation => [monthly base, per entry, per packaging]
        'Data Entry Engineer' => [0, 20, 20],
        'Packaging Staff' => [0, 20, 20],
        'Moderator' => [12000, 20, 20],
        'Delivery Staff' => [10000, 0, 0],
        'Accountant' => [15000, 0, 0],
        'Manager' => [20000, 0, 0],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::TEMPLATES as $name => [$base, $entry, $packaging]) {
            DB::table('designations')->insertOrIgnore(['name' => $name, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('salary_templates')->insertOrIgnore([
                'designation_id' => DB::table('designations')->where('name', $name)->value('id'),
                'base' => $base, 'entry_rate' => $entry, 'packaging_rate' => $packaging, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        // Only super_admin ('*') holds it until a role is given it.
        DB::table('permissions')->insertOrIgnore(['name' => 'payroll.manage', 'created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        // Designations stay: users may be assigned to them.
        DB::table('permissions')->where('name', 'payroll.manage')->delete();
    }
};
