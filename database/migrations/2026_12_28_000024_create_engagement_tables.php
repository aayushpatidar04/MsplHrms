<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->longText('body');
            $table->json('branch_ids')->nullable();
            $table->json('department_ids')->nullable();
            $table->dateTime('publish_at');
            $table->dateTime('expires_at')->nullable();
            $table->boolean('is_pinned')->default(false);
            $table->foreignId('created_by_id')->nullable()->constrained('users', 'id', 'fk_announcements_created_by_id')->nullOnDelete();
            $table->timestamps();
            $table->index(['publish_at'], 'ix_announcements_publish_at');
        });

        Schema::create('company_events', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->string('venue')->nullable();
            $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'fk_company_events_branch_id')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('recognitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_recognitions_employee_id')->restrictOnDelete();
            $table->foreignId('given_by_id')->nullable()->constrained('employees', 'id', 'fk_recognitions_given_by_id')->nullOnDelete();
            $table->string('type', 40)->default('appreciation');
            $table->string('title');
            $table->text('message');
            $table->boolean('is_public')->default(true);
            $table->timestamps();
        });

        Schema::create('surveys', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->date('opens_on');
            $table->date('closes_on');
            $table->boolean('is_anonymous')->default(true);
            $table->string('status', 40)->default('draft');
            $table->timestamps();
        });

        Schema::create('survey_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survey_id')->constrained('surveys', 'id', 'fk_survey_questions_survey_id')->cascadeOnDelete();
            $table->string('question');
            $table->string('type', 40)->default('rating');
            $table->json('options')->nullable();
            $table->integer('sequence')->default(0);
            $table->timestamps();
        });

        Schema::create('survey_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survey_id')->constrained('surveys', 'id', 'fk_survey_responses_survey_id')->cascadeOnDelete();
            $table->string('respondent_hash', 64);
            $table->foreignId('employee_id')->nullable()->constrained('employees', 'id', 'fk_survey_responses_employee_id')->nullOnDelete();
            $table->json('answers');
            $table->timestamps();
            $table->unique(['survey_id', 'respondent_hash'], 'uq_survey_responses_survey_id_respondent_hash');
        });

        Schema::create('suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_suggestions_employee_id')->restrictOnDelete();
            $table->string('title');
            $table->text('details');
            $table->string('status', 40)->default('new');
            $table->text('response')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('suggestions');
        Schema::dropIfExists('survey_responses');
        Schema::dropIfExists('survey_questions');
        Schema::dropIfExists('surveys');
        Schema::dropIfExists('recognitions');
        Schema::dropIfExists('company_events');
        Schema::dropIfExists('announcements');
        Schema::enableForeignKeyConstraints();
    }
};
