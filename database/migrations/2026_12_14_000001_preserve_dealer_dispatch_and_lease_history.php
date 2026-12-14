<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dealer_applications', function (Blueprint $table): void {
            $table->json('corporate_dispatch_history')->nullable();
        });

        Schema::table('site_leases', function (Blueprint $table): void {
            $table->json('renewal_draft')->nullable();
        });

        Schema::create('site_lease_terms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_lease_id')->constrained()->cascadeOnDelete();
            $table->json('terms');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('site_lease_terms')->exists()
            || DB::table('site_leases')->whereNotNull('renewal_draft')->exists()
            || DB::table('dealer_applications')->whereNotNull('corporate_dispatch_history')->exists()) {
            throw new RuntimeException('Rolling back would discard signed lease or corporate dispatch evidence. Preserve the records before rolling back.');
        }

        Schema::dropIfExists('site_lease_terms');
        Schema::table('site_leases', function (Blueprint $table): void {
            $table->dropColumn('renewal_draft');
        });
        Schema::table('dealer_applications', function (Blueprint $table): void {
            $table->dropColumn('corporate_dispatch_history');
        });
    }
};
