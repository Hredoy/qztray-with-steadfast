<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('designation_id')->unique()->constrained()->cascadeOnDelete();
            $t->decimal('base', 12, 2)->default(0);
            $t->decimal('entry_rate', 10, 2)->default(0);
            $t->decimal('packaging_rate', 10, 2)->default(0);
            $t->timestamps();
        });

        // One row only for employees an admin has touched. NULL means "follow the designation template".
        Schema::create('employee_salaries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->boolean('on_payroll')->nullable();
            $t->decimal('base', 12, 2)->nullable();
            $t->decimal('entry_rate', 10, 2)->nullable();
            $t->decimal('packaging_rate', 10, 2)->nullable();
            $t->timestamps();
        });

        Schema::create('salary_adjustments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->char('month', 7);
            $t->string('type', 10); // bonus | deduction
            $t->decimal('amount', 12, 2);
            $t->string('note');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['month', 'user_id']);
        });

        // Frozen at generation. A deleted account keeps its payslips (pay records), hence the name snapshot.
        Schema::create('payslips', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->char('month', 7);
            $t->string('employee_name');
            $t->string('designation')->nullable();
            $t->decimal('base', 12, 2);
            $t->decimal('entry_rate', 10, 2);
            $t->decimal('packaging_rate', 10, 2);
            $t->unsignedInteger('entries');
            $t->unsignedInteger('packagings');
            $t->decimal('bonus', 12, 2);
            $t->decimal('deduction', 12, 2);
            $t->decimal('net', 12, 2);
            $t->json('adjustments')->nullable();
            $t->string('status', 10)->default('finalised'); // finalised | paid
            $t->date('paid_at')->nullable();
            $t->string('paid_method', 20)->nullable();
            $t->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'month']);
            $t->index('month');
        });
    }

    public function down(): void
    {
        foreach (['payslips', 'salary_adjustments', 'employee_salaries', 'salary_templates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
