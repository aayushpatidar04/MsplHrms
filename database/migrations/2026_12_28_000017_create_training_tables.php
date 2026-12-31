<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skills', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('manufacturer')->nullable();
            $table->string('equipment_category')->nullable();
            $table->string('product_model')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employee_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_employee_skills_employee_id')->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained('skills', 'id', 'fk_employee_skills_skill_id')->restrictOnDelete();
            $table->integer('level')->default(1);
            $table->integer('required_level')->nullable();
            $table->boolean('certified')->default(false);
            $table->date('assessed_on')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'skill_id'], 'uq_employee_skills_employee_id_skill_id');
        });

        Schema::create('trainings', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type', 40)->default('internal');
            $table->foreignId('skill_id')->nullable()->constrained('skills', 'id', 'fk_trainings_skill_id')->nullOnDelete();
            $table->decimal('cost', 14, 2)->default(0);
            $table->string('material_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_trainings_code');
        });

        Schema::create('training_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_id')->constrained('trainings', 'id', 'fk_training_sessions_training_id')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'fk_training_sessions_branch_id')->nullOnDelete();
            $table->string('trainer')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('venue')->nullable();
            $table->integer('capacity')->default(20);
            $table->string('status', 40)->default('planned');
            $table->timestamps();
        });

        Schema::create('training_nominations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_session_id')->constrained('training_sessions', 'id', 'fk_training_nominations_training_session_id')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_training_nominations_employee_id')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->string('status', 30)->default('draft');
            $table->boolean('attended')->default(false);
            $table->decimal('assessment_score', 9, 2)->nullable();
            $table->decimal('effectiveness_score', 9, 2)->nullable();
            $table->timestamps();
            $table->unique(['training_session_id', 'employee_id'], 'uq_training_nominations_training_session_id_employee_id');
        });

        Schema::create('certifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_certifications_employee_id')->restrictOnDelete();
            $table->foreignId('skill_id')->nullable()->constrained('skills', 'id', 'fk_certifications_skill_id')->nullOnDelete();
            $table->string('name');
            $table->string('issued_by')->nullable();
            $table->date('issued_on');
            $table->date('expires_on')->nullable();
            $table->string('certificate_path')->nullable();
            $table->timestamps();
            $table->index(['expires_on'], 'ix_certifications_expires_on');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('certifications');
        Schema::dropIfExists('training_nominations');
        Schema::dropIfExists('training_sessions');
        Schema::dropIfExists('trainings');
        Schema::dropIfExists('employee_skills');
        Schema::dropIfExists('skills');
        Schema::enableForeignKeyConstraints();
    }
};
