<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_conversations', function (Blueprint $t) {
            $t->date('followup_at')->nullable()->index();
            $t->timestamp('marketing_opt_in_at')->nullable();
            $t->string('marketing_opt_in_source', 40)->nullable();
        });

        Schema::table('order_notes', function (Blueprint $t) {
            $t->string('thana')->nullable();
            $t->string('district')->nullable();
            $t->foreignId('conversation_id')->nullable()->constrained('inbox_conversations')->nullOnDelete();
            $t->boolean('is_draft')->default(false);
            $t->text('product_list')->default('')->change();
        });

        Schema::create('delivery_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained('inbox_conversations')->cascadeOnDelete();
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_requests');

        Schema::table('order_notes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('conversation_id');
            $t->dropColumn(['thana', 'district', 'is_draft']);
            $t->text('product_list')->change(); // default '' is not removed on rollback
        });

        Schema::table('inbox_conversations', function (Blueprint $t) {
            $t->dropIndex(['followup_at']);
            $t->dropColumn(['followup_at', 'marketing_opt_in_at', 'marketing_opt_in_source']);
        });
    }
};
