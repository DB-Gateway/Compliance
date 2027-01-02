<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dnd_report_export_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('format', 10);
            $table->string('status', 20);
            $table->unsignedSmallInteger('section_count')->default(0);
            $table->unsignedInteger('row_count')->default(0);
            $table->string('file_name', 200)->nullable();
            $table->string('file_path', 255)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->json('options_json')->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dnd_report_export_jobs');
    }
};
