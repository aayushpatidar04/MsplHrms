<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name');
            $table->boolean('needs_calibration')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_asset_categories_code');
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_category_id')->constrained('asset_categories', 'id', 'fk_assets_asset_category_id')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches', 'id', 'fk_assets_branch_id')->restrictOnDelete();
            $table->string('asset_code', 50);
            $table->string('name');
            $table->string('serial_number', 100)->nullable();
            $table->string('make_model')->nullable();
            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_cost', 14, 2)->nullable();
            $table->string('condition', 40)->default('good');
            $table->date('calibration_due')->nullable();
            $table->date('warranty_until')->nullable();
            $table->string('status', 40)->default('available');
            $table->timestamps();
            $table->unique(['asset_code'], 'uq_assets_asset_code');
        });

        Schema::create('asset_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_asset_requests_employee_id')->restrictOnDelete();
            $table->foreignId('asset_category_id')->constrained('asset_categories', 'id', 'fk_asset_requests_asset_category_id')->restrictOnDelete();
            $table->text('justification');
            $table->decimal('estimated_cost', 14, 2)->default(0);
            $table->string('status', 30)->default('draft');
            $table->timestamps();
        });

        Schema::create('asset_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets', 'id', 'fk_asset_assignments_asset_id')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_asset_assignments_employee_id')->restrictOnDelete();
            $table->date('assigned_on');
            $table->date('due_back_on')->nullable();
            $table->date('returned_on')->nullable();
            $table->string('issue_condition', 50)->nullable();
            $table->string('return_condition', 50)->nullable();
            $table->dateTime('acknowledged_at')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'returned_on'], 'ix_asset_assignments_employee_id_returned_on');
        });

        Schema::create('asset_maintenances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets', 'id', 'fk_asset_maintenances_asset_id')->restrictOnDelete();
            $table->string('type', 40);
            $table->date('scheduled_on');
            $table->date('completed_on')->nullable();
            $table->decimal('cost', 14, 2)->default(0);
            $table->string('vendor')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('asset_recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_asset_recoveries_employee_id')->restrictOnDelete();
            $table->foreignId('asset_id')->constrained('assets', 'id', 'fk_asset_recoveries_asset_id')->restrictOnDelete();
            $table->string('reason', 40);
            $table->decimal('total_amount', 14, 2);
            $table->decimal('instalment_amount', 14, 2);
            $table->decimal('recovered_amount', 14, 2)->default(0);
            $table->string('start_month', 7);
            $table->string('status', 40)->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('asset_recoveries');
        Schema::dropIfExists('asset_maintenances');
        Schema::dropIfExists('asset_assignments');
        Schema::dropIfExists('asset_requests');
        Schema::dropIfExists('assets');
        Schema::dropIfExists('asset_categories');
        Schema::enableForeignKeyConstraints();
    }
};
