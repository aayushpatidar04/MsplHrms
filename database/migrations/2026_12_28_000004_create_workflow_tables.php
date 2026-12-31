<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('request_type', 50);
            $table->string('name');
            $table->integer('version')->default(1);
            $table->foreignId('company_id')->nullable()->constrained('companies', 'id', 'fk_workflow_definitions_company_id')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'fk_workflow_definitions_branch_id')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments', 'id', 'fk_workflow_definitions_department_id')->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained('designations', 'id', 'fk_workflow_definitions_designation_id')->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('grades', 'id', 'fk_workflow_definitions_grade_id')->nullOnDelete();
            $table->integer('hierarchy_level')->nullable();
            $table->decimal('min_amount', 14, 2)->nullable();
            $table->decimal('max_amount', 14, 2)->nullable();
            $table->decimal('min_days', 18, 4)->nullable();
            $table->decimal('max_days', 18, 4)->nullable();
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['request_type', 'is_active'], 'ix_workflow_definitions_request_type_is_active');
        });

        Schema::create('workflow_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_definition_id')->constrained('workflow_definitions', 'id', 'fk_workflow_steps_workflow_definition_id')->cascadeOnDelete();
            $table->integer('sequence');
            $table->string('name');
            $table->string('approver_type', 40);
            $table->string('approver_value')->nullable();
            $table->decimal('min_amount', 14, 2)->nullable();
            $table->decimal('min_days', 18, 4)->nullable();
            $table->boolean('require_all')->default(false);
            $table->boolean('is_final_processing')->default(false);
            $table->integer('deadline_hours')->default(48);
            $table->string('escalate_to_type', 50)->nullable();
            $table->string('escalate_to_value')->nullable();
            $table->foreignId('alternate_user_id')->nullable()->constrained('users', 'id', 'fk_workflow_steps_alternate_user_id')->nullOnDelete();
            $table->timestamps();
            $table->unique(['workflow_definition_id', 'sequence', 'name'], 'uq_workflow_steps_workflow_definition_id_sequence_name');
        });

        Schema::create('workflow_instances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_definition_id')->constrained('workflow_definitions', 'id', 'fk_workflow_instances_workflow_definition_id')->restrictOnDelete();
            $table->string('request_type', 50);
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('employee_id')->nullable()->constrained('employees', 'id', 'fk_workflow_instances_employee_id')->nullOnDelete();
            $table->foreignId('initiator_id')->constrained('users', 'id', 'fk_workflow_instances_initiator_id')->restrictOnDelete();
            $table->string('title');
            $table->decimal('amount', 14, 2)->nullable();
            $table->decimal('days', 18, 4)->nullable();
            $table->string('status', 40)->default('pending_approval');
            $table->integer('current_sequence')->default(1);
            $table->integer('record_version')->default(1);
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id'], 'ix_workflow_instances_subject_type_subject_id');
            $table->index(['status'], 'ix_workflow_instances_status');
            $table->index(['employee_id'], 'ix_workflow_instances_employee_id');
        });

        Schema::create('workflow_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_instance_id')->constrained('workflow_instances', 'id', 'fk_workflow_tasks_workflow_instance_id')->cascadeOnDelete();
            $table->foreignId('workflow_step_id')->constrained('workflow_steps', 'id', 'fk_workflow_tasks_workflow_step_id')->restrictOnDelete();
            $table->integer('sequence');
            $table->foreignId('assignee_id')->constrained('users', 'id', 'fk_workflow_tasks_assignee_id')->restrictOnDelete();
            $table->foreignId('original_assignee_id')->nullable()->constrained('users', 'id', 'fk_workflow_tasks_original_assignee_id')->nullOnDelete();
            $table->string('status', 40)->default('pending');
            $table->dateTime('due_at')->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->dateTime('escalated_at')->nullable();
            $table->dateTime('acted_at')->nullable();
            $table->text('comments')->nullable();
            $table->timestamps();
            $table->index(['assignee_id', 'status'], 'ix_workflow_tasks_assignee_id_status');
            $table->index(['workflow_instance_id', 'sequence'], 'ix_workflow_tasks_workflow_instance_id_sequence');
        });

        Schema::create('workflow_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_instance_id')->constrained('workflow_instances', 'id', 'fk_workflow_actions_workflow_instance_id')->cascadeOnDelete();
            $table->foreignId('workflow_task_id')->nullable()->constrained('workflow_tasks', 'id', 'fk_workflow_actions_workflow_task_id')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users', 'id', 'fk_workflow_actions_user_id')->nullOnDelete();
            $table->string('action', 40);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->text('comments')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('workflow_actions');
        Schema::dropIfExists('workflow_tasks');
        Schema::dropIfExists('workflow_instances');
        Schema::dropIfExists('workflow_steps');
        Schema::dropIfExists('workflow_definitions');
        Schema::enableForeignKeyConstraints();
    }
};
