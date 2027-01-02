<?php

namespace Tests\Feature\Dnd;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\DndReportPreset;
use App\Models\Site;
use App\Models\SiteLease;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role): User
    {
        return User::factory()->create([
            'system_role' => $role,
            'account_status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validPresetPayload(string $scope = 'personal'): array
    {
        return [
            'name' => 'Regional Lease Summary',
            'description' => 'Active leases by region',
            'scope' => $scope,
            'config' => [
                'schemaVersion' => 1,
                'title' => 'Regional Lease Summary',
                'globalFilters' => [],
                'globalFilterLogic' => 'AND',
                'sections' => [
                    [
                        'id' => 'sec-1',
                        'title' => 'By Region',
                        'viewType' => 'matrix',
                        'rowField' => 'region',
                        'colField' => 'leaseStatus',
                        'matrixValue' => 'lease_count',
                        'filters' => [],
                        'filterLogic' => 'AND',
                    ],
                ],
            ],
        ];
    }

    public function test_feature_gate_returns_404_when_disabled(): void
    {
        config()->set('compliance.features.dnd_reports', false);
        $dnd = $this->createUser(User::ROLE_DND);

        $this->actingAs($dnd)->get('/dnd/dealer-development/reports')->assertNotFound();
        $this->actingAs($dnd)->getJson('/dnd/dealer-development/reports/dataset')->assertNotFound();
        $this->actingAs($dnd)->getJson('/dnd/dealer-development/reports/history')->assertNotFound();
    }

    public function test_rbac_blocks_non_dnd_and_non_admin_roles(): void
    {
        config()->set('compliance.features.dnd_reports', true);

        foreach ([
            User::ROLE_BIR,
            User::ROLE_PERMITS_LICENSES,
            User::ROLE_SALES_SUPPORT,
            User::ROLE_INVENTORY,
        ] as $role) {
            $user = $this->createUser($role);
            $this->actingAs($user)->get('/dnd/dealer-development/reports')->assertForbidden();
            $this->actingAs($user)->getJson('/dnd/dealer-development/reports/dataset')->assertForbidden();
            $this->actingAs($user)->postJson('/dnd/dealer-development/reports/presets', $this->validPresetPayload())->assertForbidden();
            $this->actingAs($user)->getJson('/dnd/dealer-development/reports/history')->assertForbidden();
        }
    }

    public function test_dataset_returns_live_dnd_rows_with_shared_lease_dedup_and_pretermination(): void
    {
        config()->set('compliance.features.dnd_reports', true);
        $dnd = $this->createUser(User::ROLE_DND);

        $company = Company::create([
            'legal_name' => 'AutoNation PH',
            'legal_address' => 'Makati City',
        ]);

        $lease = SiteLease::create([
            'site_address' => '123 Ayala Ave',
            'city' => 'Makati City',
            'region' => 'NCR District 1',
            'start_date' => now()->subYear()->toDateString(),
            'end_date' => now()->addYears(3)->toDateString(),
            'pretermination_date' => now()->addMonths(2)->toDateString(),
            'monthly_rent' => 300000,
            'annual_escalation' => 0,
        ]);

        $site1 = Site::create([
            'company_id' => $company->id,
            'current_lease_id' => $lease->id,
            'reference_code' => 'SITE-001',
            'operating_name' => 'Metro Auto Main',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'property_tenure' => Site::TENURE_LEASED,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'region' => 'NCR District 1',
            'city' => 'Makati City',
            'created_by' => $dnd->id,
        ]);

        $site2 = Site::create([
            'company_id' => $company->id,
            'current_lease_id' => $lease->id,
            'reference_code' => 'SITE-002',
            'operating_name' => 'Metro Auto Satellite',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'property_tenure' => Site::TENURE_LEASED,
            'facility_type' => Site::FACILITY_TYPE_SATELLITE,
            'facility_classification' => '1S',
            'region' => 'NCR District 1',
            'city' => 'Makati City',
            'created_by' => $dnd->id,
        ]);

        $ownedSite = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-003',
            'operating_name' => 'Cebu Owned Hub',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'property_tenure' => Site::TENURE_OWNED,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'region' => 'Visayas',
            'city' => 'Cebu City',
            'created_by' => $dnd->id,
        ]);

        foreach ([$site1, $site2, $ownedSite] as $i => $site) {
            DealerApplication::create([
                'reference_code' => 'DEALER-2026-00'.($i + 1),
                'site_id' => $site->id,
                'status' => 'completed',
                'current_stage' => 'lease-details',
                'created_by' => $dnd->id,
            ]);
        }

        $res = $this->actingAs($dnd)->getJson('/dnd/dealer-development/reports/dataset');
        $res->assertOk();
        $rows = $res->json('rows');
        $this->assertCount(3, $rows);

        $leasedRow = collect($rows)->firstWhere('dealer', 'Metro Auto Main');
        $this->assertTrue($leasedRow['sharedLease']);
        $this->assertTrue($leasedRow['preTerminated']);
        $this->assertSame('Expiring', $leasedRow['leaseStatus']);
        $this->assertSame(300000, $leasedRow['monthlyRent']);
        $this->assertArrayNotHasKey('lessor', $leasedRow);
        $this->assertArrayNotHasKey('permitCompliance', $leasedRow);
        $this->assertArrayNotHasKey('document', $leasedRow);

        $ownedRow = collect($rows)->firstWhere('dealer', 'Cebu Owned Hub');
        $this->assertSame('Owned', $ownedRow['ownership']);
        $this->assertSame('Site Details', $ownedRow['currentStage']);
        $this->assertNull($ownedRow['monthlyRent']);
        $this->assertSame('Not available', $ownedRow['leaseStatus']);
    }

    public function test_preset_and_bulk_pack_scoping_and_forbidden_field_rejection(): void
    {
        config()->set('compliance.features.dnd_reports', true);
        $dnd1 = $this->createUser(User::ROLE_DND);
        $dnd2 = $this->createUser(User::ROLE_DND);
        $admin = $this->createUser(User::ROLE_SYSTEM_ADMIN);

        // DND cannot create shared preset
        $this->actingAs($dnd1)
            ->postJson('/dnd/dealer-development/reports/presets', $this->validPresetPayload('shared'))
            ->assertForbidden();

        // DND can create personal preset
        $createRes = $this->actingAs($dnd1)
            ->postJson('/dnd/dealer-development/reports/presets', $this->validPresetPayload('personal'))
            ->assertCreated();
        $presetId = $createRes->json('preset.id');

        // Another DND user cannot update or delete dnd1's personal preset
        $this->actingAs($dnd2)
            ->patchJson("/dnd/dealer-development/reports/presets/{$presetId}", $this->validPresetPayload('personal'))
            ->assertForbidden();
        $this->actingAs($dnd2)
            ->deleteJson("/dnd/dealer-development/reports/presets/{$presetId}")
            ->assertForbidden();

        // Admin can create shared preset; DND cannot update/delete shared preset
        $adminRes = $this->actingAs($admin)
            ->postJson('/dnd/dealer-development/reports/presets', $this->validPresetPayload('shared'))
            ->assertCreated();
        $sharedId = $adminRes->json('preset.id');

        $this->actingAs($dnd1)
            ->patchJson("/dnd/dealer-development/reports/presets/{$sharedId}", $this->validPresetPayload('personal'))
            ->assertForbidden();

        // Forbidden keys rejected with 422
        $badPayload = $this->validPresetPayload('personal');
        $badPayload['config']['globalFilters'] = [
            ['field' => 'lessor', 'operator' => 'is_any', 'values' => ['Someone']],
        ];
        $this->actingAs($dnd1)
            ->postJson('/dnd/dealer-development/reports/presets', $badPayload)
            ->assertUnprocessable();

        // Bulk pack scoping
        $packRes = $this->actingAs($dnd1)
            ->postJson('/dnd/dealer-development/reports/bulk-packs', [
                'name' => 'My Pack',
                'scope' => 'personal',
                'config' => ['schemaVersion' => 1, 'sections' => $this->validPresetPayload()['config']['sections']],
            ])
            ->assertCreated();
        $packId = $packRes->json('bulkPack.id');

        $this->actingAs($dnd2)
            ->deleteJson("/dnd/dealer-development/reports/bulk-packs/{$packId}")
            ->assertForbidden();

        $this->actingAs($dnd1)
            ->deleteJson("/dnd/dealer-development/reports/bulk-packs/{$packId}")
            ->assertOk();
    }

    public function test_legacy_preset_with_removed_keys_is_sanitized_with_warnings_on_dataset(): void
    {
        config()->set('compliance.features.dnd_reports', true);
        $dnd = $this->createUser(User::ROLE_DND);

        DndReportPreset::create([
            'owner_user_id' => $dnd->id,
            'scope' => DndReportPreset::SCOPE_PERSONAL,
            'name' => 'Legacy Preset',
            'schema_version' => 1,
            'config_json' => [
                'schemaVersion' => 1,
                'globalFilters' => [
                    ['field' => 'permitCompliance', 'operator' => 'is_any', 'values' => ['Compliant']],
                ],
                'globalFilterLogic' => 'AND',
                'sections' => [
                    [
                        'id' => 's1',
                        'title' => 'Legacy',
                        'viewType' => 'tabular',
                        'groupBy' => 'none',
                        'sortBy' => 'dealer',
                        'sortDir' => 'asc',
                        'tabularColumns' => ['company', 'lessor', 'document'],
                    ],
                ],
            ],
        ]);

        $res = $this->actingAs($dnd)->getJson('/dnd/dealer-development/reports/dataset');
        $res->assertOk();
        $this->assertNotEmpty($res->json('warnings'));
        $this->assertSame(['dealer', 'company'], $res->json('presets.0.config.sections.0.tabularColumns'));
    }

    public function test_export_history_and_download_scoping_and_headers(): void
    {
        Storage::fake('local');
        config()->set('compliance.features.dnd_reports', true);

        $dnd1 = $this->createUser(User::ROLE_DND);
        $dnd2 = $this->createUser(User::ROLE_DND);
        $admin = $this->createUser(User::ROLE_SYSTEM_ADMIN);

        $exportPayload = [
            'title' => 'Q4 DND Report',
            'format' => 'xlsx',
            'oneSheetPerSection' => true,
            'includeSummarySheet' => true,
            'globalFilters' => [],
            'globalFilterLogic' => 'AND',
            'sections' => $this->validPresetPayload()['config']['sections'],
        ];

        $res1 = $this->actingAs($dnd1)->postJson('/dnd/dealer-development/reports/export', $exportPayload);
        $res1->assertCreated();
        $jobId1 = $res1->json('job.id');
        $this->assertSame('completed', $res1->json('job.status'));

        $res2 = $this->actingAs($dnd2)->postJson('/dnd/dealer-development/reports/export', array_merge($exportPayload, [
            'format' => 'pdf',
            'orientation' => 'landscape',
        ]));
        $res2->assertCreated();
        $jobId2 = $res2->json('job.id');

        // dnd1 sees only own job in history
        $histDnd1 = $this->actingAs($dnd1)->getJson('/dnd/dealer-development/reports/history')->assertOk();
        $this->assertCount(1, $histDnd1->json('jobs'));
        $this->assertSame($jobId1, $histDnd1->json('jobs.0.id'));

        // system_admin sees all jobs
        $histAdmin = $this->actingAs($admin)->getJson('/dnd/dealer-development/reports/history')->assertOk();
        $this->assertCount(2, $histAdmin->json('jobs'));

        // dnd1 cannot download dnd2's job
        $this->actingAs($dnd1)->get("/dnd/dealer-development/reports/exports/{$jobId2}/download")->assertForbidden();

        // dnd1 can download own job with Cache-Control: private, no-store
        $dl = $this->actingAs($dnd1)->get("/dnd/dealer-development/reports/exports/{$jobId1}/download");
        $dl->assertOk();
        $this->assertStringContainsString('no-store', (string) $dl->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $dl->headers->get('Cache-Control'));
        $this->assertStringContainsString('attachment', (string) $dl->headers->get('Content-Disposition'));
    }

    public function test_reports_index_renders_when_view_exists_and_gates_history_ui(): void
    {
        if (! view()->exists('dnd.reports.index')) {
            $this->markTestSkipped('Blade view dnd.reports.index is not yet created.');
        }

        config()->set('compliance.features.dnd_reports', true);
        config()->set('compliance.features.dnd_reports_history_ui_for_dnd', false);

        $dnd = $this->createUser(User::ROLE_DND);
        $admin = $this->createUser(User::ROLE_SYSTEM_ADMIN);

        $dndRes = $this->actingAs($dnd)->get('/dnd/dealer-development/reports')->assertOk();
        $dndRes->assertDontSee('Export History');

        $adminRes = $this->actingAs($admin)->get('/dnd/dealer-development/reports')->assertOk();
        $adminRes->assertSee('Export History');
    }
}
