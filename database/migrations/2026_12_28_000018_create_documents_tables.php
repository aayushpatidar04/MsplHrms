<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name');
            $table->boolean('is_confidential')->default(false);
            $table->boolean('is_mandatory')->default(false);
            $table->boolean('has_expiry')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_document_categories_code');
        });

        Schema::create('employee_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees', 'id', 'fk_employee_documents_employee_id')->restrictOnDelete();
            $table->foreignId('document_category_id')->constrained('document_categories', 'id', 'fk_employee_documents_document_category_id')->restrictOnDelete();
            $table->string('title');
            $table->string('path')->nullable();
            $table->string('original_name')->nullable();
            $table->integer('version')->default(1);
            $table->foreignId('previous_id')->nullable()->constrained('employee_documents', 'id', 'fk_employee_documents_previous_id')->nullOnDelete();
            $table->date('expires_on')->nullable();
            $table->boolean('is_current')->default(true);
            $table->dateTime('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users', 'id', 'fk_employee_documents_verified_by')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'document_category_id'], 'ix_employee_documents_employee_id_document_category_id');
        });

        Schema::create('letter_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name');
            $table->string('subject');
            $table->longText('body');
            $table->boolean('requires_acknowledgement')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code'], 'uq_letter_templates_code');
        });

        Schema::create('letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->nullable()->constrained('employees', 'id', 'fk_letters_employee_id')->nullOnDelete();
            $table->foreignId('job_offer_id')->nullable()->constrained('job_offers', 'id', 'fk_letters_job_offer_id')->nullOnDelete();
            $table->foreignId('letter_template_id')->constrained('letter_templates', 'id', 'fk_letters_letter_template_id')->restrictOnDelete();
            $table->string('letter_number', 50);
            $table->date('issued_on');
            $table->string('subject');
            $table->longText('body');
            $table->string('pdf_path')->nullable();
            $table->dateTime('acknowledged_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users', 'id', 'fk_letters_issued_by')->nullOnDelete();
            $table->timestamps();
            $table->unique(['letter_number'], 'uq_letters_letter_number');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('letters');
        Schema::dropIfExists('letter_templates');
        Schema::dropIfExists('employee_documents');
        Schema::dropIfExists('document_categories');
        Schema::enableForeignKeyConstraints();
    }
};
