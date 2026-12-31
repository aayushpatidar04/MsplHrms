<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies', 'id', 'fk_compliance_items_company_id')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name');
            $table->string('state')->nullable();
            $table->string('frequency', 40);
            $table->integer('due_day')->default(15);
            $table->integer('due_month_offset')->default(1);
            $table->integer('remind_days_before')->default(5);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('compliance_filings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compliance_item_id')->constrained('compliance_items', 'id', 'fk_compliance_filings_compliance_item_id')->restrictOnDelete();
            $table->string('period', 10);
            $table->date('due_date');
            $table->string('status', 40)->default('pending');
            $table->decimal('amount', 14, 2)->nullable();
            $table->date('filed_on')->nullable();
            $table->string('challan_number', 100)->nullable();
            $table->string('document_path')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->unique(['compliance_item_id', 'period'], 'uq_compliance_filings_compliance_item_id_period');
            $table->index(['due_date', 'status'], 'ix_compliance_filings_due_date_status');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('compliance_filings');
        Schema::dropIfExists('compliance_items');
        Schema::enableForeignKeyConstraints();
    }
};
