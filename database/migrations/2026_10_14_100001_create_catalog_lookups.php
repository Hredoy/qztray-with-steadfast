<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->timestamps();
        });
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->timestamps();
        });
        Schema::create('taxes', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->decimal('rate', 5, 2);
            $t->timestamps();
        });

        $now = now();
        DB::table('units')->insert(array_map(fn ($n) => ['name' => $n, 'created_at' => $now, 'updated_at' => $now], ['pcs', 'box', 'set']));

        Schema::table('products', function (Blueprint $t) {
            $t->foreignId('tax_id')->nullable()->constrained('taxes')->nullOnDelete();
            $t->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $t->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->dropConstrainedForeignId('tax_id');
            $t->dropConstrainedForeignId('brand_id');
            $t->dropConstrainedForeignId('unit_id');
        });
        Schema::dropIfExists('taxes');
        Schema::dropIfExists('units');
        Schema::dropIfExists('brands');
    }
};
