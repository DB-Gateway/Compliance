<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lto_inventory_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lto_accreditation_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->json('units')->nullable();
            $table->string('submitter_name')->nullable();
            $table->string('designation')->nullable();
            $table->unsignedInteger('version')->default(0);
            $table->unsignedInteger('exported_version')->nullable();
            $table->string('signed_path')->nullable();
            $table->string('signed_name')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lto_inventory_tasks');
    }
};
