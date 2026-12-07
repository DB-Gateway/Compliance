<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('corporate_documents', function (Blueprint $table) {
            $table->foreignId('site_id')->nullable()->after('company_id')->constrained('sites')->cascadeOnDelete();
            $table->dropUnique('corp_docs_company_type_version_unique');
            $table->unique(
                ['company_id', 'site_id', 'document_type', 'version_number'],
                'corp_docs_company_site_type_version_unique'
            );
            $table->index(['site_id', 'document_type', 'is_current'], 'corp_docs_site_type_current_index');
        });
    }

    public function down(): void
    {
        Schema::table('corporate_documents', function (Blueprint $table) {
            $table->dropIndex('corp_docs_site_type_current_index');
            $table->dropUnique('corp_docs_company_site_type_version_unique');
            $table->dropConstrainedForeignId('site_id');
            $table->unique(['company_id', 'document_type', 'version_number'], 'corp_docs_company_type_version_unique');
        });
    }
};
