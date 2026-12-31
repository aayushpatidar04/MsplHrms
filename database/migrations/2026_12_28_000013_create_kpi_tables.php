<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kpi_rating_schemes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('zero_target_gives_zero')->default(true);
            $table->string('payout_base', 40)->default('variable_bonus');
            $table->decimal('min_score_for_payout', 9, 2)->default(0);
            $table->string('rounding', 40)->default('nearest_rupee');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('kpi_rating_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpi_rating_scheme_id')->constrained('kpi_rating_schemes', 'id', 'fk_kpi_rating_bands_kpi_rating_scheme_id')->cascadeOnDelete();
            $table->decimal('min_score', 9, 2);
            $table->decimal('max_score', 9, 2)->nullable();
            $table->decimal('rating', 9, 2);
            $table->decimal('payout_percent', 9, 2)->default(0);
            $table->string('label', 50)->nullable();
            $table->timestamps();
            $table->unique(['kpi_rating_scheme_id', 'min_score'], 'uq_kpi_rating_bands_kpi_rating_scheme_id_min_score');
        });

        Schema::create('kpi_parameters', function (Blueprint $table) {
            $table->id();
            $table->text('name');
            $table->string('unit', 50)->nullable();
            $table->string('data_source', 40)->default('manual');
            $table->string('aggregation', 40)->default('sum');
            $table->string('direction', 40)->default('higher_is_better');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('legacy_id')->nullable();
            $table->timestamps();
            $table->index(['legacy_id'], 'ix_kpi_parameters_legacy_id');
        });

        Schema::create('kpi_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('department_id')->nullable()->constrained('departments', 'id', 'fk_kpi_templates_department_id')->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained('designations', 'id', 'fk_kpi_templates_designation_id')->nullOnDelete();
            $table->foreignId('kpi_rating_scheme_id')->nullable()->constrained('kpi_rating_schemes', 'id', 'fk_kpi_templates_kpi_rating_scheme_id')->nullOnDelete();
            $table->string('period', 40)->default('monthly');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('legacy_id')->nullable();
            $table->timestamps();
            $table->index(['legacy_id'], 'ix_kpi_templates_legacy_id');
        });

        Schema::create('kpi_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpi_template_id')->constrained('kpi_templates', 'id', 'fk_kpi_template_items_kpi_template_id')->cascadeOnDelete();
            $table->foreignId('kpi_parameter_id')->constrained('kpi_parameters', 'id', 'fk_kpi_template_items_kpi_parameter_id')->restrictOnDelete();
            $table->string('category', 50)->nullable();
            $table->string('default_target')->nullable();
            $table->decimal('weightage', 9, 2)->default(0);
            $table->integer('sequence')->default(0);
            $table->timestamps();
        });

        Schema::create('kpi_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_kpi_sheets_employee_id')->restrictOnDelete();
            $table->foreignId('kpi_template_id')->constrained('kpi_templates', 'id', 'fk_kpi_sheets_kpi_template_id')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments', 'id', 'fk_kpi_sheets_department_id')->nullOnDelete();
            $table->string('month', 7);
            $table->decimal('total_score', 9, 2)->default(0);
            $table->decimal('rating', 9, 2)->default(0);
            $table->decimal('legacy_rating', 9, 2)->nullable();
            $table->string('status', 40)->default('active');
            $table->string('source', 40)->default('hrms');
            $table->foreignId('approved_by')->nullable()->constrained('users', 'id', 'fk_kpi_sheets_approved_by')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('locked_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'kpi_template_id', 'month'], 'uq_kpi_sheets_employee_id_kpi_template_id_month');
            $table->index(['month'], 'ix_kpi_sheets_month');
        });

        Schema::create('kpi_sheet_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpi_sheet_id')->constrained('kpi_sheets', 'id', 'fk_kpi_sheet_lines_kpi_sheet_id')->cascadeOnDelete();
            $table->foreignId('kpi_parameter_id')->constrained('kpi_parameters', 'id', 'fk_kpi_sheet_lines_kpi_parameter_id')->restrictOnDelete();
            $table->string('target')->nullable();
            $table->decimal('weightage', 9, 2)->default(0);
            $table->string('achieved_text')->nullable();
            $table->decimal('achieved_value', 18, 4)->default(0);
            $table->decimal('achievement_percent', 9, 2)->default(0);
            $table->decimal('score', 9, 2)->default(0);
            $table->integer('sequence')->default(0);
            $table->unsignedBigInteger('legacy_id')->nullable();
            $table->timestamps();
            $table->unique(['legacy_id'], 'uq_kpi_sheet_lines_legacy_id');
        });

        Schema::create('kpi_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpi_sheet_line_id')->constrained('kpi_sheet_lines', 'id', 'fk_kpi_entries_kpi_sheet_line_id')->cascadeOnDelete();
            $table->integer('day');
            $table->date('entry_date');
            $table->string('value');
            $table->json('proof')->nullable();
            $table->string('status', 40)->default('pending');
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users', 'id', 'fk_kpi_entries_reviewed_by')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('decline_note')->nullable();
            $table->dateTime('note_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['kpi_sheet_line_id', 'day'], 'uq_kpi_entries_kpi_sheet_line_id_day');
            $table->index(['status'], 'ix_kpi_entries_status');
        });

        Schema::create('unit_kpis', function (Blueprint $table) {
            $table->id();
            $table->string('unit_type', 40);
            $table->unsignedBigInteger('unit_id');
            $table->foreignId('kpi_parameter_id')->constrained('kpi_parameters', 'id', 'fk_unit_kpis_kpi_parameter_id')->restrictOnDelete();
            $table->string('period_type', 40);
            $table->string('period', 10);
            $table->decimal('target', 18, 4);
            $table->decimal('achieved', 18, 4)->default(0);
            $table->decimal('weightage', 9, 2)->default(0);
            $table->timestamps();
            $table->unique(['unit_type', 'unit_id', 'kpi_parameter_id', 'period'], 'uq_unit_kpis_unit_type_unit_id_kpi_parameter_id_period');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('unit_kpis');
        Schema::dropIfExists('kpi_entries');
        Schema::dropIfExists('kpi_sheet_lines');
        Schema::dropIfExists('kpi_sheets');
        Schema::dropIfExists('kpi_template_items');
        Schema::dropIfExists('kpi_templates');
        Schema::dropIfExists('kpi_parameters');
        Schema::dropIfExists('kpi_rating_bands');
        Schema::dropIfExists('kpi_rating_schemes');
        Schema::enableForeignKeyConstraints();
    }
};
