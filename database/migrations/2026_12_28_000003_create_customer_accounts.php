<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Shoppers' logins, kept apart from staff users and from the ERP's customer records.
        Schema::create('customer_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('phone', 20);
            $table->string('phone_key', 10)->unique();
            $table->string('password');
            $table->string('avatar_path')->nullable();
            $table->string('address', 150)->nullable();
            $table->string('thana', 50)->nullable();
            $table->string('district', 50)->nullable();
            $table->string('zone', 10)->nullable();
            $table->boolean('active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('customer_favourites', function (Blueprint $table) {
            $table->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['customer_account_id', 'product_id']);
        });
        Schema::table('web_orders', function (Blueprint $table) {
            $table->foreignId('account_id')->nullable()->constrained('customer_accounts')->nullOnDelete();
            $table->string('phone_key', 10)->nullable()->index();
            $table->string('ip', 45)->nullable()->index();
        });
        foreach (DB::table('web_orders')->get(['id', 'phone']) as $order) {
            DB::table('web_orders')->where('id', $order->id)->update(['phone_key' => substr(preg_replace('/\D/', '', $order->phone), -10)]);
        }
    }

    public function down(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('account_id');
            $table->dropIndex(['phone_key']);
            $table->dropIndex(['ip']);
            $table->dropColumn(['phone_key', 'ip']);
        });
        Schema::dropIfExists('customer_favourites');
        Schema::dropIfExists('customer_accounts');
    }
};
