<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manpower_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_manpower_budgets_company_id')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches', 'id', 'fk_manpower_budgets_branch_id')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments', 'id', 'fk_manpower_budgets_department_id')->restrictOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained('designations', 'id', 'fk_manpower_budgets_designation_id')->nullOnDelete();
            $table->string('financial_year', 9);
            $table->integer('approved_headcount')->default(0);
            $table->decimal('annual_ctc_budget', 14, 2)->default(0);
            $table->decimal('recruitment_budget', 14, 2)->default(0);
            $table->timestamps();
            $table->unique(['branch_id', 'department_id', 'designation_id', 'financial_year'], 'uq_manpower_budgets_branch_id_department_id_designat_81899');
        });

        Schema::create('revenue_figures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_revenue_figures_company_id')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'fk_revenue_figures_branch_id')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments', 'id', 'fk_revenue_figures_department_id')->nullOnDelete();
            $table->string('month', 7);
            $table->decimal('revenue', 14, 2);
            $table->string('source', 40)->default('manual');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('revenue_figures');
        Schema::dropIfExists('manpower_budgets');
        Schema::enableForeignKeyConstraints();
    }
};
