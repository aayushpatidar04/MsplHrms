<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incentive_schemes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name');
            $table->string('basis', 40);
            $table->foreignId('department_id')->nullable()->constrained('departments', 'id', 'fk_incentive_schemes_department_id')->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained('designations', 'id', 'fk_incentive_schemes_designation_id')->nullOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->decimal('min_target_percent', 9, 2)->default(0);
            $table->decimal('min_kpi_score', 9, 2)->default(0);
            $table->boolean('collection_required')->default(false);
            $table->decimal('collection_percent', 9, 2)->default(100);
            $table->string('calculation', 40)->default('slab_flat');
            $table->decimal('fixed_amount', 14, 2)->nullable();
            $table->decimal('advance_percent', 9, 2)->default(0);
            $table->decimal('max_payout', 14, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_incentive_schemes_code');
        });

        Schema::create('incentive_slabs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incentive_scheme_id')->constrained('incentive_schemes', 'id', 'fk_incentive_slabs_incentive_scheme_id')->cascadeOnDelete();
            $table->decimal('min_value', 14, 2);
            $table->decimal('max_value', 14, 2)->nullable();
            $table->decimal('rate_percent', 9, 2)->nullable();
            $table->decimal('fixed_amount', 14, 2)->nullable();
            $table->timestamps();
            $table->unique(['incentive_scheme_id', 'min_value'], 'uq_incentive_slabs_incentive_scheme_id_min_value');
        });

        Schema::create('incentive_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_incentive_targets_employee_id')->restrictOnDelete();
            $table->foreignId('incentive_scheme_id')->constrained('incentive_schemes', 'id', 'fk_incentive_targets_incentive_scheme_id')->restrictOnDelete();
            $table->string('month', 7);
            $table->decimal('target', 14, 2);
            $table->timestamps();
            $table->unique(['employee_id', 'incentive_scheme_id', 'month'], 'uq_incentive_targets_employee_id_incentive_scheme_id_month');
        });

        Schema::create('incentive_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_incentive_transactions_employee_id')->restrictOnDelete();
            $table->foreignId('incentive_scheme_id')->constrained('incentive_schemes', 'id', 'fk_incentive_transactions_incentive_scheme_id')->restrictOnDelete();
            $table->string('month', 7);
            $table->string('reference', 100);
            $table->string('customer')->nullable();
            $table->string('product')->nullable();
            $table->decimal('revenue', 14, 2)->default(0);
            $table->decimal('gross_margin', 14, 2)->default(0);
            $table->decimal('collected', 14, 2)->default(0);
            $table->date('transaction_date');
            $table->string('source', 40)->default('manual');
            $table->timestamps();
            $table->unique(['incentive_scheme_id', 'employee_id', 'reference'], 'uq_incentive_transactions_incentive_scheme_id_employ_38631');
        });

        Schema::create('incentive_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_incentive_payouts_employee_id')->restrictOnDelete();
            $table->foreignId('incentive_scheme_id')->constrained('incentive_schemes', 'id', 'fk_incentive_payouts_incentive_scheme_id')->restrictOnDelete();
            $table->string('month', 7);
            $table->decimal('eligible_value', 14, 2)->default(0);
            $table->decimal('target', 14, 2)->default(0);
            $table->decimal('achievement_percent', 9, 2)->default(0);
            $table->decimal('calculated_amount', 14, 2)->default(0);
            $table->decimal('advance_paid', 14, 2)->default(0);
            $table->decimal('recovered', 14, 2)->default(0);
            $table->decimal('payable_amount', 14, 2)->default(0);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->json('breakdown')->nullable();
            $table->string('ineligible_reason')->nullable();
            $table->string('status', 30)->default('draft');
            $table->timestamps();
            $table->unique(['employee_id', 'incentive_scheme_id', 'month'], 'uq_incentive_payouts_employee_id_incentive_scheme_id_month');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('incentive_payouts');
        Schema::dropIfExists('incentive_transactions');
        Schema::dropIfExists('incentive_targets');
        Schema::dropIfExists('incentive_slabs');
        Schema::dropIfExists('incentive_schemes');
        Schema::enableForeignKeyConstraints();
    }
};
