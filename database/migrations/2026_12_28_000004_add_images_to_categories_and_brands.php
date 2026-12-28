<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['categories', 'brands'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->string('image_path')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['categories', 'brands'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('image_path'));
        }
    }
};
