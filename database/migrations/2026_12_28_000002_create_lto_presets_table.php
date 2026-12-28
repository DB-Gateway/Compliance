<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lto_presets', function (Blueprint $table) {
            $table->id();
            $table->string('category', 40)->index();
            $table->string('name', 255);
            $table->string('designation', 255)->nullable();
            $table->string('residential_address', 300)->nullable();
            $table->json('secretary_certificate')->nullable();
            $table->json('id_documents');
            $table->boolean('is_default')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        $corazonFixture = database_path('seeders/fixtures/lto-presets/Corazon_Ortega_Gateway_ID.pdf');
        $cesarioFixture = database_path('seeders/fixtures/lto-presets/Cesario_Bruan_Gateway_ID.pdf');

        DB::table('lto_presets')->insert([
            [
                'category' => 'authorized_representative',
                'name' => 'Corazon G. Ortega',
                'designation' => 'VP Sales Support',
                'residential_address' => '2280 Chino Roces Avenue Extension Magallanes Makati City',
                'secretary_certificate' => null,
                'id_documents' => json_encode([
                    [
                        'id' => 'default-corazon-gateway-id',
                        'path' => 'sales-support/lto-presets/defaults/Corazon_Ortega_Gateway_ID.pdf',
                        'name' => 'Corazon_Ortega_Gateway_ID.pdf',
                        'mime' => 'application/pdf',
                        'size' => is_file($corazonFixture) ? (int) filesize($corazonFixture) : null,
                        'uploaded_at' => $now->toIso8601String(),
                    ],
                ], JSON_THROW_ON_ERROR),
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'category' => 'corporate_secretary',
                'name' => 'Cesario B. Bruan Jr.',
                'designation' => 'VP-Legal and Compliance / Division Head',
                'residential_address' => null,
                'secretary_certificate' => null,
                'id_documents' => json_encode([
                    [
                        'id' => 'default-cesario-gateway-id',
                        'path' => 'sales-support/lto-presets/defaults/Cesario_Bruan_Gateway_ID.pdf',
                        'name' => 'Cesario_Bruan_Gateway_ID.pdf',
                        'mime' => 'application/pdf',
                        'size' => is_file($cesarioFixture) ? (int) filesize($cesarioFixture) : null,
                        'uploaded_at' => $now->toIso8601String(),
                    ],
                ], JSON_THROW_ON_ERROR),
                'is_default' => true,
                'created_by' => null,
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('lto_presets');
    }
};
