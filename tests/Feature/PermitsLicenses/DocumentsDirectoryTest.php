<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Models\SitePermit;
use App\Models\SiteProjectPlan;
use App\Models\User;
use App\Services\PermitsLicenses\CompanyDocumentDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentsDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_access_and_sidebar_navigation(): void
    {
        $this->withoutVite();
        $permitsUser = User::factory()->permitsLicenses()->create();
        $adminUser = User::factory()->admin()->create();

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.documents.index'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Documents Directory')
            ->assertSee(route('permits-licenses.documents.index'), false);

        $this->actingAs($adminUser)
            ->get(route('permits-licenses.documents.index'))
            ->assertOk();

        // System admin sidebar stays clean for Task 7's unified /documents root
        $this->actingAs($adminUser)
            ->get(route('permits-licenses.dashboard'))
            ->assertOk()
            ->assertDontSee(route('permits-licenses.documents.index'), false);

        foreach ([
            User::factory()->dnd()->create(),
            User::factory()->bir()->create(),
            User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]),
            User::factory()->inventory()->create(),
        ] as $deniedUser) {
            $this->actingAs($deniedUser)
                ->get(route('permits-licenses.documents.index'))
                ->assertForbidden();
        }
    }

    public function test_visibility_matches_permits_page_and_blocks_pre_noa_dnd_drafts(): void
    {
        $this->withoutVite();
        $disk = Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Alpha Motors', 'legal_address' => 'Manila']);

        // 1. Pre-NOA DND draft (must be hidden)
        $draftSite = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-DRAFT-001',
            'operating_name' => 'Draft Hidden Dealer',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'status' => 'active',
        ]);
        DealerApplication::create([
            'site_id' => $draftSite->id,
            'reference_code' => 'APP-DRAFT-001',
            'noa_status' => 'pending',
        ]);

        // 2. Post-NOA DND site (must be visible)
        $approvedSite = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-NOA-002',
            'operating_name' => 'Approved NOA Dealer',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'status' => 'active',
        ]);
        $disk->put("dnd-sites/{$approvedSite->id}/noa.pdf", 'noa');
        $noaFile = SiteFile::create([
            'site_id' => $approvedSite->id,
            'context' => 'noa_award_file_input',
            'original_file_name' => 'noa.pdf',
            'file_path' => "dnd-sites/{$approvedSite->id}/noa.pdf",
            'mime_type' => 'application/pdf',
            'file_size' => 3,
        ]);
        DealerApplication::create([
            'site_id' => $approvedSite->id,
            'reference_code' => 'APP-NOA-002',
            'noa_status' => 'signed_and_notarized',
            'noa_file_id' => $noaFile->id,
        ]);

        // 3. Standalone existing operating site (must be visible)
        $standaloneSite = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-STD-003',
            'operating_name' => 'Standalone Operating Dealer',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'status' => 'active',
        ]);

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.documents.index'))
            ->assertOk()
            ->assertDontSee('Draft Hidden Dealer')
            ->assertSee('Approved NOA Dealer')
            ->assertSee('Standalone Operating Dealer');

        $this->get(route('permits-licenses.documents.index', [$company, $draftSite]))
            ->assertNotFound();

        $otherCompany = Company::create(['legal_name' => 'Beta Corp', 'legal_address' => 'Cebu']);
        $this->get(route('permits-licenses.documents.index', [$otherCompany, $approvedSite]))
            ->assertNotFound();
    }

    public function test_grouping_and_dealer_header_work_across_all_group_modes(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Gateway Corp', 'legal_address' => 'Manila']);

        $siteA = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-A-001',
            'operating_name' => 'North Dealer',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'region' => 'North Luzon',
            'facility_hub' => 'Central Hub',
            'facility_classification' => Site::CLASSIFICATIONS['3S'],
            'dealer_operational_status' => Site::DEALER_STATUS_ACTIVE,
            'property_tenure' => Site::TENURE_OWNED,
            'lease_reference_address' => '123 MacArthur Hwy',
        ]);
        $siteB = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-B-002',
            'operating_name' => 'Unassigned Region Dealer',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'region' => null,
        ]);
        $siteB->forceFill(['dealer_operational_status' => Site::DEALER_STATUS_CLOSED])->save();

        $this->actingAs($permitsUser);

        // Company grouping
        $this->get(route('permits-licenses.documents.index', ['group' => 'company']))
            ->assertOk()
            ->assertSee('Gateway Corp');

        // Region grouping pins "Region not recorded" first
        $regionResponse = $this->get(route('permits-licenses.documents.index', ['group' => 'region']))
            ->assertOk();
        $regionFolders = $regionResponse->viewData('folders')->pluck('name')->values()->all();
        $this->assertSame('Region not recorded', $regionFolders[0]);
        $this->assertContains('North Luzon', $regionFolders);

        // Status grouping
        $this->get(route('permits-licenses.documents.index', ['group' => 'status']))
            ->assertOk()
            ->assertSee('Active')
            ->assertSee('Closed');

        $this->get(route('permits-licenses.documents.index', ['group' => 'status', 'folder' => Site::DEALER_STATUS_ACTIVE]))
            ->assertOk()
            ->assertSee('North Dealer')
            ->assertDontSee('Unassigned Region Dealer');

        // Hub & Class grouping
        $this->get(route('permits-licenses.documents.index', ['group' => 'hub']))->assertOk();
        $this->get(route('permits-licenses.documents.index', ['group' => 'class']))->assertOk();

        // Dealer header
        $this->get(route('permits-licenses.documents.index', [$company, $siteA]))
            ->assertOk()
            ->assertSee('North Dealer')
            ->assertSee('SITE-A-001')
            ->assertSee('Owned')
            ->assertSee('Gateway Corp')
            ->assertSee('123 MacArthur Hwy');
    }

    public function test_year_folder_renders_three_permits_sections_filters_excludes_samples_and_paginates_10_per_page(): void
    {
        $this->withoutVite();
        $disk = Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $company = Company::create(['legal_name' => 'Metro Dealers Inc', 'legal_address' => 'Makati']);

        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-M-001',
            'operating_name' => 'Metro Makati',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'status' => 'active',
        ]);

        // NOA in 2025
        $disk->put("dnd-sites/{$site->id}/noa.pdf", 'noa');
        $noaFile = SiteFile::create([
            'site_id' => $site->id,
            'context' => 'noa_award_file_input',
            'original_file_name' => 'noa.pdf',
            'file_path' => "dnd-sites/{$site->id}/noa.pdf",
            'mime_type' => 'application/pdf',
            'file_size' => 3,
        ]);
        DealerApplication::create([
            'site_id' => $site->id,
            'reference_code' => 'APP-M-001',
            'noa_status' => 'signed_and_notarized',
            'noa_file_id' => $noaFile->id,
        ]);

        // Lease contract (DND SiteFile) in 2025 with expiry
        $disk->put("dnd-sites/{$site->id}/lease.pdf", 'lease');
        $leaseFile = SiteFile::create([
            'site_id' => $site->id,
            'context' => 'lease_contract_file_input',
            'original_file_name' => 'lease-contract.pdf',
            'file_path' => "dnd-sites/{$site->id}/lease.pdf",
            'mime_type' => 'application/pdf',
            'file_size' => 5,
        ]);
        $leaseFile->forceFill(['created_at' => CarbonImmutable::parse('2025-02-10 10:00:00', 'Asia/Manila')])->save();
        $lease = SiteLease::create([
            'site_id' => $site->id,
            'lease_contract_file_id' => $leaseFile->id,
            'lease_end_date' => '2030-12-31',
        ]);
        $site->update(['current_lease_id' => $lease->id]);

        // Building permit (DND SiteFile) in 2025 with expiry
        $disk->put("dnd-sites/{$site->id}/bp-dnd.pdf", 'bp');
        $bpFile = SiteFile::create([
            'site_id' => $site->id,
            'context' => 'pp_building_permit_file_input',
            'original_file_name' => 'dnd-building-permit.pdf',
            'file_path' => "dnd-sites/{$site->id}/bp-dnd.pdf",
            'mime_type' => 'application/pdf',
            'file_size' => 2,
        ]);
        $bpFile->forceFill(['created_at' => CarbonImmutable::parse('2025-03-01 10:00:00', 'Asia/Manila')])->save();
        SiteProjectPlan::create([
            'site_id' => $site->id,
            'building_permit_file_id' => $bpFile->id,
            'building_permit_date' => '2026-06-30',
        ]);

        // Current CorporateDocument (SHARED_TYPES) in 2025
        $disk->put('corporate/vat-2303.pdf', 'vat');
        $vatDoc = CorporateDocument::create([
            'company_id' => $company->id,
            'document_type' => CorporateDocument::TYPE_VAT_2303,
            'document_label' => 'VAT Registration (Form 2303)',
            'version_number' => 1,
            'file_path' => 'corporate/vat-2303.pdf',
            'original_file_name' => 'vat-2303.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 3,
            'file_sha256' => hash('sha256', 'vat'),
            'is_current' => true,
            'current_key' => $company->id.':vat_2303',
            'uploaded_by' => $permitsUser->id,
        ]);
        $vatDoc->forceFill(['created_at' => CarbonImmutable::parse('2025-04-01 09:00:00', 'Asia/Manila')])->save();

        // Business Permit Application in 2025 (permit + receipt + ctc)
        $disk->put("permits/{$site->id}/bp-2025.pdf", 'bp2025');
        $disk->put("permits/{$site->id}/or-2025.pdf", 'or2025');
        $disk->put("permits/{$site->id}/ctc-2025.pdf", 'ctc2025');
        BusinessPermitApplication::create([
            'site_id' => $site->id,
            'application_reference' => 'BP-2025-0001',
            'application_type' => BusinessPermitApplication::TYPE_NEW,
            'permit_year' => 2025,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'started_by' => $permitsUser->id,
            'started_at' => '2025-01-10',
            'confirmed_expiry_date' => '2025-12-31',
            'permit_file_path' => "permits/{$site->id}/bp-2025.pdf",
            'permit_original_file_name' => 'issued-bp-2025.pdf',
            'permit_file_sha256' => hash('sha256', 'bp2025'),
            'issued_recorded_at' => CarbonImmutable::parse('2025-05-01 10:00:00', 'Asia/Manila'),
            'receipt_file_path' => "permits/{$site->id}/or-2025.pdf",
            'receipt_original_file_name' => 'official-receipt-2025.pdf',
            'receipt_recorded_at' => CarbonImmutable::parse('2025-05-02 10:00:00', 'Asia/Manila'),
            'ctc_file_path' => "permits/{$site->id}/ctc-2025.pdf",
            'ctc_original_file_name' => 'ctc-2025.pdf',
            'ctc_recorded_at' => CarbonImmutable::parse('2025-05-03 10:00:00', 'Asia/Manila'),
        ]);

        // Historical SitePermit in 2024 vs Current SitePermit in 2025 (must keep own expiry)
        $disk->put("permits/{$site->id}/bfp-2024.pdf", 'bfp2024');
        $oldBfp = SitePermit::create([
            'site_id' => $site->id,
            'permit_type' => SitePermit::TYPE_BFP_FSIC,
            'version_number' => 1,
            'is_current' => false,
            'expiry_date' => '2024-12-31',
            'file_path' => "permits/{$site->id}/bfp-2024.pdf",
            'original_file_name' => 'bfp-2024.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 7,
            'file_sha256' => hash('sha256', 'bfp2024'),
            'uploaded_by' => $permitsUser->id,
        ]);
        $oldBfp->forceFill(['created_at' => CarbonImmutable::parse('2024-06-01 10:00:00', 'Asia/Manila')])->save();

        $disk->put("permits/{$site->id}/bfp-2025.pdf", 'bfp2025');
        $newBfp = SitePermit::create([
            'site_id' => $site->id,
            'permit_type' => SitePermit::TYPE_BFP_FSIC,
            'version_number' => 2,
            'is_current' => true,
            'expiry_date' => '2026-06-01',
            'file_path' => "permits/{$site->id}/bfp-2025.pdf",
            'original_file_name' => 'bfp-2025.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 7,
            'file_sha256' => hash('sha256', 'bfp2025'),
            'uploaded_by' => $permitsUser->id,
        ]);
        $newBfp->forceFill(['created_at' => CarbonImmutable::parse('2025-06-01 10:00:00', 'Asia/Manila')])->save();

        // Sample SHA permit must be excluded
        $disk->put("permits/{$site->id}/sample.pdf", 'sample');
        $samplePermit = SitePermit::create([
            'site_id' => $site->id,
            'permit_type' => SitePermit::TYPE_SANITARY_PERMIT,
            'version_number' => 1,
            'is_current' => true,
            'file_path' => "permits/{$site->id}/sample.pdf",
            'original_file_name' => 'sample-renewal.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 6,
            'file_sha256' => CompanyDocumentDirectory::RENEWAL_SAMPLE_SHA256,
            'uploaded_by' => $permitsUser->id,
        ]);
        $samplePermit->forceFill(['created_at' => CarbonImmutable::parse('2025-07-01 10:00:00', 'Asia/Manila')])->save();

        // Missing file on disk must be excluded
        $missingPermit = SitePermit::create([
            'site_id' => $site->id,
            'permit_type' => SitePermit::TYPE_DTI_PERMIT,
            'version_number' => 1,
            'is_current' => true,
            'file_path' => "permits/{$site->id}/missing.pdf",
            'original_file_name' => 'missing-dti.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 6,
            'file_sha256' => hash('sha256', 'missing'),
            'uploaded_by' => $permitsUser->id,
        ]);
        $missingPermit->forceFill(['created_at' => CarbonImmutable::parse('2025-07-01 10:00:00', 'Asia/Manila')])->save();

        // Extra 2025 permits to exceed 10 files per page (currently 7 in 2025 -> add 5 more = 12 total)
        foreach (range(1, 5) as $idx) {
            $path = "permits/{$site->id}/extra-{$idx}.pdf";
            $disk->put($path, "extra{$idx}");
            $p = SitePermit::create([
                'site_id' => $site->id,
                'permit_type' => SitePermit::TYPE_CGLI_INSURANCE,
                'version_number' => $idx,
                'is_current' => $idx === 5,
                'file_path' => $path,
                'original_file_name' => "cgli-extra-{$idx}.pdf",
                'mime_type' => 'application/pdf',
                'file_size' => 6,
                'file_sha256' => hash('sha256', "extra{$idx}"),
                'uploaded_by' => $permitsUser->id,
            ]);
            $p->forceFill(['created_at' => CarbonImmutable::parse("2025-08-0{$idx} 10:00:00", 'Asia/Manila')])->save();
        }

        $this->actingAs($permitsUser);

        // Year folders show 2024 and 2025
        $this->get(route('permits-licenses.documents.index', [$company, $site]))
            ->assertOk()
            ->assertSee('2024')
            ->assertSee('2025');

        // 2024 shows historical BFP with its own 2024-12-31 expiry
        $this->get(route('permits-licenses.documents.index', [$company, $site, '2024']))
            ->assertOk()
            ->assertSee('bfp-2024.pdf')
            ->assertDontSee('bfp-2025.pdf');

        // 2025 page 1 has 10 items, excludes sample and missing
        $page1 = $this->get(route('permits-licenses.documents.index', [$company, $site, '2025']))
            ->assertOk()
            ->assertSee('Requirements from DND')
            ->assertSee('Business Permit')
            ->assertSee('Other Permits')
            ->assertDontSee('sample-renewal.pdf')
            ->assertDontSee('missing-dti.pdf');
        $this->assertCount(10, $page1->viewData('files')->items());

        // 2025 page 2 has remaining 2 items
        $page2 = $this->get(route('permits-licenses.documents.index', [$company, $site, '2025', 'page' => 2]))
            ->assertOk();
        $this->assertCount(2, $page2->viewData('files')->items());

        // Section filter
        $this->get(route('permits-licenses.documents.index', [$company, $site, '2025', 'section' => 'business_permit']))
            ->assertOk()
            ->assertSee('issued-bp-2025.pdf')
            ->assertSee('official-receipt-2025.pdf')
            ->assertSee('ctc-2025.pdf')
            ->assertDontSee('lease-contract.pdf');
    }
}
