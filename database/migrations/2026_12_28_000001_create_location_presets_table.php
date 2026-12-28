<?php

use App\Support\PhilippineLocationPresets;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('location_presets', function (Blueprint $table) {
            $table->id();
            $table->string('city', 120);
            $table->string('normalized_city', 120)->unique();
            $table->string('region', 80)->index();
            $table->timestamps();
        });

        $now = now();
        $rows = [];
        foreach (PhilippineLocationPresets::PRESETS_BY_REGION as $region => $cities) {
            foreach ($cities as $city) {
                $rows[] = [
                    'city' => $city,
                    'normalized_city' => mb_strtolower(trim($city)),
                    'region' => $region,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('location_presets')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('location_presets');
    }
};
