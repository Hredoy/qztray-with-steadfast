<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $t) {
            $t->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
        });
        Schema::create('collections', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->json('rules')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collections');
        Schema::table('categories', fn (Blueprint $t) => $t->dropConstrainedForeignId('parent_id'));
    }
};
