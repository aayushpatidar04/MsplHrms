<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_data_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', 'id', 'fk_user_data_scopes_user_id')->cascadeOnDelete();
            $table->string('scope_type', 40);
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->timestamps();
            $table->index(['user_id'], 'ix_user_data_scopes_user_id');
        });

        Schema::create('temporary_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', 'id', 'fk_temporary_permissions_user_id')->cascadeOnDelete();
            $table->string('permission');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->text('reason');
            $table->foreignId('granted_by')->nullable()->constrained('users', 'id', 'fk_temporary_permissions_granted_by')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'ends_at'], 'ix_temporary_permissions_user_id_ends_at');
        });

        Schema::create('approval_delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delegator_id')->constrained('users', 'id', 'fk_approval_delegations_delegator_id')->restrictOnDelete();
            $table->foreignId('delegate_id')->constrained('users', 'id', 'fk_approval_delegations_delegate_id')->restrictOnDelete();
            $table->string('request_type', 50)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->text('reason')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', 'id', 'fk_device_tokens_user_id')->cascadeOnDelete();
            $table->string('device_uuid', 100);
            $table->string('platform', 40);
            $table->text('token')->nullable();
            $table->string('model')->nullable();
            $table->string('app_version', 30)->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'device_uuid'], 'uq_device_tokens_user_id_device_uuid');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 50);
            $table->string('module', 50)->nullable();
            $table->string('record_type')->nullable();
            $table->unsignedBigInteger('record_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('correlation_id', 40)->nullable();
            $table->timestamps();
            $table->index(['record_type', 'record_id'], 'ix_audit_logs_record_type_record_id');
            $table->index(['user_id'], 'ix_audit_logs_user_id');
            $table->index(['module', 'created_at'], 'ix_audit_logs_module_created_at');
        });

        Schema::create('outbox_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 40);
            $table->string('topic', 100);
            $table->json('payload');
            $table->dateTime('occurred_at');
            $table->dateTime('processed_at')->nullable();
            $table->integer('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['event_id'], 'uq_outbox_events_event_id');
            $table->index(['processed_at', 'id'], 'ix_outbox_events_processed_at_id');
        });

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('key', 100);
            $table->string('route');
            $table->string('request_hash', 64);
            $table->integer('status_code')->nullable();
            $table->longText('response')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'key'], 'uq_idempotency_keys_user_id_key');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('outbox_events');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('device_tokens');
        Schema::dropIfExists('approval_delegations');
        Schema::dropIfExists('temporary_permissions');
        Schema::dropIfExists('user_data_scopes');
        Schema::enableForeignKeyConstraints();
    }
};
