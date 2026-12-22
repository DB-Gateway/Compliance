<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dnd_storage_items', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 50);
            $table->unsignedBigInteger('parent_id')->default(0);
            $table->string('kind', 20);
            $table->string('title', 120);
            $table->string('name_key', 150);
            $table->string('path')->nullable();
            $table->string('filename')->nullable();
            $table->string('mime', 50)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['scope', 'parent_id', 'name_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dnd_storage_items');
    }
};
