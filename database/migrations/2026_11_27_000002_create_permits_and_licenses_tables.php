<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permits & Licenses domain schema: corporate VAT/SEC/GIS repository,
     * site prerequisite applicability decisions, versioned site permits with
     * verbatim address verification, and Business Permit applications with
     * immutable submission snapshots.
     */
    public function up(): void
    {
        Schema::create('corporate_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('document_type', 40);
            $table->unsignedInteger('version_number')->default(1);
            $table->string('document_label', 200);
            $table->string('document_number', 120)->nullable();
            $table->date('filing_date')->nullable();
            $table->date('effective_date')->nullable();

            $table->string('file_path', 500);
            $table->string('original_file_name', 255);
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('file_sha256', 64);

            $table->boolean('is_current')->default(true);
            $table->foreignId('superseded_by_id')->nullable()->constrained('corporate_documents')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'document_type', 'is_current'], 'corp_docs_company_type_current_idx');
        });

        Schema::create('site_prerequisite_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained('sites')->cascadeOnDelete();
            $table->string('prerequisite_key', 50);
            $table->string('applicability', 30)->default('undecided');
            $table->text('not_applicable_reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['site_id', 'prerequisite_key'], 'site_prereq_decisions_unique');
        });

        Schema::create('site_permits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained('sites')->cascadeOnDelete();
            $table->string('permit_type', 50);
            $table->unsignedInteger('version_number')->default(1);
            $table->boolean('is_current')->default(true);
            $table->foreignId('superseded_by_id')->nullable()->constrained('site_permits')->nullOnDelete();

            $table->string('permit_number', 120)->nullable();
            $table->date('issued_date')->nullable();
            $table->date('expiry_date')->nullable();

            // Type-specific fields
            $table->unsignedTinyInteger('dti_star_rating')->nullable();
            $table->string('pco_name', 180)->nullable();
            $table->boolean('pco_covered_site_confirmed')->default(false);
            $table->string('bir_ocn', 120)->nullable();
            $table->string('bir_tin', 50)->nullable();

            // Private file metadata
            $table->string('file_path', 500);
            $table->string('original_file_name', 255);
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('file_sha256', 64);

            // Address verification (verbatim preservation)
            $table->text('printed_address')->nullable();
            $table->text('compared_reference_address')->nullable();
            $table->string('address_check_status', 40)->default('not_applicable');
            $table->string('address_check_message', 500)->nullable();
            $table->foreignId('address_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('address_reviewed_at')->nullable();
            $table->text('address_review_reason')->nullable();

            $table->text('notes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['site_id', 'permit_type', 'is_current'], 'site_permits_site_type_current_idx');
            $table->index(['is_current', 'expiry_date'], 'site_permits_current_expiry_idx');
        });

        Schema::create('business_permit_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained('sites')->cascadeOnDelete();
            $table->string('application_reference', 40)->unique();
            $table->string('application_type', 20)->default('new');
            $table->unsignedSmallInteger('permit_year');
            $table->string('status', 40)->default('preparing');

            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();

            // Issuance details
            $table->string('issued_permit_number', 120)->nullable();
            $table->date('issued_date')->nullable();
            $table->date('printed_expiry_date')->nullable();
            $table->date('confirmed_expiry_date')->nullable();
            $table->boolean('expiry_override_confirmed')->default(false);
            $table->string('permit_file_path', 500)->nullable();
            $table->string('permit_original_file_name', 255)->nullable();
            $table->string('permit_file_sha256', 64)->nullable();

            $table->text('printed_address')->nullable();
            $table->text('compared_reference_address')->nullable();
            $table->string('address_check_status', 40)->default('not_applicable');
            $table->string('address_check_message', 500)->nullable();
            $table->foreignId('address_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('address_reviewed_at')->nullable();
            $table->text('address_review_reason')->nullable();

            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_recorded_at')->nullable();

            // Separate Receipt & CTC tracking (permit can be issued while either is pending)
            $table->string('receipt_number', 120)->nullable();
            $table->string('receipt_file_path', 500)->nullable();
            $table->string('receipt_original_file_name', 255)->nullable();
            $table->timestamp('receipt_recorded_at')->nullable();

            $table->string('ctc_status', 20)->default('pending');
            $table->string('ctc_file_path', 500)->nullable();
            $table->string('ctc_original_file_name', 255)->nullable();
            $table->timestamp('ctc_recorded_at')->nullable();

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['site_id', 'permit_year', 'status'], 'bp_apps_site_year_status_idx');
            $table->index(['status', 'confirmed_expiry_date'], 'bp_apps_status_expiry_idx');
        });

        Schema::create('business_permit_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_permit_application_id')
                ->constrained('business_permit_applications', indexName: 'bp_submissions_application_fk')
                ->cascadeOnDelete();
            $table->unsignedInteger('submission_number');
            $table->timestamp('submitted_at');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('lgu_reference_number', 120)->nullable();
            $table->text('submission_notes')->nullable();
            $table->text('lgu_correction_notes')->nullable();
            $table->timestamp('lgu_correction_flagged_at')->nullable();
            $table->foreignId('lgu_correction_flagged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('checklist_snapshot');
            $table->timestamps();

            $table->unique(
                ['business_permit_application_id', 'submission_number'],
                'bp_submissions_app_num_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_permit_submissions');
        Schema::dropIfExists('business_permit_applications');
        Schema::dropIfExists('site_permits');
        Schema::dropIfExists('site_prerequisite_decisions');
        Schema::dropIfExists('corporate_documents');
    }
};
