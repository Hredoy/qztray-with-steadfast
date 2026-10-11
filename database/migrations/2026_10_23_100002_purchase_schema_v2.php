<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_imports', function (Blueprint $t) {
            // enum(pending|confirmed) -> string so draft|ordered|partial|received|cancelled fit
            $t->string('status', 20)->default('draft')->change();
            $t->string('source', 20)->default('import')->after('status'); // import | manual
            $t->foreignId('warehouse_id')->nullable()->after('source')->constrained('warehouses')->nullOnDelete();
            $t->date('expected_at')->nullable()->after('warehouse_id');
            $t->text('notes')->nullable()->after('expected_at');
            $t->decimal('discount', 14, 2)->default(0)->after('notes');
            $t->decimal('tax', 14, 2)->default(0)->after('discount');
        });

        DB::table('purchase_imports')->where('status', 'confirmed')->update(['status' => 'received']);
        DB::table('purchase_imports')->where('status', 'pending')->update(['status' => 'draft']);
        DB::table('purchase_imports')->update(['warehouse_id' => DB::table('warehouses')->where('is_default', true)->value('id')]);

        Schema::create('purchase_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_import_id')->constrained('purchase_imports')->cascadeOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $t->timestamp('received_at')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('purchase_receipt_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_receipt_id')->constrained('purchase_receipts')->cascadeOnDelete();
            $t->foreignId('purchase_import_item_id')->constrained('purchase_import_items')->cascadeOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->unsignedInteger('quantity');
            $t->decimal('unit_cost', 14, 2)->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_receipt_items');
        Schema::dropIfExists('purchase_receipts');

        DB::table('purchase_imports')->where('status', 'received')->update(['status' => 'confirmed']);
        DB::table('purchase_imports')->where('status', '!=', 'confirmed')->update(['status' => 'pending']);

        Schema::table('purchase_imports', function (Blueprint $t) {
            $t->dropConstrainedForeignId('warehouse_id');
            $t->dropColumn(['source', 'expected_at', 'notes', 'discount', 'tax']);
            $t->enum('status', ['pending', 'confirmed'])->default('pending')->change();
        });
    }
};
