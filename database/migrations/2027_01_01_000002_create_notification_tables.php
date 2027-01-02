<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Old Expo tokens cannot be sent to Firebase; the staff app registers a new one when it opens.
        DB::table('push_tokens')->delete();
        // One table for staff (user_id), signed-in shoppers (customer_account_id) and guests (neither).
        Schema::table('push_tokens', function (Blueprint $t) {
            $t->string('token', 512)->change();
            $t->unsignedBigInteger('user_id')->nullable()->change();
            $t->unsignedBigInteger('api_token_id')->nullable()->change();
            $t->foreignId('customer_account_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('platform', 10)->default('android');
            $t->string('locale', 5)->default('en');
            $t->json('notify_prefs')->nullable();
        });
        Schema::create('push_token_web_order', function (Blueprint $t) {
            $t->foreignId('push_token_id')->constrained()->cascadeOnDelete();
            $t->foreignId('web_order_id')->constrained()->cascadeOnDelete();
            $t->primary(['push_token_id', 'web_order_id']);
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        Schema::table('users', fn (Blueprint $t) => $t->json('notify_prefs')->nullable());
        Schema::table('customer_accounts', fn (Blueprint $t) => $t->json('notify_prefs')->nullable());
        Schema::table('web_orders', function (Blueprint $t) {
            $t->timestamp('shopper_reminded_at')->nullable();
            $t->timestamp('staff_reminded_at')->nullable();
        });
        Schema::table('customer_favourites', fn (Blueprint $t) => $t->boolean('was_out')->default(false));

        Schema::create('campaigns', function (Blueprint $t) {
            $t->id();
            $t->string('title_en', 80);
            $t->string('title_bn', 80)->nullable();
            $t->string('body_en', 200);
            $t->string('body_bn', 200)->nullable();
            $t->string('image')->nullable();
            $t->string('link', 100)->default('/');
            $t->string('audience', 10)->default('everyone');
            $t->string('audience_value', 20)->nullable();
            $t->timestamp('scheduled_at')->index();
            $t->string('status', 10)->default('scheduled');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('campaign_sends', function (Blueprint $t) {
            $t->id();
            $t->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $t->foreignId('push_token_id')->nullable()->constrained()->nullOnDelete();
            // "a{account}" or "t{device}": the weekly limit counts people, not phones.
            $t->string('person', 24)->index();
            $t->boolean('ok')->default(false);
            $t->timestamp('opened_at')->nullable();
            $t->timestamps();
        });

        $now = now();
        DB::table('permissions')->insertOrIgnore(['name' => 'campaigns.manage', 'created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'campaigns.manage')->delete();
        Schema::dropIfExists('campaign_sends');
        Schema::dropIfExists('campaigns');
        Schema::table('customer_favourites', fn (Blueprint $t) => $t->dropColumn('was_out'));
        Schema::table('web_orders', fn (Blueprint $t) => $t->dropColumn(['shopper_reminded_at', 'staff_reminded_at']));
        Schema::table('customer_accounts', fn (Blueprint $t) => $t->dropColumn('notify_prefs'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('notify_prefs'));
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('push_token_web_order');
        DB::table('push_tokens')->delete();
        Schema::table('push_tokens', function (Blueprint $t) {
            $t->dropConstrainedForeignId('customer_account_id');
            $t->dropColumn(['platform', 'locale', 'notify_prefs']);
        });
    }
};
