<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->string('name');
            $table->string('base_url')->nullable();
            $table->text('credentials')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->boolean('is_enabled')->default(false);
            $table->string('sync_cron', 50)->nullable();
            $table->string('last_cursor')->nullable();
            $table->dateTime('last_success_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['code'], 'uq_integrations_code');
        });

        Schema::create('integration_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->constrained('integrations', 'id', 'fk_integration_mappings_integration_id')->cascadeOnDelete();
            $table->string('entity', 40);
            $table->string('external_id', 100);
            $table->unsignedBigInteger('internal_id');
            $table->timestamps();
            $table->unique(['integration_id', 'entity', 'external_id'], 'uq_integration_mappings_integration_id_entity_external_id');
        });

        Schema::create('integration_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->constrained('integrations', 'id', 'fk_integration_records_integration_id')->cascadeOnDelete();
            $table->string('record_type', 50);
            $table->string('external_id', 100);
            $table->json('payload');
            $table->foreignId('employee_id')->nullable()->constrained('employees', 'id', 'fk_integration_records_employee_id')->nullOnDelete();
            $table->date('record_date')->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['integration_id', 'record_type', 'external_id'], 'uq_integration_records_integration_id_record_type_ex_00284');
        });

        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->constrained('integrations', 'id', 'fk_integration_logs_integration_id')->cascadeOnDelete();
            $table->string('direction', 40);
            $table->string('status', 40);
            $table->integer('records')->default(0);
            $table->text('message')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('integration_logs');
        Schema::dropIfExists('integration_records');
        Schema::dropIfExists('integration_mappings');
        Schema::dropIfExists('integrations');
        Schema::enableForeignKeyConstraints();
    }
};
