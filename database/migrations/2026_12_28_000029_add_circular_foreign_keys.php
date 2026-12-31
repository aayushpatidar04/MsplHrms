<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Foreign keys whose target table is created later than the referencing table.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', fn (Blueprint $table) => $table->foreign('head_employee_id', 'fk_departments_head_employee_id')->references('id')->on('employees')->nullOnDelete());
        Schema::table('department_branch', fn (Blueprint $table) => $table->foreign('head_employee_id', 'fk_department_branch_head_employee_id')->references('id')->on('employees')->nullOnDelete());
        Schema::table('users', fn (Blueprint $table) => $table->foreign('employee_id', 'fk_users_employee_id')->references('id')->on('employees')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('departments', fn (Blueprint $table) => $table->dropForeign('fk_departments_head_employee_id'));
        Schema::table('department_branch', fn (Blueprint $table) => $table->dropForeign('fk_department_branch_head_employee_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropForeign('fk_users_employee_id'));
    }
};
