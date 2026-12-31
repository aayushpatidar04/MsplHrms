<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name');
            $table->boolean('is_salary_advance')->default(false);
            $table->decimal('max_amount', 14, 2)->nullable();
            $table->integer('max_instalments')->default(12);
            $table->decimal('interest_percent', 9, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_loan_types_code');
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_loans_employee_id')->restrictOnDelete();
            $table->foreignId('loan_type_id')->constrained('loan_types', 'id', 'fk_loans_loan_type_id')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->integer('instalments')->default(1);
            $table->string('start_month', 7);
            $table->text('purpose');
            $table->decimal('interest_amount', 14, 2)->default(0);
            $table->decimal('total_repayable', 14, 2)->default(0);
            $table->decimal('outstanding', 14, 2)->default(0);
            $table->date('disbursed_on')->nullable();
            $table->string('status', 30)->default('draft');
            $table->timestamps();
        });

        Schema::create('loan_instalments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained('loans', 'id', 'fk_loan_instalments_loan_id')->cascadeOnDelete();
            $table->integer('number');
            $table->string('due_month', 7);
            $table->decimal('amount', 14, 2);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->string('status', 40)->default('due');
            $table->foreignId('payslip_id')->nullable()->constrained('payslips', 'id', 'fk_loan_instalments_payslip_id')->nullOnDelete();
            $table->date('paid_on')->nullable();
            $table->timestamps();
            $table->unique(['loan_id', 'number'], 'uq_loan_instalments_loan_id_number');
            $table->index(['due_month', 'status'], 'ix_loan_instalments_due_month_status');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('loan_instalments');
        Schema::dropIfExists('loans');
        Schema::dropIfExists('loan_types');
        Schema::enableForeignKeyConstraints();
    }
};
