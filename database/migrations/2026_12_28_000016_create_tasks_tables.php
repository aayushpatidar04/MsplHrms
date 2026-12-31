<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('owner_id')->constrained('employees', 'id', 'fk_tasks_owner_id')->restrictOnDelete();
            $table->foreignId('assigned_by_id')->nullable()->constrained('employees', 'id', 'fk_tasks_assigned_by_id')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments', 'id', 'fk_tasks_department_id')->nullOnDelete();
            $table->string('priority', 40)->default('medium');
            $table->date('start_date')->nullable();
            $table->date('due_date');
            $table->integer('progress')->default(0);
            $table->string('status', 40)->default('open');
            $table->string('recurrence', 40)->default('none');
            $table->text('completion_note')->nullable();
            $table->string('evidence_path')->nullable();
            $table->text('delay_reason')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users', 'id', 'fk_tasks_verified_by')->nullOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('escalated_at')->nullable();
            $table->foreignId('parent_task_id')->nullable()->constrained('tasks', 'id', 'fk_tasks_parent_task_id')->nullOnDelete();
            $table->timestamps();
            $table->index(['owner_id', 'status'], 'ix_tasks_owner_id_status');
            $table->index(['due_date', 'status'], 'ix_tasks_due_date_status');
        });

        Schema::create('task_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks', 'id', 'fk_task_members_task_id')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_task_members_employee_id')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['task_id', 'employee_id'], 'uq_task_members_task_id_employee_id');
        });

        Schema::create('task_dependencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks', 'id', 'fk_task_dependencies_task_id')->cascadeOnDelete();
            $table->foreignId('depends_on_id')->constrained('tasks', 'id', 'fk_task_dependencies_depends_on_id')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['task_id', 'depends_on_id'], 'uq_task_dependencies_task_id_depends_on_id');
        });

        Schema::create('task_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks', 'id', 'fk_task_milestones_task_id')->cascadeOnDelete();
            $table->string('title');
            $table->date('due_date')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('user_id')->constrained('users', 'id', 'fk_comments_user_id')->restrictOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->timestamps();
            $table->index(['subject_type', 'subject_id'], 'ix_comments_subject_type_subject_id');
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('uploaded_by')->nullable()->constrained('users', 'id', 'fk_attachments_uploaded_by')->nullOnDelete();
            $table->string('original_name');
            $table->string('path');
            $table->string('mime', 100)->nullable();
            $table->integer('size')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id'], 'ix_attachments_subject_type_subject_id');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('comments');
        Schema::dropIfExists('task_milestones');
        Schema::dropIfExists('task_dependencies');
        Schema::dropIfExists('task_members');
        Schema::dropIfExists('tasks');
        Schema::enableForeignKeyConstraints();
    }
};
