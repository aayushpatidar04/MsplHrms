<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manpower_requisitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_manpower_requisitions_company_id')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches', 'id', 'fk_manpower_requisitions_branch_id')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments', 'id', 'fk_manpower_requisitions_department_id')->restrictOnDelete();
            $table->foreignId('designation_id')->constrained('designations', 'id', 'fk_manpower_requisitions_designation_id')->restrictOnDelete();
            $table->foreignId('requested_by_id')->nullable()->constrained('employees', 'id', 'fk_manpower_requisitions_requested_by_id')->nullOnDelete();
            $table->foreignId('replacement_for_id')->nullable()->constrained('employees', 'id', 'fk_manpower_requisitions_replacement_for_id')->nullOnDelete();
            $table->integer('positions')->default(1);
            $table->decimal('budget_annual_ctc', 14, 2)->default(0);
            $table->date('required_by')->nullable();
            $table->text('justification');
            $table->string('status', 30)->default('draft');
            $table->timestamps();
        });

        Schema::create('job_descriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('designation_id')->constrained('designations', 'id', 'fk_job_descriptions_designation_id')->restrictOnDelete();
            $table->string('title');
            $table->longText('responsibilities');
            $table->longText('requirements')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('vacancies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manpower_requisition_id')->nullable()->constrained('manpower_requisitions', 'id', 'fk_vacancies_manpower_requisition_id')->nullOnDelete();
            $table->foreignId('job_description_id')->nullable()->constrained('job_descriptions', 'id', 'fk_vacancies_job_description_id')->nullOnDelete();
            $table->foreignId('branch_id')->constrained('branches', 'id', 'fk_vacancies_branch_id')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments', 'id', 'fk_vacancies_department_id')->restrictOnDelete();
            $table->foreignId('designation_id')->constrained('designations', 'id', 'fk_vacancies_designation_id')->restrictOnDelete();
            $table->string('title');
            $table->integer('positions')->default(1);
            $table->integer('filled')->default(0);
            $table->date('opened_on');
            $table->date('target_date')->nullable();
            $table->date('closed_on')->nullable();
            $table->decimal('recruitment_cost', 14, 2)->default(0);
            $table->string('status', 40)->default('open');
            $table->timestamps();
        });

        Schema::create('candidates', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('email');
            $table->string('phone', 20);
            $table->string('source', 40)->default('other');
            $table->string('current_company')->nullable();
            $table->decimal('experience_years', 9, 2)->default(0);
            $table->decimal('current_ctc', 14, 2)->nullable();
            $table->decimal('expected_ctc', 14, 2)->nullable();
            $table->integer('notice_days')->nullable();
            $table->text('skills')->nullable();
            $table->string('resume_path')->nullable();
            $table->timestamps();
            $table->index(['email'], 'ix_candidates_email');
        });

        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vacancy_id')->constrained('vacancies', 'id', 'fk_job_applications_vacancy_id')->restrictOnDelete();
            $table->foreignId('candidate_id')->constrained('candidates', 'id', 'fk_job_applications_candidate_id')->restrictOnDelete();
            $table->string('stage', 40)->default('applied');
            $table->decimal('score', 9, 2)->default(0);
            $table->date('applied_on');
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->unique(['vacancy_id', 'candidate_id'], 'uq_job_applications_vacancy_id_candidate_id');
        });

        Schema::create('interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained('job_applications', 'id', 'fk_interviews_job_application_id')->cascadeOnDelete();
            $table->string('round');
            $table->string('type', 40)->default('technical');
            $table->dateTime('scheduled_at');
            $table->string('mode', 40)->default('in_person');
            $table->string('location')->nullable();
            $table->string('status', 40)->default('scheduled');
            $table->timestamps();
        });

        Schema::create('interview_panelists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interview_id')->constrained('interviews', 'id', 'fk_interview_panelists_interview_id')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_interview_panelists_employee_id')->restrictOnDelete();
            $table->decimal('technical_score', 9, 2)->nullable();
            $table->decimal('communication_score', 9, 2)->nullable();
            $table->decimal('culture_score', 9, 2)->nullable();
            $table->string('recommendation', 40)->nullable();
            $table->text('feedback')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['interview_id', 'employee_id'], 'uq_interview_panelists_interview_id_employee_id');
        });

        Schema::create('job_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained('job_applications', 'id', 'fk_job_offers_job_application_id')->restrictOnDelete();
            $table->decimal('annual_ctc', 14, 2);
            $table->date('joining_date');
            $table->date('valid_until')->nullable();
            $table->text('terms')->nullable();
            $table->string('status', 30)->default('draft');
            $table->dateTime('accepted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('candidate_communications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_id')->constrained('candidates', 'id', 'fk_candidate_communications_candidate_id')->cascadeOnDelete();
            $table->string('channel', 40);
            $table->string('direction', 40)->default('out');
            $table->text('summary');
            $table->dateTime('occurred_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('candidate_communications');
        Schema::dropIfExists('job_offers');
        Schema::dropIfExists('interview_panelists');
        Schema::dropIfExists('interviews');
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('candidates');
        Schema::dropIfExists('vacancies');
        Schema::dropIfExists('job_descriptions');
        Schema::dropIfExists('manpower_requisitions');
        Schema::enableForeignKeyConstraints();
    }
};
