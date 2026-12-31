<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_employee_movements_employee_id')->restrictOnDelete();
            $table->string('type', 40);
            $table->date('effective_date');
            $table->foreignId('to_branch_id')->nullable()->constrained('branches', 'id', 'fk_employee_movements_to_branch_id')->nullOnDelete();
            $table->foreignId('to_department_id')->nullable()->constrained('departments', 'id', 'fk_employee_movements_to_department_id')->nullOnDelete();
            $table->foreignId('to_designation_id')->nullable()->constrained('designations', 'id', 'fk_employee_movements_to_designation_id')->nullOnDelete();
            $table->foreignId('to_grade_id')->nullable()->constrained('grades', 'id', 'fk_employee_movements_to_grade_id')->nullOnDelete();
            $table->foreignId('to_manager_id')->nullable()->constrained('employees', 'id', 'fk_employee_movements_to_manager_id')->nullOnDelete();
            $table->decimal('new_annual_ctc', 14, 2)->nullable();
            $table->text('reason');
            $table->dateTime('applied_at')->nullable();
            $table->json('previous_values')->nullable();
            $table->string('status', 30)->default('draft');
            $table->timestamps();
        });

        Schema::create('resignations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_resignations_employee_id')->restrictOnDelete();
            $table->date('submitted_on');
            $table->text('reason');
            $table->integer('notice_days')->default(30);
            $table->date('requested_last_day')->nullable();
            $table->date('approved_last_day')->nullable();
            $table->string('status', 30)->default('draft');
            $table->dateTime('exited_at')->nullable();
            $table->timestamps();
        });

        Schema::create('exit_interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resignation_id')->constrained('resignations', 'id', 'fk_exit_interviews_resignation_id')->cascadeOnDelete();
            $table->foreignId('conducted_by_id')->nullable()->constrained('employees', 'id', 'fk_exit_interviews_conducted_by_id')->nullOnDelete();
            $table->date('conducted_on');
            $table->string('primary_reason')->nullable();
            $table->boolean('would_rejoin')->nullable();
            $table->text('feedback')->nullable();
            $table->timestamps();
        });

        Schema::create('settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_settlements_employee_id')->restrictOnDelete();
            $table->foreignId('resignation_id')->nullable()->constrained('resignations', 'id', 'fk_settlements_resignation_id')->nullOnDelete();
            $table->date('settlement_date');
            $table->decimal('total_earnings', 14, 2)->default(0);
            $table->decimal('total_deductions', 14, 2)->default(0);
            $table->decimal('net_payable', 14, 2)->default(0);
            $table->dateTime('paid_at')->nullable();
            $table->string('status', 30)->default('draft');
            $table->timestamps();
            $table->unique(['employee_id', 'resignation_id'], 'uq_settlements_employee_id_resignation_id');
        });

        Schema::create('settlement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('settlement_id')->constrained('settlements', 'id', 'fk_settlement_lines_settlement_id')->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 40);
            $table->decimal('amount', 14, 2);
            $table->json('basis')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('settlement_lines');
        Schema::dropIfExists('settlements');
        Schema::dropIfExists('exit_interviews');
        Schema::dropIfExists('resignations');
        Schema::dropIfExists('employee_movements');
        Schema::enableForeignKeyConstraints();
    }
};
