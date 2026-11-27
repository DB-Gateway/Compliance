<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Shared legal companies and dealership sites foundation used by Permits & Licenses
     * and upcoming DND, BIR, and Sales Support modules.
     */
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('legal_name', 200)->unique();
            $table->text('legal_address');
            $table->string('tin', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code', 40)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('parent_site_id')->nullable()->constrained('sites')->nullOnDelete();

            $table->string('operating_name', 200);
            $table->string('origin_type', 40)->default('existing_operating_site');
            $table->string('property_tenure', 30)->default('leased');
            $table->string('facility_type', 30)->default('main');
            $table->string('facility_classification', 40)->default('3S');
            $table->boolean('has_workshop')->default(false);
            $table->string('project_type', 30)->nullable();

            $table->text('lease_reference_address')->nullable();
            $table->string('city', 120)->nullable();
            $table->string('region', 80)->nullable();
            $table->string('status', 30)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status'], 'sites_company_status_idx');
            $table->index(['origin_type', 'status'], 'sites_origin_status_idx');
            $table->index(['area_id'], 'sites_area_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sites');
        Schema::dropIfExists('companies');
    }
};
