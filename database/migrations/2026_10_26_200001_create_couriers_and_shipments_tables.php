<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('couriers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('driver');
            $table->boolean('active')->default(false);
            $table->json('config')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('courier_id')->constrained();
            $table->string('consignment_id')->nullable()->index();
            $table->string('tracking_code')->nullable();
            $table->string('status')->default('booked');
            $table->decimal('cod_amount', 14, 2)->default(0);
            $table->decimal('cost', 14, 2)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('booked_at')->nullable();
            $table->timestamps();
            $table->unique(['invoice_id', 'courier_id', 'consignment_id']);
        });

        // Active when credentials are enabled in Integrations or configured via env/config.
        $enabled = Schema::hasTable('integrations')
            ? DB::table('integrations')->where('is_enabled', true)->pluck('key')->all()
            : [];
        $configured = [
            'steadfast' => filled(config('services.steadfast.api_key')),
            'pathao' => filled(config('services.pathao.client_id')),
            'carrybee' => filled(config('services.carrybee.client_id')),
        ];

        foreach ([['steadfast', 'Steadfast'], ['pathao', 'Pathao'], ['carrybee', 'Carrybee']] as $i => [$code, $name]) {
            DB::table('couriers')->insert([
                'code' => $code, 'name' => $name, 'driver' => $code,
                'active' => in_array($code, $enabled, true) || $configured[$code],
                'sort' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('couriers');
    }
};
