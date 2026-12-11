<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_options', function (Blueprint $table) {
            $table->id();
            $table->string('field', 30);
            $table->string('name', 30);
            $table->string('normalized_name', 60);
            $table->timestamps();
            $table->unique(['field', 'normalized_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_options');
    }
};
