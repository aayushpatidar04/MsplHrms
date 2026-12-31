<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name');
            $table->string('type', 40)->default('general');
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('crosses_midnight')->default(false);
            $table->integer('grace_in_minutes')->default(10);
            $table->integer('grace_out_minutes')->default(10);
            $table->integer('break_minutes')->default(60);
            $table->integer('full_day_minutes')->default(480);
            $table->integer('half_day_minutes')->default(240);
            $table->integer('overtime_after_minutes')->default(540);
            $table->boolean('overtime_allowed')->default(false);
            $table->decimal('allowance', 14, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_shifts_code');
        });

        Schema::create('shift_rosters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_shift_rosters_employee_id')->cascadeOnDelete();
            $table->foreignId('shift_id')->constrained('shifts', 'id', 'fk_shift_rosters_shift_id')->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->json('weekly_offs')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'effective_from'], 'ix_shift_rosters_employee_id_effective_from');
        });

        Schema::create('shift_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_shift_change_requests_employee_id')->restrictOnDelete();
            $table->foreignId('requested_shift_id')->constrained('shifts', 'id', 'fk_shift_change_requests_requested_shift_id')->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->text('reason');
            $table->string('status', 30)->default('draft');
            $table->timestamps();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_holidays_company_id')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'fk_holidays_branch_id')->nullOnDelete();
            $table->string('state')->nullable();
            $table->string('name');
            $table->date('holiday_date');
            $table->string('type', 40)->default('company');
            $table->timestamps();
            $table->index(['holiday_date'], 'ix_holidays_holiday_date');
        });

        Schema::create('attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 40);
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_attendance_punches_employee_id')->restrictOnDelete();
            $table->string('punch_type', 40);
            $table->string('source', 40);
            $table->string('device_uuid', 100)->nullable();
            $table->dateTime('punched_at');
            $table->dateTime('server_received_at');
            $table->dateTime('device_time')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('accuracy_m', 18, 4)->nullable();
            $table->string('geofence_status', 40)->default('not_checked');
            $table->string('matched_site')->nullable();
            $table->string('selfie_path')->nullable();
            $table->string('sync_status', 40)->default('online');
            $table->string('verification_status', 40)->default('verified');
            $table->foreignId('verified_by')->nullable()->constrained('users', 'id', 'fk_attendance_punches_verified_by')->nullOnDelete();
            $table->string('remarks')->nullable();
            $table->timestamps();
            $table->unique(['uuid'], 'uq_attendance_punches_uuid');
            $table->index(['employee_id', 'punched_at'], 'ix_attendance_punches_employee_id_punched_at');
        });

        Schema::create('attendance_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_attendance_days_employee_id')->restrictOnDelete();
            $table->date('work_date');
            $table->foreignId('shift_id')->nullable()->constrained('shifts', 'id', 'fk_attendance_days_shift_id')->nullOnDelete();
            $table->dateTime('first_in')->nullable();
            $table->dateTime('last_out')->nullable();
            $table->integer('worked_minutes')->default(0);
            $table->integer('break_minutes')->default(0);
            $table->integer('late_minutes')->default(0);
            $table->integer('early_minutes')->default(0);
            $table->integer('overtime_minutes')->default(0);
            $table->string('status', 40)->default('absent');
            $table->string('day_type', 40)->default('working');
            $table->decimal('payable_fraction', 9, 2)->default(0);
            $table->boolean('is_regularized')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->string('remarks')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'work_date'], 'uq_attendance_days_employee_id_work_date');
            $table->index(['work_date', 'status'], 'ix_attendance_days_work_date_status');
        });

        Schema::create('attendance_regularizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_attendance_regularizations_employee_id')->restrictOnDelete();
            $table->date('work_date');
            $table->time('requested_in')->nullable();
            $table->time('requested_out')->nullable();
            $table->text('reason');
            $table->string('status', 30)->default('draft');
            $table->timestamps();
        });

        Schema::create('attendance_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_attendance_periods_company_id')->restrictOnDelete();
            $table->string('month', 7);
            $table->dateTime('locked_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users', 'id', 'fk_attendance_periods_locked_by')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'month'], 'uq_attendance_periods_company_id_month');
        });

        Schema::create('outdoor_duties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_outdoor_duties_employee_id')->restrictOnDelete();
            $table->string('type', 40);
            $table->date('from_date');
            $table->date('to_date');
            $table->string('location')->nullable();
            $table->text('purpose');
            $table->string('status', 30)->default('draft');
            $table->timestamps();
        });

        Schema::create('biometric_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches', 'id', 'fk_biometric_devices_branch_id')->restrictOnDelete();
            $table->string('serial_number', 100);
            $table->string('name');
            $table->string('api_key_hash', 64)->nullable();
            $table->dateTime('last_sync_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['serial_number'], 'uq_biometric_devices_serial_number');
        });

        Schema::create('biometric_employee_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_biometric_employee_maps_employee_id')->cascadeOnDelete();
            $table->foreignId('biometric_device_id')->constrained('biometric_devices', 'id', 'fk_biometric_employee_maps_biometric_device_id')->restrictOnDelete();
            $table->string('device_user_id', 50);
            $table->timestamps();
            $table->unique(['biometric_device_id', 'device_user_id'], 'uq_biometric_employee_maps_biometric_device_id_devic_97247');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('biometric_employee_maps');
        Schema::dropIfExists('biometric_devices');
        Schema::dropIfExists('outdoor_duties');
        Schema::dropIfExists('attendance_periods');
        Schema::dropIfExists('attendance_regularizations');
        Schema::dropIfExists('attendance_days');
        Schema::dropIfExists('attendance_punches');
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('shift_change_requests');
        Schema::dropIfExists('shift_rosters');
        Schema::dropIfExists('shifts');
        Schema::enableForeignKeyConstraints();
    }
};
