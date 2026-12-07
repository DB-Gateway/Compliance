<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_project_contractors', function (Blueprint $table) {
            $table->foreignId('bid_comparison_file_id')->nullable()->constrained('site_files')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('site_project_contractors', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bid_comparison_file_id');
        });
    }
};
