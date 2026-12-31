<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_customer_sites_company_id')->restrictOnDelete();
            $table->string('customer_name');
            $table->string('site_name');
            $table->text('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->integer('geofence_radius_m')->default(300);
            $table->string('external_ref', 100)->nullable();
            $table->boolean('is_approved')->default(true);
            $table->timestamps();
        });

        Schema::create('field_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_field_visits_employee_id')->restrictOnDelete();
            $table->foreignId('customer_site_id')->nullable()->constrained('customer_sites', 'id', 'fk_field_visits_customer_site_id')->nullOnDelete();
            $table->date('visit_date');
            $table->string('purpose');
            $table->dateTime('check_in_at')->nullable();
            $table->decimal('check_in_lat', 10, 7)->nullable();
            $table->decimal('check_in_lng', 10, 7)->nullable();
            $table->dateTime('check_out_at')->nullable();
            $table->decimal('check_out_lat', 10, 7)->nullable();
            $table->decimal('check_out_lng', 10, 7)->nullable();
            $table->text('activity')->nullable();
            $table->text('outcome')->nullable();
            $table->decimal('distance_km', 9, 2)->default(0);
            $table->string('external_ticket_ref', 100)->nullable();
            $table->string('geofence_status', 20)->default('not_checked');
            $table->timestamps();
            $table->index(['employee_id', 'visit_date'], 'ix_field_visits_employee_id_visit_date');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('field_visits');
        Schema::dropIfExists('customer_sites');
        Schema::enableForeignKeyConstraints();
    }
};
