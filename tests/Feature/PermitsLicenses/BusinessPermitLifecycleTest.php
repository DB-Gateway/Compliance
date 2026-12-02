<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\SitePrerequisiteDecision;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BusinessPermitLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_expiring_business_permit_appears_in_dashboard_and_filtered_sites(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);
        $site->businessPermitApplications()->create([
            'application_reference' => 'BP-TEST-001',
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'permit_year' => now()->year,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'confirmed_expiry_date' => now()->addWeek()->toDateString(),
        ]);
        $this->actingAs($user)->get(route('dashboard'))->assertViewHas('metrics', fn ($metrics) => $metrics['expiring_total'] === 1);
        $this->get(route('permits-licenses.sites.index', ['readiness' => 'expiring']))
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$site->id]);
    }

    public function test_stale_correction_request_cannot_reopen_an_issued_permit(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);
        $application = $site->businessPermitApplications()->create([
            'application_reference' => 'BP-TEST-002',
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'permit_year' => now()->year,
            'status' => BusinessPermitApplication::STATUS_SUBMITTED,
        ]);

        // Model the competing issuance committing immediately after route binding.
        $issued = false;
        BusinessPermitApplication::retrieved(function ($bound) use ($application, &$issued): void {
            if (! $issued && $bound->is($application)) {
                $issued = true;
                BusinessPermitApplication::whereKey($bound->id)->update(['status' => BusinessPermitApplication::STATUS_ISSUED]);
            }
        });
        $this->actingAs($user)->post(route('permits-licenses.sites.business-permits.lgu-correction', [$site, $application]), [
            'lgu_correction_notes' => 'Review the corrected filing.',
        ])->assertSessionHasErrors('business_permit');
        $this->assertTrue($application->fresh()->isIssued());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'business_permit_lgu_correction_flagged']);
    }

    public function test_address_repair_preserves_reviews_against_the_current_reference(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);
        $attributes = [
            'application_reference' => 'BP-TEST-003',
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'permit_year' => now()->year,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'printed_address' => 'Old Street, Manila',
            'compared_reference_address' => 'Old Street, Manila',
            'address_check_status' => SitePermit::ADDRESS_MATCHED,
        ];
        $stale = $site->businessPermitApplications()->create($attributes);
        $reviewed = $site->businessPermitApplications()->create([
            ...$attributes,
            'application_reference' => 'BP-TEST-004',
            'compared_reference_address' => $site->lease_reference_address,
            'address_check_status' => SitePermit::ADDRESS_CONFIRMED_SAME_SITE,
            'address_reviewed_by' => $user->id,
        ]);

        $migration = require database_path('migrations/2026_11_28_000001_recheck_issued_permit_addresses.php');
        $migration->up();
        $this->assertSame(SitePermit::ADDRESS_MATERIAL_MISMATCH, $stale->fresh()->address_check_status);
        $this->assertSame($site->lease_reference_address, $stale->fresh()->compared_reference_address);
        $this->assertSame(SitePermit::ADDRESS_CONFIRMED_SAME_SITE, $reviewed->fresh()->address_check_status);
        $this->assertEquals($user->id, $reviewed->fresh()->address_reviewed_by);
    }

    public function test_references_continue_beyond_display_width_and_reserve_distinct_numbers(): void
    {
        $site = $this->createReadySite(User::factory()->permitsLicenses()->create());
        $year = now('Asia/Manila')->year;
        foreach ([999, 1000] as $number) {
            $copy = $site->replicate();
            $copy->reference_code = "SITE-{$year}-{$number}";
            $copy->save();
        }
        foreach ([9999, 10000] as $number) {
            $site->businessPermitApplications()->create([
                'application_reference' => "BP-{$year}-{$number}",
                'permit_year' => $year,
                'application_type' => BusinessPermitApplication::TYPE_NEW,
            ]);
        }

        $this->assertSame("SITE-{$year}-1001", Site::nextReferenceCode());
        $this->assertSame("SITE-{$year}-1002", Site::nextReferenceCode());
        $this->assertSame("BP-{$year}-10001", BusinessPermitApplication::nextReference($year));
        $this->assertSame("BP-{$year}-10002", BusinessPermitApplication::nextReference($year));
        $nextYear = $year + 1;
        $this->assertSame("BP-{$nextYear}-0001", BusinessPermitApplication::nextReference($nextYear));
    }

    private function createReadySite(User $actor): Site
    {
        Storage::fake('local');

        $company = Company::create([
            'legal_name' => 'Gateway Motors Philippines Inc.',
            'legal_address' => '1188 EDSA Balintawak, Quezon City 1106',
        ]);

        $site = Site::create([
            'reference_code' => 'SITE-2026-500',
            'company_id' => $company->id,
            'operating_name' => 'Gateway Manila Flagship',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'has_workshop' => true,
            'project_type' => Site::PROJECT_GROUND_UP,
            'lease_reference_address' => '1520 Paz St., Paco, Manila 1007',
        ]);

        $future = now('Asia/Manila')->addMonths(8)->toDateString();

        // Upload mandatory DND/baseline + BFP + Sanitary + DTI
        foreach ([
            SitePermit::TYPE_LEASE_CONTRACT => null,
            SitePermit::TYPE_TAX_DECLARATION => null,
            SitePermit::TYPE_RPT_DOCUMENT => $future,
            SitePermit::TYPE_BUILDING_PERMIT => null,
            SitePermit::TYPE_OCCUPANCY_PERMIT => null,
            SitePermit::TYPE_BFP_FSIC => $future,
            SitePermit::TYPE_SANITARY_PERMIT => $future,
            SitePermit::TYPE_DTI_PERMIT => $future,
        ] as $type => $expiry) {
            SitePermit::create([
                'site_id' => $site->id,
                'permit_type' => $type,
                'version_number' => 1,
                'is_current' => true,
                'permit_number' => strtoupper($type).'-2026-01',
                'issued_date' => now('Asia/Manila')->subMonth()->toDateString(),
                'expiry_date' => $expiry,
                'dti_star_rating' => $type === SitePermit::TYPE_DTI_PERMIT ? 4 : null,
                'file_path' => "compliance-evidence/site-permits/{$type}.pdf",
                'original_file_name' => "{$type}.pdf",
                'mime_type' => 'application/pdf',
                'file_size' => 1024,
                'file_sha256' => hash('sha256', $type),
                'printed_address' => in_array($type, SitePermit::ADDRESS_CHECKED_TYPES, true) ? $site->lease_reference_address : null,
                'compared_reference_address' => in_array($type, SitePermit::ADDRESS_CHECKED_TYPES, true) ? $site->lease_reference_address : null,
                'address_check_status' => in_array($type, SitePermit::ADDRESS_CHECKED_TYPES, true) ? SitePermit::ADDRESS_MATCHED : SitePermit::ADDRESS_NOT_APPLICABLE,
                'uploaded_by' => $actor->id,
            ]);
        }

        // Explicit local applicability decisions (Building Inspection is auto-N/A because ground_up)
        foreach ([SitePermit::TYPE_SANITARY_PERMIT, SitePermit::TYPE_DTI_PERMIT] as $applicableKey) {
            SitePrerequisiteDecision::create([
                'site_id' => $site->id,
                'prerequisite_key' => $applicableKey,
                'applicability' => SitePrerequisiteDecision::APPLICABLE,
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);
        }

        foreach ([
            SitePermit::TYPE_DEALER_DENR,
            SitePermit::TYPE_PCO_DENR_ACCREDITATION,
            SitePermit::TYPE_DEALER_HWGR,
        ] as $naKey) {
            SitePrerequisiteDecision::create([
                'site_id' => $site->id,
                'prerequisite_key' => $naKey,
                'applicability' => SitePrerequisiteDecision::NOT_APPLICABLE,
                'not_applicable_reason' => 'Not required by local city hall for this business permit cycle.',
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);
        }

        return $site;
    }

    public function test_business_permit_submission_captures_all_five_dnd_uploads_and_rechecks_the_lease_term(): void
    {
        $permits = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($permits);
        $site->permits()->whereIn('permit_type', SitePermit::DND_HANDOFF_TYPES)->delete();
        $dealer = DealerApplication::create(['reference_code' => 'DD-TEST-001', 'site_id' => $site->id]);
        $slots = [
            'lease_contract_file_input' => SitePermit::TYPE_LEASE_CONTRACT,
            'tax_declaration_file_input' => SitePermit::TYPE_TAX_DECLARATION,
            'rpt_file_input' => SitePermit::TYPE_RPT_DOCUMENT,
            'pp_building_permit_file_input' => SitePermit::TYPE_BUILDING_PERMIT,
            'pp_occupancy_permit_file_input' => SitePermit::TYPE_OCCUPANCY_PERMIT,
        ];
        $uploads = [];
        foreach ($slots as $slot => $type) {
            $uploads[$slot] = UploadedFile::fake()->createWithContent("$type.pdf", "%PDF-1.4\n$type\n%%EOF");
        }
        $this->actingAs(User::factory()->dnd()->create())->post(route('dnd.dealer-development.update', $dealer), [
            'payload' => json_encode([
                'submit_action' => 'draft', 'lease' => ['site_address' => $site->lease_reference_address],
                'project_plan' => ['project_type' => Site::PROJECT_GROUND_UP],
            ]), 'files' => $uploads,
        ], ['Accept' => 'application/json'])->assertOk();
        $this->actingAs($permits)->post(route('permits-licenses.sites.business-permits.store', $site), [
            'application_type' => BusinessPermitApplication::TYPE_NEW, 'permit_year' => now()->year,
        ])->assertSessionHasNoErrors();
        $application = $site->businessPermitApplications()->sole();
        $submit = route('permits-licenses.sites.business-permits.submit', [$site, $application]);
        $site->lease()->update(['end_date' => now('Asia/Manila')->subDay()->toDateString()]);
        $this->post($submit)->assertSessionHasErrors('business_permit');
        $this->assertSame(0, $application->submissions()->count());
        $site->lease()->update(['end_date' => now('Asia/Manila')->toDateString()]);
        $this->post($submit)->assertSessionHasNoErrors();
        $items = $application->submissions()->sole()->checklist_snapshot['items'];
        foreach ($slots as $type) {
            $this->assertSame("$type.pdf", $items[$type]['dnd_file']['original_file_name']);
            $this->assertSame(hash('sha256', "%PDF-1.4\n$type\n%%EOF"), $items[$type]['dnd_file']['file_sha256']);
        }
    }

    public function test_business_permit_start_blocked_until_green_gate_clears(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);

        // Make DENR undecided -> blocks starting!
        SitePrerequisiteDecision::where('site_id', $site->id)
            ->where('prerequisite_key', SitePermit::TYPE_DEALER_DENR)
            ->delete();

        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.store', $site), [
                'application_type' => BusinessPermitApplication::TYPE_NEW,
                'permit_year' => 2026,
            ])
            ->assertSessionHasErrors('green_gate', null, 'startBusinessPermit');

        $this->assertDatabaseCount('business_permit_applications', 0);
    }

    public function test_full_lifecycle_expiry_during_prep_immutable_snapshots_resubmission_issuance_and_lto_readiness(): void
    {
        Storage::fake('local');
        $user = User::factory()->permitsLicenses()->create();
        $site = $this->createReadySite($user);

        // 1. Start application (all green prerequisites cleared)
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.store', $site), [
                'application_type' => BusinessPermitApplication::TYPE_RENEWAL,
                'permit_year' => 2026,
            ])
            ->assertRedirect();

        $app = BusinessPermitApplication::firstOrFail();
        $this->assertSame(BusinessPermitApplication::STATUS_PREPARING, $app->status);

        // 2. Simulate BFP FSIC expiring DURING preparation -> retains application & blocks submission
        $bfp = $site->currentPermit(SitePermit::TYPE_BFP_FSIC);
        $bfp->update(['expiry_date' => now('Asia/Manila')->subDay()->toDateString()]);

        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.submit', [$site, $app]), [
                'lgu_reference_number' => 'LGU-TRACK-001',
            ])
            ->assertSessionHasErrors('business_permit');

        $this->assertSame(BusinessPermitApplication::STATUS_PREPARING, $app->fresh()->status);
        $this->assertDatabaseCount('business_permit_submissions', 0);

        // 3. Replace expired BFP FSIC -> unlocks submission #1 with immutable snapshot
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.permits.store', $site), [
                'permit_type' => SitePermit::TYPE_BFP_FSIC,
                'permit_number' => 'FSIC-2026-RENEWED',
                'expiry_date' => now('Asia/Manila')->addMonths(11)->toDateString(),
                'printed_address' => $site->lease_reference_address,
                'permit_file' => UploadedFile::fake()->create('fsic_v2.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.submit', [$site, $app]), [
                'lgu_reference_number' => 'LGU-TRACK-001',
                'submission_notes' => 'Initial city hall filing.',
            ])
            ->assertRedirect();

        $app->refresh();
        $this->assertSame(BusinessPermitApplication::STATUS_SUBMITTED, $app->status);
        $sub1 = $app->submissions()->where('submission_number', 1)->firstOrFail();
        $this->assertSame('FSIC-2026-RENEWED', $sub1->checklist_snapshot['items'][SitePermit::TYPE_BFP_FSIC]['permit']['permit_number']);

        // 4. Flag LGU correction -> replace Sanitary Permit -> Resubmit (#2) under same application
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.lgu-correction', [$site, $app]), [
                'lgu_correction_notes' => 'City Health requires updated Sanitary Permit seal.',
            ])
            ->assertRedirect();

        $this->assertSame(BusinessPermitApplication::STATUS_LGU_CORRECTION, $app->fresh()->status);

        $this->actingAs($user)
            ->post(route('permits-licenses.sites.permits.store', $site), [
                'permit_type' => SitePermit::TYPE_SANITARY_PERMIT,
                'permit_number' => 'SAN-2026-STAMPED',
                'expiry_date' => now('Asia/Manila')->addMonths(10)->toDateString(),
                'printed_address' => $site->lease_reference_address,
                'permit_file' => UploadedFile::fake()->create('sanitary_v2.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.submit', [$site, $app]), [
                'lgu_reference_number' => 'LGU-TRACK-002',
                'submission_notes' => 'Resubmitted with updated Sanitary Permit.',
            ])
            ->assertRedirect();

        $sub2 = $app->submissions()->where('submission_number', 2)->firstOrFail();
        // Verify snapshot #1 was NOT mutated by later permit upload!
        $this->assertSame('SANITARY_PERMIT-2026-01', $sub1->fresh()->checklist_snapshot['items'][SitePermit::TYPE_SANITARY_PERMIT]['permit']['permit_number']);
        $this->assertSame('SAN-2026-STAMPED', $sub2->checklist_snapshot['items'][SitePermit::TYPE_SANITARY_PERMIT]['permit']['permit_number']);

        // 5. Issuance: differing printed expiry date requires explicit confirmation
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.issue', [$site, $app]), [
                'issued_permit_number' => 'MP-MNL-2026-7788',
                'issued_date' => '2026-01-20',
                'printed_expiry_date' => '2027-01-19', // differs from 2026-12-31
                'expiry_override_confirmed' => false,
                'printed_address' => $site->lease_reference_address,
                'permit_file' => UploadedFile::fake()->create('mayors_permit.pdf', 150, 'application/pdf'),
            ])
            ->assertSessionHasErrors('expiry_override_confirmed');

        // Confirm custom printed expiry -> permit issued while Receipt & CTC remain pending
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.issue', [$site, $app]), [
                'issued_permit_number' => 'MP-MNL-2026-7788',
                'issued_date' => '2026-01-20',
                'printed_expiry_date' => '2027-01-19',
                'expiry_override_confirmed' => true,
                'printed_address' => $site->lease_reference_address,
                'permit_file' => UploadedFile::fake()->create('mayors_permit.pdf', 150, 'application/pdf'),
            ])
            ->assertRedirect();

        $app->refresh();
        $this->assertSame(BusinessPermitApplication::STATUS_ISSUED, $app->status);
        $this->assertSame('2027-01-19', $app->confirmed_expiry_date->toDateString());
        $this->assertTrue($app->expiry_override_confirmed);
        $this->assertFalse($app->hasReceipt());
        $this->assertFalse($app->hasCtc());
        $this->assertFalse($app->isLtoBusinessPermitReady());

        // 6. Record Receipt separately -> still not LTO ready until CTC obtained
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.receipt', [$site, $app]), [
                'receipt_number' => 'OR-2026-55441',
                'receipt_file' => UploadedFile::fake()->create('receipt.pdf', 80, 'application/pdf'),
            ])
            ->assertRedirect();

        $app->refresh();
        $this->assertTrue($app->hasReceipt());
        $this->assertFalse($app->isLtoBusinessPermitReady());

        // 7. Record CTC obtained -> LTO Business Permit readiness unlocks!
        $this->actingAs($user)
            ->post(route('permits-licenses.sites.business-permits.ctc', [$site, $app]), [
                'ctc_status' => BusinessPermitApplication::CTC_OBTAINED,
                'ctc_file' => UploadedFile::fake()->create('ctc.pdf', 90, 'application/pdf'),
            ])
            ->assertRedirect();

        $app->refresh();
        $this->assertTrue($app->hasCtc());
        $this->assertTrue($app->isLtoBusinessPermitReady());

        $this->put(route('permits-licenses.sites.update', $site), [
            ...$site->only(['company_id', 'operating_name', 'facility_type', 'facility_classification']),
            'lease_reference_address' => '45 Different Street, Manila',
        ])->assertSessionHasNoErrors();
        $this->assertSame(SitePermit::ADDRESS_MATERIAL_MISMATCH, $app->fresh()->address_check_status);
        $this->assertFalse($app->fresh()->isLtoBusinessPermitReady());

        // Downloads succeed for permit, receipt, and ctc
        $this->actingAs($user)->get(route('permits-licenses.sites.business-permits.download', [$site, $app, 'permit']))->assertOk();
        $this->actingAs($user)->get(route('permits-licenses.sites.business-permits.download', [$site, $app, 'receipt']))->assertOk();
        $this->actingAs($user)->get(route('permits-licenses.sites.business-permits.download', [$site, $app, 'ctc']))->assertOk();
        $permit = $site->currentPermits()->where('permit_type', SitePermit::TYPE_DTI_PERMIT)->firstOrFail();
        $bytes = "%PDF-1.4\nDTI permit\n%%EOF";
        Storage::disk('local')->put($permit->file_path, $bytes);
        $folders = $this->actingAs(User::factory()->dnd()->create())
            ->get(route('permits-licenses.company-documents.index'))->assertOk()->viewData('folders');
        $files = collect($folders[0]['files'])->keyBy('id');
        $this->get($files["permit-{$permit->id}"]['preview_url'])->assertOk()->assertStreamedContent($bytes);
        foreach (['permit', 'receipt', 'ctc'] as $type) {
            $this->get($files["business-{$app->id}-{$type}"]['download_url'])->assertOk()->assertDownload();
        }
        $this->post(route('permits-licenses.sites.permits.store', $site), [])->assertForbidden();
    }
}
