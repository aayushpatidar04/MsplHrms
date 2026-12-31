<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('policies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('title');
            $table->string('category', 50)->nullable();
            $table->integer('version')->default(1);
            $table->longText('content');
            $table->date('effective_from');
            $table->json('branch_ids')->nullable();
            $table->json('department_ids')->nullable();
            $table->boolean('is_mandatory')->default(true);
            $table->string('status', 40)->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->foreignId('previous_id')->nullable()->constrained('policies', 'id', 'fk_policies_previous_id')->nullOnDelete();
            $table->timestamps();
            $table->unique(['code', 'version'], 'uq_policies_code_version');
        });

        Schema::create('policy_acknowledgements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('policy_id')->constrained('policies', 'id', 'fk_policy_acknowledgements_policy_id')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_policy_acknowledgements_employee_id')->cascadeOnDelete();
            $table->dateTime('acknowledged_at');
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->unique(['policy_id', 'employee_id'], 'uq_policy_acknowledgements_policy_id_employee_id');
        });

        Schema::create('disciplinary_cases', function (Blueprint $table) {
            $table->id();
            $table->string('case_number', 30)->nullable();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_disciplinary_cases_employee_id')->restrictOnDelete();
            $table->foreignId('reported_by_id')->nullable()->constrained('employees', 'id', 'fk_disciplinary_cases_reported_by_id')->nullOnDelete();
            $table->date('incident_date');
            $table->string('category');
            $table->text('description');
            $table->string('severity', 40)->default('minor');
            $table->foreignId('investigator_id')->nullable()->constrained('employees', 'id', 'fk_disciplinary_cases_investigator_id')->nullOnDelete();
            $table->string('stage', 40)->default('reported');
            $table->string('proposed_action', 40)->nullable();
            $table->text('decision')->nullable();
            $table->date('review_date')->nullable();
            $table->string('status', 30)->default('draft');
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['case_number'], 'uq_disciplinary_cases_case_number');
        });

        Schema::create('disciplinary_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disciplinary_case_id')->constrained('disciplinary_cases', 'id', 'fk_disciplinary_events_disciplinary_case_id')->cascadeOnDelete();
            $table->string('type', 40);
            $table->date('event_date');
            $table->text('details');
            $table->string('evidence_path')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users', 'id', 'fk_disciplinary_events_recorded_by')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('disciplinary_events');
        Schema::dropIfExists('disciplinary_cases');
        Schema::dropIfExists('policy_acknowledgements');
        Schema::dropIfExists('policies');
        Schema::enableForeignKeyConstraints();
    }
};
