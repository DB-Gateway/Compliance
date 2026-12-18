<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Check before changing any schema: a file cannot be assigned to two leases.
        $owners = [];
        $fields = ['lease_contract_file_id', 'tax_declaration_file_id', 'rpt_file_id', 'site_plan_file_id'];
        $check = static function (int $leaseId, array $data) use (&$owners, $fields): void {
            foreach ($fields as $field) {
                $id = (int) ($data[$field] ?? 0);
                if (! $id) continue;
                if (isset($owners[$id]) && $owners[$id] !== $leaseId) {
                    throw new RuntimeException("Lease evidence {$id} is referenced by multiple leases; resolve ownership before migrating.");
                }
                $owners[$id] = $leaseId;
            }
        };
        foreach (DB::table('site_leases')->orderBy('id')->lazyById() as $lease) {
            $check((int) $lease->id, (array) $lease);
            $check((int) $lease->id, json_decode($lease->renewal_draft ?? '[]', true) ?: []);
        }
        foreach (DB::table('site_lease_terms')->orderBy('id')->lazyById() as $term) {
            $check((int) $term->site_lease_id, json_decode($term->terms, true) ?: []);
        }
        $ids = array_keys($owners);
        foreach ([
            'dealer_applications' => ['bp_file_id', 'noa_file_id', 'sec_cert_file_id', 'da_file_id'],
            'site_project_plans' => ['ocular_inspection_report_file_id', 'final_architectural_plan_file_id', 'bid_comparison_file_id', 'building_permit_file_id', 'occupancy_permit_file_id', 'certificate_of_completion_file_id'],
            'site_project_contractors' => ['proposal_file_id', 'inspection_report_file_id', 'bid_comparison_file_id'],
        ] as $table => $columns) {
            if (! Schema::hasTable($table)) continue;
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column) && $ids && DB::table($table)->whereIn($column, $ids)->exists()) {
                    throw new RuntimeException("Lease evidence is also referenced by {$table}.{$column}; resolve ownership before migrating.");
                }
            }
        }
        Schema::table('sites', function (Blueprint $table): void {
            $table->foreignId('current_lease_id')->nullable()->constrained('site_leases')->nullOnDelete();
        });
        Schema::table('site_files', function (Blueprint $table): void {
            $table->dropForeign(['site_id']);
            $table->unsignedBigInteger('site_id')->nullable()->change();
            $table->foreignId('site_lease_id')->nullable()->constrained('site_leases')->nullOnDelete();
            $table->foreign('site_id')->references('id')->on('sites')->nullOnDelete();
        });
        Schema::table('site_leases', function (Blueprint $table): void {
            $table->dropForeign(['site_id']);
            $table->unsignedBigInteger('site_id')->nullable()->change();
            $table->foreign('site_id')->references('id')->on('sites')->nullOnDelete();
        });

        DB::table('site_leases')->orderBy('id')->chunkById(200, function ($leases): void {
            foreach ($leases as $lease) {
                DB::table('sites')->where('id', $lease->site_id)->whereNull('current_lease_id')
                    ->update(['current_lease_id' => $lease->id]);
                $fileIds = array_filter([
                    $lease->lease_contract_file_id,
                    $lease->tax_declaration_file_id,
                    $lease->rpt_file_id,
                    $lease->site_plan_file_id,
                ]);
                $draft = json_decode($lease->renewal_draft ?? '[]', true);
                foreach (['lease_contract_file_id', 'tax_declaration_file_id', 'rpt_file_id', 'site_plan_file_id'] as $key) {
                    if (!empty($draft[$key])) $fileIds[] = $draft[$key];
                }
                $fileIds = array_unique($fileIds);
                if ($fileIds) {
                    DB::table('site_files')->whereIn('id', $fileIds)->update(['site_lease_id' => $lease->id, 'site_id' => null]);
                }
                $termRows = DB::table('site_lease_terms')->where('site_lease_id', $lease->id)->pluck('terms');
                foreach ($termRows as $termsJson) {
                    $terms = json_decode($termsJson, true) ?: [];
                    foreach (['lease_contract_file_id', 'tax_declaration_file_id', 'rpt_file_id', 'site_plan_file_id'] as $key) {
                        if (!empty($terms[$key])) {
                            DB::table('site_files')->where('id', $terms[$key])
                                ->update(['site_lease_id' => $lease->id, 'site_id' => null]);
                        }
                    }
                }
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Shared lease ownership migration is irreversible because it may contain linked lease evidence.');
    }
};
