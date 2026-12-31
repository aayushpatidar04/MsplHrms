<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name');
            $table->foreignId('department_id')->nullable()->constrained('departments', 'id', 'fk_ticket_categories_department_id')->nullOnDelete();
            $table->foreignId('default_assignee_id')->nullable()->constrained('employees', 'id', 'fk_ticket_categories_default_assignee_id')->nullOnDelete();
            $table->integer('tat_hours')->default(24);
            $table->boolean('is_confidential')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_ticket_categories_code');
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_number', 30)->nullable();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_tickets_employee_id')->restrictOnDelete();
            $table->foreignId('ticket_category_id')->constrained('ticket_categories', 'id', 'fk_tickets_ticket_category_id')->restrictOnDelete();
            $table->string('subject');
            $table->text('description');
            $table->string('priority', 40)->default('medium');
            $table->foreignId('assignee_id')->nullable()->constrained('employees', 'id', 'fk_tickets_assignee_id')->nullOnDelete();
            $table->boolean('is_confidential')->default(false);
            $table->dateTime('due_at')->nullable();
            $table->string('status', 40)->default('open');
            $table->text('resolution')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->dateTime('escalated_at')->nullable();
            $table->integer('rating')->nullable();
            $table->timestamps();
            $table->unique(['ticket_number'], 'uq_tickets_ticket_number');
            $table->index(['assignee_id', 'status'], 'ix_tickets_assignee_id_status');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('ticket_categories');
        Schema::enableForeignKeyConstraints();
    }
};
