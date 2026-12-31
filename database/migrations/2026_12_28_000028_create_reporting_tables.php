<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('report_key', 100);
            $table->json('filters')->nullable();
            $table->string('format', 40)->default('xlsx');
            $table->string('frequency', 40);
            $table->json('recipients');
            $table->dateTime('last_run_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_id')->nullable()->constrained('users', 'id', 'fk_report_schedules_created_by_id')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('report_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', 'id', 'fk_report_runs_user_id')->restrictOnDelete();
            $table->string('report_key', 100);
            $table->json('filters')->nullable();
            $table->string('format', 10);
            $table->string('status', 40)->default('queued');
            $table->string('path')->nullable();
            $table->integer('rows')->nullable();
            $table->text('error')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('saved_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', 'id', 'fk_saved_filters_user_id')->cascadeOnDelete();
            $table->string('resource', 100);
            $table->string('name');
            $table->json('filters');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('saved_filters');
        Schema::dropIfExists('report_runs');
        Schema::dropIfExists('report_schedules');
        Schema::enableForeignKeyConstraints();
    }
};
