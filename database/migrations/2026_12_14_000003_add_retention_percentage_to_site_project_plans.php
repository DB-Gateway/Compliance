<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_project_plans', function (Blueprint $table) {
            $table->decimal('retention_percentage', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('site_project_plans', function (Blueprint $table) {
            $table->dropColumn('retention_percentage');
        });
    }
};
