<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checklist_templates', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('name');
            $table->foreignId('department_id')->nullable()->constrained('departments', 'id', 'fk_checklist_templates_department_id')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('checklist_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_template_id')->constrained('checklist_templates', 'id', 'fk_checklist_template_items_checklist_template_id')->cascadeOnDelete();
            $table->string('title');
            $table->string('category', 50)->nullable();
            $table->string('owner_type', 40)->default('role');
            $table->string('owner_value')->nullable();
            $table->integer('due_offset_days')->default(0);
            $table->boolean('is_mandatory')->default(true);
            $table->boolean('requires_evidence')->default(false);
            $table->integer('sequence')->default(0);
            $table->timestamps();
        });

        Schema::create('checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_checklists_employee_id')->restrictOnDelete();
            $table->string('type', 40);
            $table->foreignId('checklist_template_id')->nullable()->constrained('checklist_templates', 'id', 'fk_checklists_checklist_template_id')->nullOnDelete();
            $table->date('base_date');
            $table->string('status', 40)->default('open');
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_id')->constrained('checklists', 'id', 'fk_checklist_items_checklist_id')->cascadeOnDelete();
            $table->string('title');
            $table->string('category', 50)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users', 'id', 'fk_checklist_items_owner_id')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->boolean('is_mandatory')->default(true);
            $table->boolean('requires_evidence')->default(false);
            $table->string('status', 40)->default('pending');
            $table->string('evidence_path')->nullable();
            $table->text('remarks')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users', 'id', 'fk_checklist_items_completed_by')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('probations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_probations_employee_id')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->date('original_end_date')->nullable();
            $table->string('status', 40)->default('active');
            $table->text('extension_reason')->nullable();
            $table->date('confirmed_on')->nullable();
            $table->timestamps();
            $table->index(['end_date', 'status'], 'ix_probations_end_date_status');
        });

        Schema::create('probation_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('probation_id')->constrained('probations', 'id', 'fk_probation_reviews_probation_id')->cascadeOnDelete();
            $table->integer('day_mark');
            $table->date('due_date');
            $table->foreignId('reviewer_id')->nullable()->constrained('employees', 'id', 'fk_probation_reviews_reviewer_id')->nullOnDelete();
            $table->decimal('rating', 9, 2)->nullable();
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->string('recommendation', 40)->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['probation_id', 'day_mark'], 'uq_probation_reviews_probation_id_day_mark');
        });

        Schema::create('confirmation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('probation_id')->constrained('probations', 'id', 'fk_confirmation_requests_probation_id')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_confirmation_requests_employee_id')->restrictOnDelete();
            $table->string('action', 40);
            $table->date('extend_to')->nullable();
            $table->text('reason')->nullable();
            $table->decimal('revised_annual_ctc', 14, 2)->nullable();
            $table->string('status', 30)->default('draft');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('confirmation_requests');
        Schema::dropIfExists('probation_reviews');
        Schema::dropIfExists('probations');
        Schema::dropIfExists('checklist_items');
        Schema::dropIfExists('checklists');
        Schema::dropIfExists('checklist_template_items');
        Schema::dropIfExists('checklist_templates');
        Schema::enableForeignKeyConstraints();
    }
};
