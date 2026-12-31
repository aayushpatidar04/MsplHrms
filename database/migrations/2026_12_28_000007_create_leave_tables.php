<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name');
            $table->boolean('is_paid')->default(true);
            $table->boolean('allow_half_day')->default(true);
            $table->integer('requires_document_after_days')->nullable();
            $table->string('gender', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_leave_types_code');
        });

        Schema::create('leave_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_type_id')->constrained('leave_types', 'id', 'fk_leave_policies_leave_type_id')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_leave_policies_company_id')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'fk_leave_policies_branch_id')->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('grades', 'id', 'fk_leave_policies_grade_id')->nullOnDelete();
            $table->decimal('annual_quota', 9, 2)->default(0);
            $table->string('accrual', 40)->default('monthly');
            $table->decimal('max_carry_forward', 9, 2)->default(0);
            $table->decimal('max_consecutive_days', 9, 2)->nullable();
            $table->boolean('encashable')->default(false);
            $table->boolean('allow_negative')->default(false);
            $table->integer('min_service_days')->default(0);
            $table->integer('expires_after_days')->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
        });

        Schema::create('leave_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_leave_balances_employee_id')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types', 'id', 'fk_leave_balances_leave_type_id')->restrictOnDelete();
            $table->integer('year');
            $table->decimal('balance', 9, 2)->default(0);
            $table->decimal('pending', 9, 2)->default(0);
            $table->timestamps();
            $table->unique(['employee_id', 'leave_type_id', 'year'], 'uq_leave_balances_employee_id_leave_type_id_year');
        });

        Schema::create('leave_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_leave_ledger_entries_employee_id')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types', 'id', 'fk_leave_ledger_entries_leave_type_id')->restrictOnDelete();
            $table->integer('year');
            $table->string('entry_type', 40);
            $table->decimal('days', 9, 2);
            $table->decimal('balance_after', 9, 2);
            $table->date('entry_date');
            $table->string('reference', 100)->nullable();
            $table->string('remarks')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'leave_type_id', 'year'], 'ix_leave_ledger_entries_employee_id_leave_type_id_year');
            $table->unique(['employee_id', 'leave_type_id', 'entry_type', 'reference'], 'uq_leave_ledger_entries_employee_id_leave_type_id_en_62849');
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_leave_requests_employee_id')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types', 'id', 'fk_leave_requests_leave_type_id')->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->boolean('is_half_day')->default(false);
            $table->string('half_day_session', 40)->nullable();
            $table->decimal('days', 9, 2)->default(0);
            $table->text('reason');
            $table->foreignId('handover_employee_id')->nullable()->constrained('employees', 'id', 'fk_leave_requests_handover_employee_id')->nullOnDelete();
            $table->text('handover_notes')->nullable();
            $table->string('document_path')->nullable();
            $table->string('status', 30)->default('draft');
            $table->timestamps();
            $table->index(['employee_id', 'from_date'], 'ix_leave_requests_employee_id_from_date');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_ledger_entries');
        Schema::dropIfExists('leave_balances');
        Schema::dropIfExists('leave_policies');
        Schema::dropIfExists('leave_types');
        Schema::enableForeignKeyConstraints();
    }
};
