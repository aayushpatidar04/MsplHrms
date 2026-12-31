<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hierarchy_levels', function (Blueprint $table) {
            $table->id();
            $table->integer('level');
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['level'], 'uq_hierarchy_levels_level');
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('pan', 20)->nullable();
            $table->string('tan', 20)->nullable();
            $table->string('gstin', 20)->nullable();
            $table->string('pf_code', 50)->nullable();
            $table->string('esic_code', 50)->nullable();
            $table->integer('fy_start_month')->default(4);
            $table->string('currency', 3)->default('INR');
            $table->string('timezone')->default('Asia/Kolkata');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_companies_code');
        });

        Schema::create('cost_centres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_cost_centres_company_id')->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('sap_code', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code'], 'uq_cost_centres_company_id_code');
        });

        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name');
            $table->integer('rank')->default(0);
            $table->integer('notice_days')->default(30);
            $table->integer('probation_months')->default(6);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_grades_code');
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_branches_company_id')->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->integer('geofence_radius_m')->default(200);
            $table->json('weekly_offs')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('legacy_name')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'code'], 'uq_branches_company_id_code');
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_departments_company_id')->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('departments', 'id', 'fk_departments_parent_id')->nullOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->foreignId('head_employee_id')->nullable();
            $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres', 'id', 'fk_departments_cost_centre_id')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('legacy_id')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'code'], 'uq_departments_company_id_code');
        });

        Schema::create('department_branch', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained('departments', 'id', 'fk_department_branch_department_id')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches', 'id', 'fk_department_branch_branch_id')->cascadeOnDelete();
            $table->foreignId('head_employee_id')->nullable();
            $table->timestamps();
            $table->unique(['department_id', 'branch_id'], 'uq_department_branch_department_id_branch_id');
        });

        Schema::create('job_functions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained('departments', 'id', 'fk_job_functions_department_id')->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_job_functions_code');
        });

        Schema::create('designations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name');
            $table->integer('hierarchy_level')->default(4);
            $table->foreignId('grade_id')->nullable()->constrained('grades', 'id', 'fk_designations_grade_id')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_designations_code');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('companies', 'id', 'fk_settings_company_id')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'fk_settings_branch_id')->nullOnDelete();
            $table->string('group', 50);
            $table->string('key', 100);
            $table->json('value')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'branch_id', 'key'], 'uq_settings_company_id_branch_id_key');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('settings');
        Schema::dropIfExists('designations');
        Schema::dropIfExists('job_functions');
        Schema::dropIfExists('department_branch');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('grades');
        Schema::dropIfExists('cost_centres');
        Schema::dropIfExists('companies');
        Schema::dropIfExists('hierarchy_levels');
        Schema::enableForeignKeyConstraints();
    }
};
