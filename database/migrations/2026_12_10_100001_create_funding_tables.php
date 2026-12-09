<?php

use App\Support\FundingBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tagged = ['products', 'purchase_imports', 'invoice_items', 'capital_transactions'];

    public function up(): void
    {
        Schema::create('funders', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_owner')->default(false);
            $table->boolean('return_capital')->default(true);
            $table->decimal('profit_share_pct', 5, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('funder_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('funder_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // capital_in|capital_returned|profit_paid|adjustment
            $table->decimal('amount', 14, 2);
            $table->date('date');
            $table->foreignId('cash_account_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        foreach ($this->tagged as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('funder_id')->nullable()->constrained('funders')->nullOnDelete();
            });
        }

        FundingBackfill::run();
    }

    public function down(): void
    {
        foreach ($this->tagged as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('funder_id');
            });
        }

        Schema::dropIfExists('funder_ledger_entries');
        Schema::dropIfExists('funders');
    }
};
