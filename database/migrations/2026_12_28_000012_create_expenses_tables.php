<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name');
            $table->boolean('is_per_km')->default(false);
            $table->decimal('rate_per_km', 9, 2)->nullable();
            $table->boolean('requires_receipt')->default(true);
            $table->decimal('receipt_above', 14, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_expense_categories_code');
        });

        Schema::create('expense_limits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_category_id')->constrained('expense_categories', 'id', 'fk_expense_limits_expense_category_id')->cascadeOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('grades', 'id', 'fk_expense_limits_grade_id')->nullOnDelete();
            $table->decimal('per_claim_limit', 14, 2)->nullable();
            $table->decimal('monthly_limit', 14, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('travel_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_travel_requests_employee_id')->restrictOnDelete();
            $table->string('from_location');
            $table->string('to_location');
            $table->date('from_date');
            $table->date('to_date');
            $table->text('purpose');
            $table->string('mode', 40)->default('road');
            $table->decimal('estimated_cost', 14, 2)->default(0);
            $table->decimal('advance_required', 14, 2)->default(0);
            $table->string('status', 30)->default('draft');
            $table->timestamps();
        });

        Schema::create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_expense_claims_employee_id')->restrictOnDelete();
            $table->foreignId('travel_request_id')->nullable()->constrained('travel_requests', 'id', 'fk_expense_claims_travel_request_id')->nullOnDelete();
            $table->string('title');
            $table->string('project_code', 50)->nullable();
            $table->date('claim_date');
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->decimal('approved_amount', 14, 2)->nullable();
            $table->decimal('advance_adjusted', 14, 2)->default(0);
            $table->string('payment_status', 40)->default('unpaid');
            $table->dateTime('paid_at')->nullable();
            $table->string('payment_reference')->nullable();
            $table->string('status', 30)->default('draft');
            $table->string('client_uuid', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('expense_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained('expense_claims', 'id', 'fk_expense_items_expense_claim_id')->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained('expense_categories', 'id', 'fk_expense_items_expense_category_id')->restrictOnDelete();
            $table->date('expense_date');
            $table->string('description');
            $table->decimal('kilometres', 9, 2)->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('bill_number', 50)->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('fingerprint', 64)->nullable();
            $table->timestamps();
            $table->index(['fingerprint'], 'ix_expense_items_fingerprint');
        });

        Schema::create('expense_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_expense_advances_employee_id')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->text('purpose');
            $table->decimal('settled_amount', 14, 2)->default(0);
            $table->string('status', 30)->default('draft');
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('expense_advances');
        Schema::dropIfExists('expense_items');
        Schema::dropIfExists('expense_claims');
        Schema::dropIfExists('travel_requests');
        Schema::dropIfExists('expense_limits');
        Schema::dropIfExists('expense_categories');
        Schema::enableForeignKeyConstraints();
    }
};
