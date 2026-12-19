<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_leases', function (Blueprint $table): void {
            $table->date('pretermination_date')->nullable();
            $table->foreignId('pretermination_file_id')->nullable()->constrained('site_files')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('site_leases', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('pretermination_file_id');
            $table->dropColumn('pretermination_date');
        });
    }
};
