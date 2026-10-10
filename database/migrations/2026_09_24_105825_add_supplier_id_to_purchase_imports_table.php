<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_imports', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('supplier')->constrained()->nullOnDelete();
        });

        // Backfill: create/find a Supplier per distinct free-text supplier string.
        $imports = \DB::table('purchase_imports')->whereNotNull('supplier')->where('supplier', '!=', '')->get(['id', 'supplier']);
        $cache = [];

        foreach ($imports as $import) {
            $name = trim($import->supplier);

            if ($name === '') {
                continue;
            }

            if (! isset($cache[$name])) {
                $existing = \DB::table('suppliers')->where('name', $name)->first();

                $cache[$name] = $existing?->id ?? \DB::table('suppliers')->insertGetId([
                    'name' => $name,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            \DB::table('purchase_imports')->where('id', $import->id)->update(['supplier_id' => $cache[$name]]);
        }
    }

    public function down(): void
    {
        Schema::table('purchase_imports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
    }
};
