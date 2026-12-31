<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('event', 100);
            $table->string('channel', 40);
            $table->string('category', 50)->default('general');
            $table->string('title');
            $table->text('body');
            $table->string('priority', 40)->default('normal');
            $table->boolean('is_active')->default(true);
            $table->json('conditions')->nullable();
            $table->timestamps();
            $table->unique(['event', 'channel'], 'uq_notification_templates_event_channel');
        });

        Schema::create('hrms_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', 'id', 'fk_hrms_notifications_user_id')->cascadeOnDelete();
            $table->string('event', 100);
            $table->string('category', 50);
            $table->string('priority', 20)->default('normal');
            $table->string('title');
            $table->text('body');
            $table->string('deep_link')->nullable();
            $table->string('record_type', 50)->nullable();
            $table->unsignedBigInteger('record_id')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at', 'id'], 'ix_hrms_notifications_user_id_read_at_id');
        });

        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hrms_notification_id')->constrained('hrms_notifications', 'id', 'fk_notification_deliveries_hrms_notification_id')->cascadeOnDelete();
            $table->string('channel', 20);
            $table->foreignId('device_token_id')->nullable()->constrained('device_tokens', 'id', 'fk_notification_deliveries_device_token_id')->nullOnDelete();
            $table->string('status', 40)->default('queued');
            $table->integer('attempts')->default(0);
            $table->string('provider_id')->nullable();
            $table->text('error')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status'], 'ix_notification_deliveries_status');
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', 'id', 'fk_notification_preferences_user_id')->cascadeOnDelete();
            $table->string('category', 50);
            $table->boolean('in_app')->default(true);
            $table->boolean('push')->default(true);
            $table->boolean('email')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'category'], 'uq_notification_preferences_user_id_category');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('hrms_notifications');
        Schema::dropIfExists('notification_templates');
        Schema::enableForeignKeyConstraints();
    }
};
