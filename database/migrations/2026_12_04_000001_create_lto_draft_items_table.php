<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lto_draft_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 80);
            $table->string('item_key', 80);
            $table->json('fields');
            $table->json('files');
            $table->unsignedInteger('version');
            $table->timestamps();
            $table->unique(['user_id', 'reference', 'item_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lto_draft_items');
    }
};
