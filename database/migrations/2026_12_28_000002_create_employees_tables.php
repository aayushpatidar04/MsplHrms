<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_employees_company_id')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches', 'id', 'fk_employees_branch_id')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments', 'id', 'fk_employees_department_id')->restrictOnDelete();
            $table->foreignId('job_function_id')->nullable()->constrained('job_functions', 'id', 'fk_employees_job_function_id')->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained('designations', 'id', 'fk_employees_designation_id')->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('grades', 'id', 'fk_employees_grade_id')->nullOnDelete();
            $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres', 'id', 'fk_employees_cost_centre_id')->nullOnDelete();
            $table->foreignId('reporting_manager_id')->nullable()->constrained('employees', 'id', 'fk_employees_reporting_manager_id')->nullOnDelete();
            $table->integer('hierarchy_level')->default(4);
            $table->string('employee_code', 30);
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('gender', 40)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('marital_status', 40)->nullable();
            $table->string('blood_group', 10)->nullable();
            $table->string('personal_email')->nullable();
            $table->string('work_email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->text('address')->nullable();
            $table->text('permanent_address')->nullable();
            $table->string('photo_path')->nullable();
            $table->date('joining_date')->nullable();
            $table->date('confirmation_date')->nullable();
            $table->string('employment_category', 40)->default('office');
            $table->string('employment_type', 40)->default('permanent');
            $table->string('status', 40)->default('draft');
            $table->date('retirement_date')->nullable();
            $table->date('last_working_day')->nullable();
            $table->boolean('is_disabled_person')->default(false);
            $table->unsignedBigInteger('legacy_id')->nullable();
            $table->timestamps();
            $table->unique(['employee_code'], 'uq_employees_employee_code');
            $table->index(['status'], 'ix_employees_status');
            $table->index(['branch_id', 'department_id', 'status'], 'ix_employees_branch_id_department_id_status');
            $table->index(['reporting_manager_id'], 'ix_employees_reporting_manager_id');
        });

        Schema::create('employee_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_employee_assignments_employee_id')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches', 'id', 'fk_employee_assignments_branch_id')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments', 'id', 'fk_employee_assignments_department_id')->restrictOnDelete();
            $table->foreignId('job_function_id')->nullable()->constrained('job_functions', 'id', 'fk_employee_assignments_job_function_id')->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained('designations', 'id', 'fk_employee_assignments_designation_id')->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('grades', 'id', 'fk_employee_assignments_grade_id')->nullOnDelete();
            $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres', 'id', 'fk_employee_assignments_cost_centre_id')->nullOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'effective_from'], 'ix_employee_assignments_employee_id_effective_from');
        });

        Schema::create('employee_additional_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_employee_additional_units_employee_id')->cascadeOnDelete();
            $table->string('unit_type', 40);
            $table->unsignedBigInteger('unit_id');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
        });

        Schema::create('reporting_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_reporting_lines_employee_id')->cascadeOnDelete();
            $table->foreignId('manager_id')->constrained('employees', 'id', 'fk_reporting_lines_manager_id')->restrictOnDelete();
            $table->string('type', 40)->default('primary');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'type', 'effective_from'], 'ix_reporting_lines_employee_id_type_effective_from');
            $table->index(['manager_id'], 'ix_reporting_lines_manager_id');
        });

        Schema::create('employee_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_employee_status_histories_employee_id')->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->date('effective_date');
            $table->text('remarks')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users', 'id', 'fk_employee_status_histories_changed_by')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('employee_emergency_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_employee_emergency_contacts_employee_id')->cascadeOnDelete();
            $table->string('name');
            $table->string('relationship');
            $table->string('phone', 20);
            $table->text('address')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_educations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_employee_educations_employee_id')->cascadeOnDelete();
            $table->string('qualification');
            $table->string('institution')->nullable();
            $table->integer('year')->nullable();
            $table->string('score', 50)->nullable();
            $table->timestamps();
        });

        Schema::create('employee_experiences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_employee_experiences_employee_id')->cascadeOnDelete();
            $table->string('organization');
            $table->string('designation')->nullable();
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->string('reason_for_leaving')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_employee_bank_accounts_employee_id')->cascadeOnDelete();
            $table->string('bank_name');
            $table->string('branch_name')->nullable();
            $table->string('account_holder');
            $table->text('account_number');
            $table->text('ifsc');
            $table->boolean('is_primary')->default(true);
            $table->dateTime('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users', 'id', 'fk_employee_bank_accounts_verified_by')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('employee_statutory_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_employee_statutory_details_employee_id')->cascadeOnDelete();
            $table->text('pan')->nullable();
            $table->string('aadhaar_last4', 4)->nullable();
            $table->text('uan')->nullable();
            $table->text('pf_number')->nullable();
            $table->text('esic_number')->nullable();
            $table->boolean('pf_applicable')->default(true);
            $table->boolean('pf_on_full_wages')->default(false);
            $table->boolean('esic_applicable')->default(true);
            $table->boolean('pt_applicable')->default(true);
            $table->boolean('lwf_applicable')->default(true);
            $table->string('tax_regime', 40)->default('new');
            $table->decimal('monthly_tds_override', 14, 2)->nullable();
            $table->timestamps();
            $table->unique(['employee_id'], 'uq_employee_statutory_details_employee_id');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('employee_statutory_details');
        Schema::dropIfExists('employee_bank_accounts');
        Schema::dropIfExists('employee_experiences');
        Schema::dropIfExists('employee_educations');
        Schema::dropIfExists('employee_emergency_contacts');
        Schema::dropIfExists('employee_status_histories');
        Schema::dropIfExists('reporting_lines');
        Schema::dropIfExists('employee_additional_units');
        Schema::dropIfExists('employee_assignments');
        Schema::dropIfExists('employees');
        Schema::enableForeignKeyConstraints();
    }
};
