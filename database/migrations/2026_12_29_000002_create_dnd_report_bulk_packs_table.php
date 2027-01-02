<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dnd_report_bulk_packs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('scope', 20)->default('personal')->index();
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->json('config_json');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dnd_report_bulk_packs');
    }
};
