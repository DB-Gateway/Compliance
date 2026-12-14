<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lto_draft_items', function (Blueprint $table) {
            $table->json('permit_evidence')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('lto_draft_items')->whereNotNull('permit_evidence')->exists()) {
            throw new RuntimeException('Archived Business Permit evidence must be preserved before rolling back this migration.');
        }

        Schema::table('lto_draft_items', function (Blueprint $table) {
            $table->dropColumn('permit_evidence');
        });
    }
};
