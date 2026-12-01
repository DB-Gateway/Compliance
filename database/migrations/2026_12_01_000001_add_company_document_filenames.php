<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('document_acronym', 32)->nullable()->unique();
        });
        Schema::table('corporate_documents', function (Blueprint $table) {
            $table->string('stored_file_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('corporate_documents', fn (Blueprint $table) => $table->dropColumn('stored_file_name'));
        Schema::table('companies', function (Blueprint $table) {
            $table->dropUnique(['document_acronym']);
            $table->dropColumn('document_acronym');
        });
    }
};
