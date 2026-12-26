<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dnd_storage_items', function (Blueprint $table) {
            $table->string('department', 40)->default('dnd')->after('id');
            $table->dropUnique(['scope', 'parent_id', 'name_key']);
            $table->unique(['department', 'scope', 'parent_id', 'name_key'], 'dnd_storage_items_dept_scope_parent_name_unique');
            $table->index(['department', 'scope'], 'dnd_storage_items_dept_scope_index');
        });

        Schema::create('archived_documents', function (Blueprint $table) {
            $table->id();
            $table->string('department', 40);
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dealer_application_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('document_year');
            $table->string('section_key', 50);
            $table->string('document_type', 60);
            $table->string('title', 150);
            $table->string('reference_number', 120)->nullable();
            $table->date('validity_date')->nullable();
            $table->string('file_path');
            $table->string('original_file_name');
            $table->string('mime_type', 80)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('file_sha256', 64)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['department', 'site_id', 'document_year'], 'archived_docs_dept_site_year_idx');
            $table->unique(['department', 'site_id', 'document_year', 'document_type'], 'archived_docs_dept_site_year_type_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archived_documents');

        Schema::table('dnd_storage_items', function (Blueprint $table) {
            $table->dropUnique('dnd_storage_items_dept_scope_parent_name_unique');
            $table->dropIndex('dnd_storage_items_dept_scope_index');
            $table->dropColumn('department');
            $table->unique(['scope', 'parent_id', 'name_key']);
        });
    }
};
