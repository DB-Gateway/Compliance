<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained('sites')->cascadeOnDelete();
            $table->string('context', 80);
            $table->string('original_file_name', 255);
            $table->string('file_path', 500);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['site_id', 'context'], 'site_files_site_context_idx');
        });

        Schema::create('dealer_applications', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code', 40)->unique();
            $table->foreignId('site_id')->unique()->constrained('sites')->cascadeOnDelete();
            $table->string('proposed_location', 500)->nullable();
            $table->text('remarks')->nullable();
            $table->string('status', 30)->default('draft');
            $table->string('current_stage', 40)->default('dealer-information');

            // Documents: Part A - Business Plan
            $table->string('bp_status', 40)->nullable();
            $table->string('bp_distributor', 200)->nullable();
            $table->date('bp_date')->nullable();
            $table->foreignId('bp_file_id')->nullable()->constrained('site_files')->nullOnDelete();
            $table->text('bp_notes')->nullable();

            // Documents: Part B - Notice of Award
            $table->string('noa_status', 40)->default('pending');
            $table->date('noa_date')->nullable();
            $table->foreignId('noa_file_id')->nullable()->constrained('site_files')->nullOnDelete();

            // Documents: Part C - Secretary's Certificate
            $table->string('sec_cert_status', 40)->nullable();
            $table->date('sec_cert_date')->nullable();
            $table->string('sec_cert_signatory', 200)->nullable();
            $table->boolean('sec_cert_reused')->default(false);
            $table->foreignId('sec_cert_file_id')->nullable()->constrained('site_files')->nullOnDelete();

            // Documents: Part D - Company Package Dispatch & Selections
            $table->string('other_docs_dispatched', 20)->default('not_yet');
            $table->date('other_docs_dispatched_date')->nullable();
            $table->string('selected_fs_id', 64)->nullable();
            $table->string('selected_vat_id', 64)->nullable();
            $table->string('selected_sec_id', 64)->nullable();
            $table->string('selected_gis_id', 64)->nullable();

            // Documents: Part E - Dealer Agreement
            $table->string('da_status', 40)->default('pending');
            $table->date('da_date')->nullable();
            $table->foreignId('da_file_id')->nullable()->constrained('site_files')->nullOnDelete();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'current_stage'], 'dealer_apps_status_stage_idx');
        });

        Schema::create('site_leases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->unique()->constrained('sites')->cascadeOnDelete();
            $table->foreignId('lease_contract_file_id')->nullable()->constrained('site_files')->nullOnDelete();
            $table->foreignId('tax_declaration_file_id')->nullable()->constrained('site_files')->nullOnDelete();
            $table->foreignId('rpt_file_id')->nullable()->constrained('site_files')->nullOnDelete();
            $table->foreignId('site_plan_file_id')->nullable()->constrained('site_files')->nullOnDelete();
            $table->string('site_address', 500)->nullable();
            $table->decimal('lot_area', 12, 2)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('region', 80)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('monthly_rent', 14, 2)->nullable();
            $table->decimal('annual_escalation', 5, 2)->nullable();
            $table->string('renewal_intent', 30)->nullable();
            $table->timestamps();
        });

        Schema::create('site_project_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->unique()->constrained('sites')->cascadeOnDelete();
            $table->string('project_type', 40)->nullable();
            $table->string('project_status', 40)->nullable();
            $table->date('start_date')->nullable();
            $table->date('target_completion_date')->nullable();
            $table->date('revised_target_date')->nullable();
            $table->text('target_revision_reason')->nullable();
            $table->date('actual_end_date')->nullable();
            $table->date('turnover_date')->nullable();
            $table->boolean('punch_list_resolved')->default(false);
            $table->string('ocular_inspection_status', 40)->nullable();
            $table->foreignId('ocular_inspection_report_file_id')->nullable()->constrained('site_files')->nullOnDelete();
            $table->string('architectural_approval_status', 40)->nullable();
            $table->foreignId('final_architectural_plan_file_id')->nullable()->constrained('site_files')->nullOnDelete();
            $table->foreignId('bid_comparison_file_id')->nullable()->constrained('site_files')->nullOnDelete();
            $table->string('building_permit_number', 100)->nullable();
            $table->date('building_permit_date')->nullable();
            $table->foreignId('building_permit_file_id')->nullable()->constrained('site_files')->nullOnDelete();
            $table->string('occupancy_permit_number', 100)->nullable();
            $table->date('occupancy_permit_date')->nullable();
            $table->foreignId('occupancy_permit_file_id')->nullable()->constrained('site_files')->nullOnDelete();
            $table->foreignId('certificate_of_completion_file_id')->nullable()->constrained('site_files')->nullOnDelete();
            $table->string('gateway_acceptance_status', 40)->nullable();
            $table->json('disciplines')->nullable();
            $table->timestamps();
        });

        Schema::create('site_project_contractors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_project_plan_id')->constrained('site_project_plans')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('name', 200)->nullable();
            $table->boolean('awarded')->default(false);
            $table->text('award_reason')->nullable();
            $table->foreignId('proposal_file_id')->nullable()->constrained('site_files')->nullOnDelete();
            $table->foreignId('inspection_report_file_id')->nullable()->constrained('site_files')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_project_contractors');
        Schema::dropIfExists('site_project_plans');
        Schema::dropIfExists('site_leases');
        Schema::dropIfExists('dealer_applications');
        Schema::dropIfExists('site_files');
    }
};
