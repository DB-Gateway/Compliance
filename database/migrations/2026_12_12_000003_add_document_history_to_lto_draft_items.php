<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lto_draft_items', function (Blueprint $table) {
            $table->json('document_history')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('lto_draft_items', function (Blueprint $table) {
            $table->dropColumn('document_history');
        });
    }
};
