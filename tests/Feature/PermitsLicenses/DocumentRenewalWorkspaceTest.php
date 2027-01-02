<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\ArchivedDocument;
use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\DocumentStorageItem;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\User;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use Database\Seeders\SampleDocumentRenewalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentRenewalWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_dashboard_renewal_counts_match_status_filtered_renewal_list(): void
    {
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $site = Site::create(['reference_code' => 'STATUS-001', 'operating_name' => 'Status Dealer', 'region' => 'NCR']);
        foreach ([SitePermit::TYPE_BFP_FSIC => 10, SitePermit::TYPE_SANITARY_PERMIT => -1, SitePermit::TYPE_LEASE_CONTRACT => -1] as $type => $days) {
            $site->permits()->create([
                'permit_type' => $type,
                'permit_number' => $type,
                'expiry_date' => today('Asia/Manila')->addDays($days),
                'file_path' => 'test/document.pdf',
                'original_file_name' => 'document.pdf',
                'file_sha256' => hash('sha256', 'synthetic'),
            ]);
        }

        $this->get(route('permits-licenses.dashboard'))->assertOk()
            ->assertSee('Expiring')->assertDontSee('Expiring Soon')->assertSee('Expired')
            ->assertViewHas('metrics', fn ($metrics) => $metrics['expiring_total'] === 2 && $metrics['expired_total'] === 1);
        foreach (['expiring', 'expired'] as $status) {
            $this->get(route('permits-licenses.renewals.index', ['window' => $status]))->assertOk()
                ->assertViewHas('rows', fn ($rows) => $rows->count() === 1);
        }
    }

    public function test_operational_lists_paginate_without_losing_filters_totals_or_order(): void
    {
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $company = Company::create(['legal_name' => 'Pagination Company', 'legal_address' => 'Manila']);
        $today = today('Asia/Manila')->toImmutable();
        for ($i = 1; $i <= 27; $i++) {
            $site = Site::create([
                'reference_code' => sprintf('PAGES-%02d', $i),
                'operating_name' => sprintf('Paged Dealer %02d', $i),
                'company_id' => $company->id,
                'region' => 'NCR',
            ]);
            $site->permits()->create([
                'permit_type' => SitePermit::TYPE_BFP_FSIC,
                'permit_number' => sprintf('FSIC-%02d', $i),
                'expiry_date' => $today->subDays(28 - $i)->toDateString(),
                'file_path' => "test/bfp-{$i}.pdf",
                'original_file_name' => 'bfp.pdf',
                'file_sha256' => hash('sha256', 'synthetic'),
            ]);
        }

        $directory = route('permits-licenses.dealer-compliance.index', ['queue' => 'expired', 'page' => 2]);
        $this->get($directory)->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->count() === 10)
            ->assertViewHas('total', 27)
            ->assertSee('queue=expired');

        $renewals = route('permits-licenses.renewals.index', ['permit_type' => SitePermit::TYPE_BFP_FSIC, 'page' => 99]);
        $this->get($renewals)->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('permit_number')->values()->all() === ['FSIC-21', 'FSIC-22', 'FSIC-23', 'FSIC-24', 'FSIC-25', 'FSIC-26', 'FSIC-27'])
            ->assertSee('permit_type=bfp_fsic');

        foreach (['dealer_status', 'dealer', 'received', 'sent', 'updated', 'progress'] as $column) {
            $this->get(route('permits-licenses.dealer-compliance.index', ['queue' => 'expired', 'sort_by' => $column, 'sort' => 'asc']))
                ->assertOk()->assertSee('aria-sort="ascending"', false)
                ->assertViewHas('pagination', fn ($page) => str_contains($page->nextPageUrl(), 'sort_by='.$column));
        }
        foreach (['dealer', 'document', 'status', 'timing', 'expiry'] as $column) {
            $this->get(route('permits-licenses.renewals.index', ['permit_type' => SitePermit::TYPE_BFP_FSIC, 'sort_by' => $column, 'sort' => 'desc']))
                ->assertOk()->assertSee('aria-sort="descending"', false)
                ->assertViewHas('pagination', fn ($page) => str_contains($page->nextPageUrl(), 'sort_by='.$column));
        }
        $this->get(route('permits-licenses.renewals.index', ['sort_by' => 'expiry', 'sort' => 'desc']))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->first()['permit_number'] === 'FSIC-27');

        $dashboard = route('permits-licenses.dashboard', ['activity' => 'renewals', 'region' => 'NCR', 'company' => $company->id, 'updated' => 'today', 'page' => 2]);
        $this->get($dashboard)->assertOk()
            ->assertSee('BFP Certificate')
            ->assertDontSee('BFP Fire Safety Inspection Certificate')
            ->assertViewHas('activity', fn ($activity) => $activity['rows']->count() === 5
                && $activity['counts'] === ['all' => 54, 'permits' => 27, 'renewals' => 27])
            ->assertSee('region=NCR')
            ->assertSee('company='.$company->id)
            ->assertSee('updated=today')
            ->assertSee('#recent-activity');
    }

    public function test_dashboard_activity_filters_company_and_local_updated_date_and_preserves_filters(): void
    {
        $this->freezeTime();
        $this->seed(SampleDocumentRenewalSeeder::class);
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $site = Site::where('reference_code', 'TEST-2026-001')->firstOrFail();
        $company = $site->company;
        $date = now('Asia/Manila')->toDateString();

        $response = $this->get(route('permits-licenses.dashboard', [
            'company' => $company->id, 'updated' => 'custom', 'updated_from' => $date, 'updated_to' => $date, 'search' => $site->reference_code, 'region' => $site->region,
        ]));
        $response->assertOk()->assertViewHas('activity', fn ($activity) => $activity['rows']->isNotEmpty()
            && $activity['rows']->every(fn ($row) => $row['company_id'] === $company->id
                && $row['updated']->copy()->timezone('Asia/Manila')->toDateString() === $date));
        $response->assertSee('company='.$company->id)->assertSee('updated_from='.$date)
            ->assertSee('aria-label="Company"', false)->assertSee('aria-label="Last updated"', false);

        $otherCompany = Company::create(['legal_name' => 'No matching company', 'legal_address' => 'Manila']);
        $this->get(route('permits-licenses.dashboard', ['company' => $otherCompany->id, 'search' => $site->reference_code]))
            ->assertOk()->assertViewHas('activity', fn ($activity) => $activity['rows']->isEmpty());

        $this->get(route('permits-licenses.dashboard', ['company' => $company->id, 'updated' => 'custom', 'updated_from' => '2000-01-01', 'updated_to' => '2000-01-01']))
            ->assertOk()->assertViewHas('activity', fn ($activity) => $activity['rows']->isEmpty());
    }

    public function test_dashboard_filters_activity_and_shows_permit_groups_and_renewal_stages(): void
    {
        $this->freezeTime();
        $this->seed(SampleDocumentRenewalSeeder::class);
        $site = Site::where('reference_code', 'TEST-2026-001')->firstOrFail();
        $officer = User::factory()->permitsLicenses()->create();
        $this->actingAs($officer);

        $this->get(route('dashboard', ['activity' => 'permits', 'search' => $site->reference_code, 'region' => $site->region]))
            ->assertOk()->assertSee('Recent Activity')
            ->assertSeeInOrder(['Requirements from DND', 'Business Permits', 'BFP Certificate', 'BIR Permit', 'Other Permits'])
            ->assertViewHas('activity', fn ($activity) => $activity['rows']->count() === 1
                && $activity['rows']->first()['type'] === 'permits');

        $renewalsUrl = route('permits-licenses.dashboard', [
            'activity' => 'renewals',
            'search' => 'Business Permit',
            'region' => $site->region,
        ]);
        $this->get($renewalsUrl)->assertOk()->assertViewHas('activity', fn ($activity) => $activity['rows']->count() === 1
            && $activity['rows']->first()['progress']['Not Started'] === 'Current');

        $application = $site->businessPermitApplications()->create([
            'application_reference' => 'BP-DASHBOARD-RENEWAL',
            'application_type' => BusinessPermitApplication::TYPE_RENEWAL,
            'permit_year' => now()->year + 1,
            'status' => BusinessPermitApplication::STATUS_PREPARING,
        ]);
        $this->get($renewalsUrl)->assertOk()->assertViewHas('activity', fn ($activity) => $activity['rows']->count() === 1
            && $activity['rows']->first()['progress']['In Progress'] === 'Current')
            ->assertSee(route('permits-licenses.renewals.document.show', [$site, 'business_permit']));

        $application->update([
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'confirmed_expiry_date' => now()->addYear()->toDateString(),
        ]);
        $this->get($renewalsUrl)->assertOk()->assertViewHas('activity', fn ($activity) => $activity['rows']->count() === 1
            && $activity['rows']->first()['progress']['Completed'] === 'Completed');
    }

    public function test_historical_sample_sites_leave_the_workspace_until_adopted_or_updated(): void
    {
        Storage::fake('local');
        $this->seed(SampleDocumentRenewalSeeder::class);
        $sites = Site::orderBy('id')->get();
        foreach ($sites as $site) {
            $site->update(['reference_code' => str_replace('TEST-', 'DEALER-', $site->reference_code)]);
        }
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $directory = route('permits-licenses.dealer-compliance.index');
        $this->get($directory)->assertRedirect(route('permits-licenses.dashboard'));
        $this->get(route('permits-licenses.renewals.index'))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->isEmpty());
        $this->get(route('permits-licenses.sites.show', $sites[0]))->assertNotFound();
        $sites[0]->permits()->first()->update(['file_sha256' => hash('sha256', 'real upload')]);
        DealerApplication::create(['reference_code' => 'DND-TEST', 'site_id' => $sites[1]->id]);
        $this->assertSame(2, Site::count());
        $this->get($directory)->assertOk()->assertViewHas('rows', fn ($rows) => $rows->count() === 2);
    }

    public function test_renewals_index_and_expired_business_permit_show_render_renew_panel_without_address_field(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $this->seed(SampleDocumentRenewalSeeder::class);

        $fairviewSite = Site::query()->where('reference_code', 'TEST-2026-001')->firstOrFail();
        $renewalUrl = route('permits-licenses.renewals.document.show', [
            'site' => $fairviewSite,
            'documentType' => 'business_permit',
        ]);

        // Live Permits Directory queue shows real database items ordered by urgency
        $this->actingAs($user)
            ->get(route('permits-licenses.renewals.index'))
            ->assertOk()
            ->assertSee('Permits Directory')
            ->assertSeeInOrder(['>Dealer &amp; Company</span>', '>Document</span>', '>Expiry Date</span>', '>Remaining Validity</span>', '>Status</span>'], false)
            ->assertSee('data-label="Remaining Validity"', false)
            ->assertDontSee('>Action</th>', false)
            ->assertDontSee('data-label="Action"', false)
            ->assertSee('5 days overdue')
            ->assertDontSee('Documents Needing Renewal')
            ->assertDontSee('Click any document below to view its current file and submit a renewal.')
            ->assertDontSee('ui-panel-header', false)
            ->assertSeeInOrder(['>Dealer &amp; Company</span>', 'data-label="Dealer &amp; Company"', 'Gateway Fairview Motors (Quezon City)', 'Gateway Fairview Motors Corp.'], false)
            ->assertSee('Gateway Cebu North')
            ->assertSee('data-row-href="'.e($renewalUrl).'"', false)
            ->assertSeeInOrder(['data-label="Document"', 'href="'.e($renewalUrl).'"', 'no-underline', 'Business Permit</a>'], false)
            ->assertDontSee("Mayor's / Business Permit", false)
            ->assertViewHas('permitTypeOptions', fn (array $options) => ($options['business_permit'] ?? null) === 'Business Permit')
            ->assertSee('BP-2025-04821')
            ->assertSee('SP-2025-01904');

        $this->get(route('permits-licenses.renewals.index', ['dealer' => $fairviewSite->id]))
            ->assertOk()
            ->assertSee('id="dr-filter-dealer"', false)
            ->assertSee('id="dr-filter-document-request"', false)
            ->assertSee('BP-2025-04821')
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site_id')->unique()->values()->all() === [$fairviewSite->id]);
        $openRequestsUrl = route('permits-licenses.renewals.index', ['document_request' => 'sent']);
        $this->get($openRequestsUrl)->assertOk()->assertViewHas('rows', fn ($rows) => $rows->isEmpty());
        $fairviewSite->update(['origin_type' => Site::ORIGIN_DND_PROPOSAL]);
        $this->get($openRequestsUrl)->assertOk()->assertSee('BP-2025-04821')
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site_id')->unique()->values()->all() === [$fairviewSite->id]);
        $fairviewSite->update(['origin_type' => Site::ORIGIN_EXISTING_OPERATING]);

        // Expired Business Permit page uses existing alert banner, compact Prerequisites list inside Current Document, and Renew Document form panel
        $this->actingAs($user)
            ->get($renewalUrl)
            ->assertOk()
            ->assertDontSee('dr-status-toast', false)
            ->assertSee('<title>Renew Business Permit', false)
            ->assertDontSee('Back to Renewals')
            ->assertSeeInOrder([
                '<span class="gateway-topbar-title">Permits Directory</span>',
                '<header class="dr-overview pl-dealer-overview">',
                '<h1>Gateway Fairview Motors (Quezon City)</h1>',
                'TEST-2026-001',
                '1S Dealership',
                'NCR District 2',
                '<p class="dr-company-name">Gateway Fairview Motors Corp.</p>',
                'Neopolitan Business Center Blk 4 Lot 4, Regalado Avenue, Lagro, Novaliches, Quezon City',
            ], false)
            ->assertDontSee('Lease Reference Address')
            ->assertDontSee('Quezon City, NCR District 2')
            ->assertSee('Remaining Validity')
            ->assertSee('Secretarys_Certificate_Gateway_Fairview.pdf')
            ->assertSee('View File')
            ->assertSee('Download')
            ->assertSeeInOrder([
                'Current Business Permit',
                'Remaining Validity',
                '5 days overdue',
                'Expiry Date',
                'Prerequisites',
                'Sanitary Permit',
                'Renew Business Permit',
                'New Permit / Document Number',
                'New Expiry Date',
                'Upload New File',
            ])
            ->assertSee('aria-labelledby="dr-prereq-heading"', false)
            ->assertSee('aria-describedby="dr-permit-file-hint"', false)
            ->assertSee('BP-2025-04821')
            ->assertSee('Open Sanitary Permit')
            ->assertSee('Renew or upload Sanitary Permit first before renewing the Business Permit.')
            ->assertDontSee('Address Printed on the Document')
            ->assertDontSee('name="printed_address"', false);
    }

    public function test_expiring_soon_document_page_renders_amber_banner_and_inline_renew_form(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $this->seed(SampleDocumentRenewalSeeder::class);

        $cebuSite = Site::query()->where('reference_code', 'TEST-2026-002')->firstOrFail();

        $this->actingAs($user)
            ->get(route('permits-licenses.renewals.document.show', [
                'site' => $cebuSite,
                'documentType' => SitePermit::TYPE_SANITARY_PERMIT,
            ]))
            ->assertOk()
            ->assertDontSee('dr-status-toast', false)
            ->assertSee('<title>Renew Sanitary Permit', false)
            ->assertSeeInOrder([
                '<header class="dr-overview pl-dealer-overview">',
                '<h1>Gateway Cebu North</h1>',
                'TEST-2026-002',
                '1S Dealership',
                'Visayas',
                '<p class="dr-company-name">Gateway Fairview Motors Corp.</p>',
                'North Reclamation Area, Subangdaku, Mandaue City, Cebu',
            ], false)
            ->assertDontSee('Lease Reference Address')
            ->assertDontSee('Cebu City, Visayas')
            ->assertSee('Remaining Validity')
            ->assertSee('Secretarys_Certificate_Sanitary_Cebu_North.pdf')
            ->assertSee('SP-2025-01904')
            ->assertDontSee('Prerequisites')
            ->assertSeeInOrder([
                'Current Sanitary Permit',
                'Remaining Validity',
                'Expiry Date',
                'Secretarys_Certificate_Sanitary_Cebu_North.pdf',
                'Renew Sanitary Permit',
            ])
            ->assertSee('value="SP-2025-01904"', false)
            ->assertDontSee('Address Printed on the Document')
            ->assertDontSee('name="printed_address"', false);
    }

    public function test_renewal_keeps_the_current_number_when_no_replacement_is_entered(): void
    {
        $this->seed(SampleDocumentRenewalSeeder::class);
        $site = Site::where('reference_code', 'TEST-2026-001')->firstOrFail();
        $type = SitePermit::TYPE_BFP_FSIC;
        $original = $site->currentPermit($type);
        $this->actingAs(User::factory()->permitsLicenses()->create())
            ->post(route('permits-licenses.renewals.document.store', [$site, $type]), [
                'current_permit_id' => $original->id,
                'expiry_date' => today('Asia/Manila')->addYears(2)->toDateString(),
                'permit_file' => UploadedFile::fake()->createWithContent('renewed.pdf', "%PDF-1.4\nRenewed\n%%EOF"),
            ])->assertSessionHasNoErrors();
        $this->assertSame($original->permit_number, $site->currentPermit($type)->permit_number);
        $this->get(route('permits-licenses.renewals.document.show', [$site, $type]))->assertOk()
            ->assertSeeInOrder(['Current BFP Certificate', 'Document History', 'Filename', 'Status', 'Validity End Date', $original->original_file_name, 'Renew BFP Certificate'])
            ->assertSee(route('permits-licenses.sites.permits.download', [$site, $original]), false);
    }

    public function test_inline_view_and_attachment_download_stream_real_attached_pdf_file(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $this->seed(SampleDocumentRenewalSeeder::class);

        $fairviewSite = Site::query()->where('reference_code', 'TEST-2026-001')->firstOrFail();

        $inlineResponse = $this->actingAs($user)
            ->get(route('permits-licenses.renewals.document.file', [
                'site' => $fairviewSite,
                'documentType' => 'business_permit',
                'disposition' => 'inline',
            ]));

        $inlineResponse->assertOk();
        $inlineResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', (string) $inlineResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('application/pdf', (string) $inlineResponse->headers->get('Content-Type'));

        $downloadResponse = $this->actingAs($user)
            ->get(route('permits-licenses.renewals.document.file', [
                'site' => $fairviewSite,
                'documentType' => 'business_permit',
                'disposition' => 'attachment',
            ]));

        $downloadResponse->assertOk();
        $downloadResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', (string) $downloadResponse->headers->get('Content-Disposition'));
    }

    public function test_renewing_expired_prerequisite_unlocks_and_completes_business_permit_renewal_without_address_input(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $this->seed(SampleDocumentRenewalSeeder::class);

        $fairviewSite = Site::query()->where('reference_code', 'TEST-2026-001')->firstOrFail();
        $samplePdfPath = database_path('seeders/samples/secretarys-certificate-sample.pdf');
        $sampleBytes = (string) file_get_contents($samplePdfPath);

        // 1. Server-side gate blocks Business Permit renewal while Sanitary Permit is expired
        $blockedResponse = $this->actingAs($user)
            ->post(route('permits-licenses.renewals.document.store', [
                'site' => $fairviewSite,
                'documentType' => 'business_permit',
            ]), [
                'permit_number' => 'BP-2027-09001',
                'expiry_date' => now()->addYear()->toDateString(),
                'expiry_override_confirmed' => '1',
                'permit_file' => UploadedFile::fake()->createWithContent('bp-2027.pdf', $sampleBytes),
            ]);

        $blockedResponse->assertRedirect(route('permits-licenses.renewals.document.show', [
            'site' => $fairviewSite,
            'documentType' => 'business_permit',
        ]));
        $blockedResponse->assertSessionHasErrors('prerequisites', null, 'renewalUpload');

        $sanitaryResponse = $this->actingAs($user)
            ->post(route('permits-licenses.renewals.document.store', [
                'site' => $fairviewSite,
                'documentType' => SitePermit::TYPE_SANITARY_PERMIT,
            ]), [
                'permit_number' => 'SP-2027-05501',
                'current_permit_id' => $fairviewSite->currentPermit(SitePermit::TYPE_SANITARY_PERMIT)->id,
                'expiry_date' => now()->addYear()->toDateString(),
                'permit_file' => UploadedFile::fake()->createWithContent('sanitary-2027.pdf', $sampleBytes),
            ]);

        $sanitaryResponse->assertRedirect(route('permits-licenses.renewals.document.show', [
            'site' => $fairviewSite,
            'documentType' => SitePermit::TYPE_SANITARY_PERMIT,
        ]));
        $sanitaryResponse->assertSessionHas('success');

        $newSanitary = SitePermit::query()
            ->where('site_id', $fairviewSite->id)
            ->where('permit_type', SitePermit::TYPE_SANITARY_PERMIT)
            ->where('is_current', true)
            ->firstOrFail();

        $this->assertSame(2, $newSanitary->version_number);
        $this->assertSame('SP-2027-05501', $newSanitary->permit_number);
        $this->assertNull($newSanitary->printed_address);
        $this->assertNull($newSanitary->compared_reference_address);
        $this->assertSame(SitePermit::ADDRESS_NOT_APPLICABLE, $newSanitary->address_check_status);
        Storage::disk('local')->assertExists($newSanitary->file_path);

        $this->get(route('dashboard', ['activity' => 'renewals', 'search' => $newSanitary->permit_number]))
            ->assertOk()->assertViewHas('activity', fn ($activity) => $activity['rows']->count() === 1
                && $activity['rows']->first()['progress']['Completed'] === 'Completed');

        $oldSanitary = SitePermit::query()
            ->where('site_id', $fairviewSite->id)
            ->where('permit_type', SitePermit::TYPE_SANITARY_PERMIT)
            ->where('version_number', 1)
            ->firstOrFail();

        $this->assertFalse($oldSanitary->is_current);
        $this->assertSame($newSanitary->id, $oldSanitary->superseded_by_id);
        $this->assertSame($fairviewSite->lease_reference_address, $oldSanitary->printed_address);

        $expiry = now()->addYear()->toDateString();
        $bpResponse = $this->actingAs($user)
            ->post(route('permits-licenses.renewals.document.store', [
                'site' => $fairviewSite,
                'documentType' => 'business_permit',
            ]), [
                'permit_number' => 'BP-2027-09001',
                'expiry_date' => $expiry,
                'expiry_override_confirmed' => '1',
                'permit_file' => UploadedFile::fake()->createWithContent('bp-2027.pdf', $sampleBytes),
            ]);

        $bpResponse->assertRedirect(route('permits-licenses.renewals.document.show', [
            'site' => $fairviewSite,
            'documentType' => 'business_permit',
        ]));
        $bpResponse->assertSessionHas('success');

        $renewedBp = BusinessPermitApplication::query()
            ->where('site_id', $fairviewSite->id)
            ->where('issued_permit_number', 'BP-2027-09001')
            ->firstOrFail();

        $this->assertSame(BusinessPermitApplication::STATUS_ISSUED, $renewedBp->status);
        $this->assertNull($renewedBp->printed_address);
        $this->assertNull($renewedBp->compared_reference_address);
        $this->assertSame(SitePermit::ADDRESS_NOT_APPLICABLE, $renewedBp->address_check_status);
        $this->assertTrue($renewedBp->expiry_override_confirmed);
        $this->assertFalse($renewedBp->hasReceipt());
        $this->assertFalse($renewedBp->hasCtc());
        $this->assertSame(1, $renewedBp->submissions()->count());
        Storage::disk('local')->assertExists($renewedBp->permit_file_path);

        $this->post(route('permits-licenses.renewals.document.store', [$fairviewSite, 'business_permit']), [
            'permit_number' => $renewedBp->issued_permit_number,
            'expiry_date' => $expiry,
            'expiry_override_confirmed' => '1',
            'permit_file' => UploadedFile::fake()->createWithContent('retry.pdf', $sampleBytes),
        ])->assertSessionHasErrors('permit_year', null, 'renewalUpload');
        $this->assertSame(1, $fairviewSite->businessPermitApplications()->where('permit_year', $renewedBp->permit_year)->count());

        // Viewing the Business Permit page now shows Active and the new file
        $this->actingAs($user)
            ->get(route('permits-licenses.renewals.document.show', [
                'site' => $fairviewSite,
                'documentType' => 'business_permit',
            ]))
            ->assertOk()
            ->assertSee('Remaining Validity')
            ->assertSee('BP-2027-09001')
            ->assertSee('bp-2027.pdf');
    }

    public function test_pco_renewal_does_not_require_site_coverage_confirmation(): void
    {
        Storage::fake('local');
        $this->seed(SampleDocumentRenewalSeeder::class);
        $site = Site::where('reference_code', 'TEST-2026-001')->firstOrFail();
        $type = SitePermit::TYPE_PCO_DENR_ACCREDITATION;
        $officer = User::factory()->permitsLicenses()->create();
        $this->actingAs($officer)->get(route('permits-licenses.renewals.document.show', [$site, $type]))
            ->assertOk()->assertDontSee('name="pco_covered_site_confirmed"', false);
        $this->post(route('permits-licenses.renewals.document.store', [$site, $type]), [
            'current_permit_id' => $site->currentPermit($type)?->id ?? 0,
            'permit_number' => 'PCO-RENEWED',
            'pco_name' => 'PCO Officer',
            'expiry_date' => today('Asia/Manila')->addYear()->toDateString(),
            'permit_file' => UploadedFile::fake()->createWithContent('pco.pdf', "%PDF-1.4\nPCO\n%%EOF"),
        ])->assertSessionHasNoErrors();
        $this->assertSame('PCO-RENEWED', $site->currentPermit($type)->permit_number);
    }

    public function test_stale_site_permit_renewal_preserves_the_newer_version(): void
    {
        $this->seed(SampleDocumentRenewalSeeder::class);
        $site = Site::where('reference_code', 'TEST-2026-001')->firstOrFail();
        $type = SitePermit::TYPE_BFP_FSIC;
        $original = $site->currentPermit($type);
        $first = User::factory()->permitsLicenses()->create();
        $second = User::factory()->permitsLicenses()->create();
        $form = route('permits-licenses.renewals.document.show', [$site, $type]);
        $store = route('permits-licenses.renewals.document.store', [$site, $type]);
        foreach ([$first, $second] as $officer) {
            $this->actingAs($officer)->get($form)->assertOk()
                ->assertSee('name="current_permit_id" value="'.$original->id.'"', false);
        }

        $upload = fn (string $number) => [
            'current_permit_id' => $original->id,
            'permit_number' => $number,
            'expiry_date' => today('Asia/Manila')->addYear()->toDateString(),
            'permit_file' => UploadedFile::fake()->createWithContent("{$number}.pdf", "%PDF-1.4\n{$number}\n%%EOF"),
        ];
        $this->actingAs($first)->post($store, $upload('FSIC-FIRST'))->assertSessionHasNoErrors();
        $saved = $site->currentPermit($type);
        $this->assertSame('FSIC-FIRST', $saved->permit_number);
        $this->actingAs($second)->from($form)->post($store, $upload('FSIC-STALE'))
            ->assertRedirect($form)->assertSessionHasErrors('current_permit_id', null, 'renewalUpload');
        $this->assertTrue($saved->is($site->currentPermit($type)));
        $this->assertDatabaseMissing('site_permits', ['site_id' => $site->id, 'permit_number' => 'FSIC-STALE']);
    }

    public function test_renewal_cannot_replace_a_valid_permit_with_expired_evidence(): void
    {
        $officer = User::factory()->permitsLicenses()->create();
        $this->seed(SampleDocumentRenewalSeeder::class);
        $site = Site::query()->where('reference_code', 'TEST-2026-001')->firstOrFail();
        $current = $site->currentPermits()->where('permit_type', SitePermit::TYPE_BFP_FSIC)->sole();
        $today = today('Asia/Manila');
        $current->update(['expiry_date' => $today->copy()->addMonth()]);
        $url = route('permits-licenses.renewals.document.store', [$site, SitePermit::TYPE_BFP_FSIC]);
        $data = [
            'current_permit_id' => $current->id,
            'permit_number' => 'FSIC-EXPIRED',
            'expiry_date' => $today->copy()->subDay()->toDateString(),
            'permit_file' => UploadedFile::fake()->createWithContent('fsic.pdf', "%PDF-1.4\nFSIC\n%%EOF"),
        ];

        $this->actingAs($officer)->post($url, $data)
            ->assertSessionHasErrors('expiry_date', null, 'renewalUpload');
        $this->post($url, [...$data, 'issued_date' => $today->copy()->subYear()->toDateString()])
            ->assertSessionHasErrors('expiry_date', null, 'renewalUpload');

        $this->assertTrue($current->fresh()->is_current);
        $this->assertDatabaseMissing('site_permits', ['site_id' => $site->id, 'permit_number' => 'FSIC-EXPIRED']);
    }

    public function test_unconfirmed_dnd_dealer_cannot_access_or_save_renewals_directly(): void
    {
        $this->seed(SampleDocumentRenewalSeeder::class);
        $site = Site::where('reference_code', 'TEST-2026-001')->firstOrFail();
        $site->update(['origin_type' => Site::ORIGIN_DND_PROPOSAL]);
        DealerApplication::create([
            'reference_code' => 'DD-RENEWAL-GATE',
            'site_id' => $site->id,
            'noa_status' => 'pending',
        ]);
        $type = SitePermit::TYPE_BFP_FSIC;
        $current = $site->currentPermit($type);
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $this->get(route('permits-licenses.renewals.document.show', [$site, $type]))->assertNotFound();
        $this->get(route('permits-licenses.renewals.document.file', [$site, $type]))->assertNotFound();
        $this->post(route('permits-licenses.renewals.document.store', [$site, $type]), [
            'current_permit_id' => $current->id,
            'permit_number' => 'GATE-BYPASS',
            'expiry_date' => today('Asia/Manila')->addYear()->toDateString(),
            'permit_file' => UploadedFile::fake()->createWithContent('permit.pdf', "%PDF-1.4\nPermit\n%%EOF"),
        ])->assertNotFound();
        $this->assertDatabaseMissing('site_permits', ['permit_number' => 'GATE-BYPASS']);
    }

    public function test_business_permit_renewal_rejects_expired_evidence_even_with_an_earlier_issue_date(): void
    {
        $this->seed(SampleDocumentRenewalSeeder::class);
        $site = Site::where('reference_code', 'TEST-2026-001')->firstOrFail();
        $today = today('Asia/Manila');
        $this->actingAs(User::factory()->permitsLicenses()->create())
            ->post(route('permits-licenses.renewals.document.store', [$site, 'business_permit']), [
                'permit_number' => 'BP-EXPIRED-RENEWAL',
                'issued_date' => $today->copy()->subYears(2)->toDateString(),
                'expiry_date' => $today->copy()->subDay()->toDateString(),
                'expiry_override_confirmed' => '1',
                'permit_file' => UploadedFile::fake()->createWithContent('permit.pdf', "%PDF-1.4\nPermit\n%%EOF"),
            ])->assertSessionHasErrors('expiry_date', null, 'renewalUpload');
        $this->assertDatabaseMissing('business_permit_applications', ['issued_permit_number' => 'BP-EXPIRED-RENEWAL']);
    }

    public function test_renewal_rechecks_prerequisites_after_acquiring_the_site_lock(): void
    {
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $this->seed(SampleDocumentRenewalSeeder::class);
        $site = Site::where('reference_code', 'TEST-2026-002')->firstOrFail();

        // First retrieval binds the route. A competing edit lands before the locked read.
        $reads = 0;
        Site::retrieved(function (Site $bound) use ($site, &$reads): void {
            if ($site->is($bound) && ++$reads === 2) {
                $bound->currentPermits()->where('permit_type', SitePermit::TYPE_SANITARY_PERMIT)
                    ->update(['expiry_date' => now()->subDay()->toDateString()]);
            }
        });
        $year = now()->year + 1;
        $this->post(route('permits-licenses.renewals.document.store', [$site, 'business_permit']), [
            'permit_number' => 'BP-LOCK-CHECK',
            'expiry_date' => "{$year}-12-31",
            'printed_address' => $site->lease_reference_address,
            'permit_file' => UploadedFile::fake()->create('permit.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('prerequisites', null, 'renewalUpload');
        $this->assertDatabaseMissing('business_permit_applications', ['issued_permit_number' => 'BP-LOCK-CHECK']);
    }

    public function test_dti_renewals_preserve_or_update_rating_and_control_bond_renewals(): void
    {
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $this->seed(SampleDocumentRenewalSeeder::class);
        $site = Site::where('reference_code', 'TEST-2026-002')->firstOrFail();
        $site->update(['has_workshop' => true]);
        $renew = fn (string $type, array $fields = []) => $this->post(
            route('permits-licenses.renewals.document.store', [$site, $type]),
            $fields + [
                'permit_number' => 'RENEW-123',
                'current_permit_id' => $site->currentPermit($type)?->id ?? 0,
                'expiry_date' => now()->addYear()->toDateString(),
                'printed_address' => $site->lease_reference_address,
                'permit_file' => UploadedFile::fake()->create('permit.pdf', 10, 'application/pdf'),
            ]
        );
        $dti = SitePermit::TYPE_DTI_PERMIT;
        $bond = SitePermit::TYPE_PERFORMANCE_BOND;
        $renew($dti, ['dti_star_rating' => 5])->assertSessionHas('success');
        $this->assertSame(SitePermit::ADDRESS_MATCHED, $site->currentPermit($dti)->address_check_status);
        $this->get(route('permits-licenses.renewals.document.show', [$site, $dti]))
            ->assertSee('name="dti_star_rating"', false)
            ->assertSee('pl-dti-stars', false);
        $renew($dti)->assertSessionHas('success');
        $this->assertSame(5, $site->currentPermit($dti)->dti_star_rating);
        $renew($bond)->assertSessionHas('success');
        $originalBond = $site->currentPermit($bond);
        $renew($dti, ['dti_star_rating' => 4])->assertSessionHas('success');
        $this->get(route('permits-licenses.renewals.document.show', [$site, $bond]))
            ->assertOk()->assertViewHas('renewal', fn ($page) => ! $page['can_renew']);
        $renew($bond)->assertSessionHasErrors('permit_type', null, 'renewalUpload');
        $this->assertTrue($originalBond->is($site->currentPermit($bond)));
    }

    public function test_nonexpiring_bir_registration_uses_the_dedicated_site_workflow(): void
    {
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $this->seed(SampleDocumentRenewalSeeder::class);
        $site = Site::where('reference_code', 'TEST-2026-002')->firstOrFail();
        $this->post(route('permits-licenses.sites.permits.store', $site), [
            'permit_type' => SitePermit::TYPE_BIR_REGISTRATION_OCN,
            'bir_ocn' => 'OCN-001',
            'current_permit_id' => 0,
            'bir_tin' => 'TIN-123',
            'printed_address' => $site->lease_reference_address,
            'permit_file' => UploadedFile::fake()->create('registration.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $original = $site->currentPermit(SitePermit::TYPE_BIR_REGISTRATION_OCN);
        $this->assertSame('OCN-001', $original->bir_ocn);
        $params = [$site, SitePermit::TYPE_BIR_REGISTRATION_OCN];
        $this->get(route('permits-licenses.renewals.document.show', $params))->assertNotFound();
        $this->post(route('permits-licenses.renewals.document.store', $params), [
            'permit_number' => 'BIR-123',
            'printed_address' => $site->lease_reference_address,
            'permit_file' => UploadedFile::fake()->create('bir.pdf', 10, 'application/pdf'),
        ])->assertNotFound();
        $this->assertDatabaseMissing('site_permits', ['site_id' => $site->id, 'permit_number' => 'BIR-123']);
        $this->assertTrue($original->fresh()->is_current);
        $this->assertSame('TIN-123', $original->fresh()->bir_tin);

        // Records saved by the old renewal form may lack one or both identifiers.
        $original->update(['bir_tin' => null]);
        $evaluation = app(GreenPrerequisiteEvaluator::class)->evaluate($site->fresh());
        $this->assertSame('incomplete', $evaluation['site_bir']['status']);
    }

    public function test_role_and_feature_gate_and_validation_are_enforced_server_side(): void
    {
        $this->seed(SampleDocumentRenewalSeeder::class);
        $cebuSite = Site::query()->where('reference_code', 'TEST-2026-002')->firstOrFail();

        // DND user is forbidden
        $dndUser = User::factory()->dnd()->create();
        $this->actingAs($dndUser)
            ->get(route('permits-licenses.renewals.document.show', [
                'site' => $cebuSite,
                'documentType' => SitePermit::TYPE_SANITARY_PERMIT,
            ]))
            ->assertForbidden();

        // Unknown document type returns 404
        $permitsUser = User::factory()->permitsLicenses()->create();
        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.renewals.document.show', [
                'site' => $cebuSite,
                'documentType' => 'unknown_doc_type',
            ]))
            ->assertNotFound();

        // Missing required fields or invalid extension fails validation in renewalUpload bag
        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.renewals.document.store', [
                'site' => $cebuSite,
                'documentType' => SitePermit::TYPE_SANITARY_PERMIT,
            ]), [
                'permit_number' => '',
                'expiry_date' => '',
                'permit_file' => UploadedFile::fake()->create('script.exe', 10),
            ])
            ->assertSessionHasErrors(['expiry_date', 'permit_file'], null, 'renewalUpload')
            ->assertSessionDoesntHaveErrors('printed_address', null, 'renewalUpload');

        // Feature gate disabled returns 404
        config(['compliance.features.permits_licenses' => false]);
        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.renewals.document.show', [
                'site' => $cebuSite,
                'documentType' => SitePermit::TYPE_SANITARY_PERMIT,
            ]))
            ->assertNotFound();
    }

    public function test_directory_includes_building_inspection_with_expiry_and_show_includes_archived_history(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $site = Site::create(['reference_code' => 'DIR-001', 'operating_name' => 'Directory Dealer', 'region' => 'NCR']);

        $site->permits()->create([
            'permit_type' => SitePermit::TYPE_BUILDING_INSPECTION,
            'permit_number' => 'BIC-WITH-EXPIRY',
            'expiry_date' => today('Asia/Manila')->addYear(),
            'file_path' => 'test/bic.pdf',
            'original_file_name' => 'bic.pdf',
            'file_sha256' => hash('sha256', 'bic'),
        ]);

        $siteNoExpiry = Site::create(['reference_code' => 'DIR-002', 'operating_name' => 'No Expiry Dealer', 'region' => 'NCR']);
        $siteNoExpiry->permits()->create([
            'permit_type' => SitePermit::TYPE_BUILDING_INSPECTION,
            'permit_number' => 'BIC-NO-EXPIRY',
            'expiry_date' => null,
            'file_path' => 'test/bic2.pdf',
            'original_file_name' => 'bic2.pdf',
            'file_sha256' => hash('sha256', 'bic2'),
        ]);

        Storage::disk('local')->put('test/archived-bic-2024.pdf', "%PDF-1.4\nArchived\n%%EOF");
        ArchivedDocument::create([
            'department' => DocumentStorageItem::DEPARTMENT_PERMITS,
            'site_id' => $site->id,
            'document_year' => 2024,
            'section_key' => 'permits',
            'document_type' => SitePermit::TYPE_BUILDING_INSPECTION,
            'title' => 'Building Inspection Certificate',
            'reference_number' => 'BIC-2024-OLD',
            'validity_date' => today('Asia/Manila')->subYear(),
            'file_path' => 'test/archived-bic-2024.pdf',
            'original_file_name' => 'archived-bic-2024.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 24,
            'file_sha256' => hash('sha256', 'archived'),
            'uploaded_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('permits-licenses.renewals.index', ['window' => 'valid']))
            ->assertOk()
            ->assertSee('BIC-WITH-EXPIRY')
            ->assertSee('Active')
            ->assertDontSee('BIC-NO-EXPIRY');

        $this->actingAs($user)
            ->get(route('permits-licenses.renewals.document.show', [$site, SitePermit::TYPE_BUILDING_INSPECTION]))
            ->assertOk()
            ->assertSee('value="BIC-WITH-EXPIRY"', false)
            ->assertSee('Archived 2024')
            ->assertSee('archived-bic-2024.pdf')
            ->assertSee('text-[var(--ui-status-danger)]', false);
    }
}
