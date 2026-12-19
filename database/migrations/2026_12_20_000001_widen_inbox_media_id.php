<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Messenger and Instagram attachments are signed URLs, far longer than a WhatsApp media id.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_messages', fn (Blueprint $t) => $t->text('media_id')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('inbox_messages', fn (Blueprint $t) => $t->string('media_id', 191)->nullable()->change());
    }
};
