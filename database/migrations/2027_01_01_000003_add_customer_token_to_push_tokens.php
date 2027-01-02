<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which app sign-in linked the phone, so signing that one out unlinks it. No foreign key: the model does it.
        Schema::table('push_tokens', fn (Blueprint $t) => $t->unsignedBigInteger('customer_token_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('push_tokens', function (Blueprint $t) {
            $t->dropIndex(['customer_token_id']);
            $t->dropColumn('customer_token_id');
        });
    }
};
