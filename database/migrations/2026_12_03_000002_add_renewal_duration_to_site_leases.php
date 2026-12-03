<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_leases', function (Blueprint $table) {
            $table->unsignedInteger('renewal_duration_months')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('site_leases', function (Blueprint $table) {
            $table->dropColumn('renewal_duration_months');
        });
    }
};
