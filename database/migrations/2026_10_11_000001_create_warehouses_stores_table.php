<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['warehouses', 'stores'] as $name) {
            Schema::create($name, function (Blueprint $t) {
                $t->id();
                $t->string('name');
                $t->boolean('is_default')->default(false);
                $t->boolean('is_active')->default(true);
                $t->timestamps();
            });
        }

        // Seeded here (not a seeder) so every environment, incl. tests, has a default.
        $now = now();
        DB::table('warehouses')->insert(['name' => 'Main Warehouse', 'is_default' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('stores')->insert(['name' => 'Main Store', 'is_default' => true, 'created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        Schema::dropIfExists('stores');
        Schema::dropIfExists('warehouses');
    }
};
