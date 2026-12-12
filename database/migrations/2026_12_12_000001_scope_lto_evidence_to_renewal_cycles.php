<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lto_accreditations', function (Blueprint $table) {
            $table->unsignedInteger('completed_renewal_cycle')->default(0);
        });
        Schema::table('lto_draft_items', function (Blueprint $table) {
            $table->unsignedInteger('renewal_cycle')->default(1);
            $table->unique(['user_id', 'reference', 'item_key', 'renewal_cycle'], 'lto_draft_items_cycle_unique');
        });
        Schema::table('lto_draft_items', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'reference', 'item_key']);
        });
        Schema::table('lto_inventory_tasks', function (Blueprint $table) {
            $table->unsignedInteger('renewal_cycle')->default(1);
            $table->unique(['lto_accreditation_id', 'renewal_cycle'], 'lto_inventory_tasks_cycle_unique');
        });
        Schema::table('lto_inventory_tasks', function (Blueprint $table) {
            $table->dropUnique(['lto_accreditation_id']);
        });

        DB::table('lto_draft_items')->where('reference', 'like', 'RENEWAL:%')
            ->where('item_key', 'lto_accreditation')->select(['id', 'reference', 'fields', 'files'])
            ->chunkById(200, function ($drafts): void {
                foreach ($drafts as $draft) {
                    $fields = json_decode($draft->fields, true);
                    if (empty($fields['prior-expiry-date']) || empty($fields['validity-date']) || empty(json_decode($draft->files, true))) {
                        continue;
                    }

                    $siteIds = DB::table('sites')->where('reference_code', substr($draft->reference, strlen('RENEWAL:')))->select('id');
                    DB::table('lto_accreditations')->whereIn('site_id', $siteIds)->update(['completed_renewal_cycle' => 1]);
                }
            });
    }

    public function down(): void
    {
        if (DB::table('lto_accreditations')->where('completed_renewal_cycle', '>', 1)->exists()
            || DB::table('lto_inventory_tasks')->where('renewal_cycle', '>', 1)->exists()
            || DB::table('lto_draft_items')->where('renewal_cycle', '>', 1)->exists()) {
            throw new RuntimeException('Renewal history must be preserved before rolling back the cycle schema.');
        }

        Schema::table('lto_inventory_tasks', function (Blueprint $table) {
            $table->unique('lto_accreditation_id');
        });
        Schema::table('lto_inventory_tasks', function (Blueprint $table) {
            $table->dropUnique('lto_inventory_tasks_cycle_unique');
            $table->dropColumn('renewal_cycle');
        });
        Schema::table('lto_draft_items', function (Blueprint $table) {
            $table->unique(['user_id', 'reference', 'item_key']);
        });
        Schema::table('lto_draft_items', function (Blueprint $table) {
            $table->dropUnique('lto_draft_items_cycle_unique');
            $table->dropColumn('renewal_cycle');
        });
        Schema::table('lto_accreditations', function (Blueprint $table) {
            $table->dropColumn('completed_renewal_cycle');
        });
    }
};
