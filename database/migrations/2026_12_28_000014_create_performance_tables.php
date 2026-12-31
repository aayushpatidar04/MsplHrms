<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competencies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category', 50)->nullable();
            $table->integer('max_score')->default(5);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('appraisal_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_appraisal_cycles_company_id')->restrictOnDelete();
            $table->string('name');
            $table->string('from_month', 7);
            $table->string('to_month', 7);
            $table->decimal('kpi_weight', 9, 2)->default(70);
            $table->decimal('competency_weight', 9, 2)->default(30);
            $table->date('due_date');
            $table->string('status', 40)->default('draft');
            $table->timestamps();
        });

        Schema::create('appraisals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appraisal_cycle_id')->constrained('appraisal_cycles', 'id', 'fk_appraisals_appraisal_cycle_id')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_appraisals_employee_id')->restrictOnDelete();
            $table->date('appraisal_date')->nullable();
            $table->decimal('kpi_average_score', 9, 2)->nullable();
            $table->decimal('kpi_average_rating', 9, 2)->nullable();
            $table->decimal('competency_score', 9, 2)->nullable();
            $table->decimal('final_score', 9, 2)->nullable();
            $table->text('self_comments')->nullable();
            $table->text('manager_comments')->nullable();
            $table->text('head_comments')->nullable();
            $table->decimal('increment_percent', 9, 2)->nullable();
            $table->foreignId('recommended_designation_id')->nullable()->constrained('designations', 'id', 'fk_appraisals_recommended_designation_id')->nullOnDelete();
            $table->text('training_recommendation')->nullable();
            $table->boolean('pip_required')->default(false);
            $table->date('next_appraisal_date')->nullable();
            $table->string('stage', 40)->default('self');
            $table->string('status', 30)->default('draft');
            $table->dateTime('acknowledged_at')->nullable();
            $table->timestamps();
            $table->unique(['appraisal_cycle_id', 'employee_id'], 'uq_appraisals_appraisal_cycle_id_employee_id');
        });

        Schema::create('appraisal_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appraisal_id')->constrained('appraisals', 'id', 'fk_appraisal_scores_appraisal_id')->cascadeOnDelete();
            $table->foreignId('competency_id')->constrained('competencies', 'id', 'fk_appraisal_scores_competency_id')->restrictOnDelete();
            $table->decimal('self_score', 9, 2)->nullable();
            $table->decimal('manager_score', 9, 2)->nullable();
            $table->text('comments')->nullable();
            $table->timestamps();
            $table->unique(['appraisal_id', 'competency_id'], 'uq_appraisal_scores_appraisal_id_competency_id');
        });

        Schema::create('improvement_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_improvement_plans_employee_id')->restrictOnDelete();
            $table->text('reason');
            $table->text('goals');
            $table->date('start_date');
            $table->date('end_date');
            $table->foreignId('reviewer_id')->nullable()->constrained('employees', 'id', 'fk_improvement_plans_reviewer_id')->nullOnDelete();
            $table->string('outcome', 40)->default('ongoing');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('improvement_plans');
        Schema::dropIfExists('appraisal_scores');
        Schema::dropIfExists('appraisals');
        Schema::dropIfExists('appraisal_cycles');
        Schema::dropIfExists('competencies');
        Schema::enableForeignKeyConstraints();
    }
};
