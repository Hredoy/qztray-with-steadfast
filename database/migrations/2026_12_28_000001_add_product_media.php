<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_images', function (Blueprint $table) {
            // Kept so a badly redrawn photo can be put back.
            $table->string('original_path')->nullable();
            $table->string('bg_status', 10)->nullable();
        });
        Schema::table('products', fn (Blueprint $table) => $table->string('video_path')->nullable());
    }

    public function down(): void
    {
        Schema::table('product_images', fn (Blueprint $table) => $table->dropColumn(['original_path', 'bg_status']));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('video_path'));
    }
};
