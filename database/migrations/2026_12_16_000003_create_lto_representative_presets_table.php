<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('lto_representative_presets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('representative');
            $table->string('designation');
            $table->string('residential_address', 300);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lto_representative_presets');
    }
};
