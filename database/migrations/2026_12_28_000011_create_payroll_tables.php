<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name');
            $table->string('type', 40);
            $table->string('calculation', 40)->default('fixed');
            $table->decimal('percent', 9, 2)->nullable();
            $table->string('percent_of', 100)->nullable();
            $table->boolean('is_wage')->default(false);
            $table->boolean('is_taxable')->default(true);
            $table->boolean('prorate')->default(true);
            $table->boolean('in_ctc')->default(true);
            $table->integer('sequence')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_salary_components_code');
        });

        Schema::create('salary_structures', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('grade_id')->nullable()->constrained('grades', 'id', 'fk_salary_structures_grade_id')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('salary_structure_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_structure_id')->constrained('salary_structures', 'id', 'fk_salary_structure_items_salary_structure_id')->cascadeOnDelete();
            $table->foreignId('salary_component_id')->constrained('salary_components', 'id', 'fk_salary_structure_items_salary_component_id')->restrictOnDelete();
            $table->decimal('percent', 9, 2)->nullable();
            $table->string('percent_of', 100)->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->timestamps();
            $table->unique(['salary_structure_id', 'salary_component_id'], 'uq_salary_structure_items_salary_structure_id_salary_29514');
        });

        Schema::create('employee_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_employee_salaries_employee_id')->restrictOnDelete();
            $table->foreignId('salary_structure_id')->constrained('salary_structures', 'id', 'fk_employee_salaries_salary_structure_id')->restrictOnDelete();
            $table->decimal('annual_ctc', 14, 2);
            $table->decimal('monthly_gross', 14, 2);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users', 'id', 'fk_employee_salaries_approved_by')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'effective_from'], 'ix_employee_salaries_employee_id_effective_from');
        });

        Schema::create('employee_salary_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_salary_id')->constrained('employee_salaries', 'id', 'fk_employee_salary_items_employee_salary_id')->cascadeOnDelete();
            $table->foreignId('salary_component_id')->constrained('salary_components', 'id', 'fk_employee_salary_items_salary_component_id')->restrictOnDelete();
            $table->decimal('amount', 14, 2)->default(0);
            $table->timestamps();
            $table->unique(['employee_salary_id', 'salary_component_id'], 'uq_employee_salary_items_employee_salary_id_salary_c_13900');
        });

        Schema::create('statutory_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->string('state')->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->json('config');
            $table->text('source_note')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users', 'id', 'fk_statutory_rules_verified_by')->nullOnDelete();
            $table->timestamps();
            $table->index(['code', 'state', 'effective_from'], 'ix_statutory_rules_code_state_effective_from');
        });

        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_payroll_periods_company_id')->restrictOnDelete();
            $table->string('month', 7);
            $table->date('start_date');
            $table->date('end_date');
            $table->date('attendance_cutoff')->nullable();
            $table->date('pay_date')->nullable();
            $table->string('status', 40)->default('open');
            $table->foreignId('calculated_by')->nullable()->constrained('users', 'id', 'fk_payroll_periods_calculated_by')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users', 'id', 'fk_payroll_periods_verified_by')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users', 'id', 'fk_payroll_periods_approved_by')->nullOnDelete();
            $table->dateTime('locked_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'month'], 'uq_payroll_periods_company_id_month');
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods', 'id', 'fk_payslips_payroll_period_id')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_payslips_employee_id')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches', 'id', 'fk_payslips_branch_id')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments', 'id', 'fk_payslips_department_id')->restrictOnDelete();
            $table->decimal('days_in_month', 9, 2);
            $table->decimal('payable_days', 9, 2);
            $table->decimal('lop_days', 9, 2)->default(0);
            $table->decimal('gross_earnings', 14, 2)->default(0);
            $table->decimal('total_deductions', 14, 2)->default(0);
            $table->decimal('net_pay', 14, 2)->default(0);
            $table->decimal('employer_cost', 14, 2)->default(0);
            $table->decimal('ctc_month', 14, 2)->default(0);
            $table->string('status', 40)->default('draft');
            $table->json('snapshot')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
            $table->unique(['payroll_period_id', 'employee_id'], 'uq_payslips_payroll_period_id_employee_id');
        });

        Schema::create('payslip_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payslip_id')->constrained('payslips', 'id', 'fk_payslip_lines_payslip_id')->cascadeOnDelete();
            $table->string('component_code', 30);
            $table->string('name');
            $table->string('type', 40);
            $table->decimal('amount', 14, 2);
            $table->json('basis')->nullable();
            $table->integer('sequence')->default(0);
            $table->timestamps();
        });

        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_payroll_adjustments_employee_id')->restrictOnDelete();
            $table->string('month', 7);
            $table->string('component_code', 30);
            $table->string('name');
            $table->string('type', 40);
            $table->decimal('amount', 14, 2);
            $table->text('reason');
            $table->foreignId('reversal_of_payslip_id')->nullable()->constrained('payslips', 'id', 'fk_payroll_adjustments_reversal_of_payslip_id')->nullOnDelete();
            $table->string('status', 30)->default('draft');
            $table->string('source_type', 50)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('applied_payslip_id')->nullable()->constrained('payslips', 'id', 'fk_payroll_adjustments_applied_payslip_id')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'month'], 'ix_payroll_adjustments_employee_id_month');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('payroll_adjustments');
        Schema::dropIfExists('payslip_lines');
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_periods');
        Schema::dropIfExists('statutory_rules');
        Schema::dropIfExists('employee_salary_items');
        Schema::dropIfExists('employee_salaries');
        Schema::dropIfExists('salary_structure_items');
        Schema::dropIfExists('salary_structures');
        Schema::dropIfExists('salary_components');
        Schema::enableForeignKeyConstraints();
    }
};
