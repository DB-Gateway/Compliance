<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\BusinessPermitApplication;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\User;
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

    public function test_renewals_index_and_expired_business_permit_show_render_renew_panel_without_address_field(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $this->seed(SampleDocumentRenewalSeeder::class);

        $fairviewSite = Site::query()->where('reference_code', 'SITE-2026-001')->firstOrFail();
        $renewalUrl = route('permits-licenses.renewals.document.show', [
            'site' => $fairviewSite,
            'documentType' => 'business_permit',
        ]);

        // Live Renewals queue shows real database items ordered by urgency
        $this->actingAs($user)
            ->get(route('permits-licenses.renewals.index'))
            ->assertOk()
            ->assertSee('Documents Needing Renewal')
            ->assertSee('Gateway Fairview Motors (Quezon City)')
            ->assertSee('Gateway Cebu North')
            ->assertSee('data-row-href="'.e($renewalUrl).'"', false)
            ->assertSee('BP-2025-04821')
            ->assertSee('SP-2025-01904');

        // Expired Business Permit page uses existing alert banner, compact Prerequisites list inside Current Document, and Renew Document form panel
        $this->actingAs($user)
            ->get($renewalUrl)
            ->assertOk()
            ->assertSee('ui-alert ui-alert-error', false)
            ->assertSee('<title>Renew Business Permit', false)
            ->assertDontSee('Back to Renewals')
            ->assertSeeInOrder([
                '<span class="gateway-topbar-title">Renewals</span>',
                '<header class="dr-overview">',
                '<h1>Gateway Fairview Motors (Quezon City)</h1>',
                '<p>Gatewayfairview Motors Corp. Mantrade Corp.</p>',
                '<p>Neopolitan Business Center Blk 4 Lot 4, Regalado Avenue, Lagro, Novaliches, Quezon City</p>',
                'ui-alert ui-alert-error',
            ], false)
            ->assertSee('Expired')
            ->assertSee('This document expired 5 days ago.')
            ->assertSee('Secretarys_Certificate_Gateway_Fairview.pdf')
            ->assertSee('View File')
            ->assertSee('Download')
            ->assertSeeInOrder([
                'Current Document',
                'Branch',
                'Expiry Date',
                'Prerequisites',
                'Sanitary Permit',
                'Renew Document',
                'New Permit / Document Number',
                'New Expiry Date',
                'Upload New Document File',
            ])
            ->assertSee('BP-2025-04821')
            ->assertSee('Open Sanitary Permit')
            ->assertSee('Renew or upload Sanitary Permit first before renewing the Business Permit.')
            ->assertDontSee('Branch Address Printed on Document');
    }

    public function test_expiring_soon_document_page_renders_amber_banner_and_inline_renew_form(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $this->seed(SampleDocumentRenewalSeeder::class);

        $cebuSite = Site::query()->where('reference_code', 'SITE-2026-002')->firstOrFail();

        $this->actingAs($user)
            ->get(route('permits-licenses.renewals.document.show', [
                'site' => $cebuSite,
                'documentType' => SitePermit::TYPE_SANITARY_PERMIT,
            ]))
            ->assertOk()
            ->assertSee('ui-alert ui-alert-warning', false)
            ->assertSee('<title>Renew Sanitary Permit', false)
            ->assertSeeInOrder([
                '<header class="dr-overview">',
                '<h1>Gateway Cebu North</h1>',
                '<p>Gatewayfairview Motors Corp. Mantrade Corp.</p>',
                '<p>North Reclamation Area, Subangdaku, Mandaue City, Cebu</p>',
            ], false)
            ->assertSee('Expiring Soon')
            ->assertSee('Expires in 14 days')
            ->assertSee('Secretarys_Certificate_Sanitary_Cebu_North.pdf')
            ->assertSee('SP-2025-01904')
            ->assertSee('3 / 3 Ready')
            ->assertSeeInOrder([
                'Current Document',
                'Branch',
                'Expiry Date',
                'Prerequisites',
                'Renew Document',
            ])
            ->assertDontSee('Branch Address Printed on Document');
    }

    public function test_inline_view_and_attachment_download_stream_real_attached_pdf_file(): void
    {
        $user = User::factory()->permitsLicenses()->create();
        $this->seed(SampleDocumentRenewalSeeder::class);

        $fairviewSite = Site::query()->where('reference_code', 'SITE-2026-001')->firstOrFail();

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

        $fairviewSite = Site::query()->where('reference_code', 'SITE-2026-001')->firstOrFail();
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
                'permit_file' => UploadedFile::fake()->createWithContent('bp-2027.pdf', $sampleBytes),
            ]);

        $blockedResponse->assertRedirect(route('permits-licenses.renewals.document.show', [
            'site' => $fairviewSite,
            'documentType' => 'business_permit',
        ]));
        $blockedResponse->assertSessionHasErrors('prerequisites', null, 'renewalUpload');

        // 2. Renew the expired Sanitary Permit without needing printed_address input
        $sanitaryResponse = $this->actingAs($user)
            ->post(route('permits-licenses.renewals.document.store', [
                'site' => $fairviewSite,
                'documentType' => SitePermit::TYPE_SANITARY_PERMIT,
            ]), [
                'permit_number' => 'SP-2027-05501',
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
        $this->assertSame($fairviewSite->lease_reference_address, $newSanitary->printed_address);
        Storage::disk('local')->assertExists($newSanitary->file_path);

        $oldSanitary = SitePermit::query()
            ->where('site_id', $fairviewSite->id)
            ->where('permit_type', SitePermit::TYPE_SANITARY_PERMIT)
            ->where('version_number', 1)
            ->firstOrFail();

        $this->assertFalse($oldSanitary->is_current);
        $this->assertSame($newSanitary->id, $oldSanitary->superseded_by_id);

        // 3. Now Business Permit renewal succeeds end-to-end without printed_address input
        $bpResponse = $this->actingAs($user)
            ->post(route('permits-licenses.renewals.document.store', [
                'site' => $fairviewSite,
                'documentType' => 'business_permit',
            ]), [
                'permit_number' => 'BP-2027-09001',
                'expiry_date' => now()->addYear()->toDateString(),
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
        $this->assertSame(1, $renewedBp->submissions()->count());
        Storage::disk('local')->assertExists($renewedBp->permit_file_path);

        // Viewing the Business Permit page now shows Up to Date and the new file
        $this->actingAs($user)
            ->get(route('permits-licenses.renewals.document.show', [
                'site' => $fairviewSite,
                'documentType' => 'business_permit',
            ]))
            ->assertOk()
            ->assertSee('Up to Date')
            ->assertSee('BP-2027-09001')
            ->assertSee('bp-2027.pdf');
    }

    public function test_role_and_feature_gate_and_validation_are_enforced_server_side(): void
    {
        $this->seed(SampleDocumentRenewalSeeder::class);
        $cebuSite = Site::query()->where('reference_code', 'SITE-2026-002')->firstOrFail();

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
            ->assertSessionHasErrors(['permit_number', 'expiry_date', 'permit_file'], null, 'renewalUpload');

        // Feature gate disabled returns 404
        config(['compliance.features.permits_licenses' => false]);
        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.renewals.document.show', [
                'site' => $cebuSite,
                'documentType' => SitePermit::TYPE_SANITARY_PERMIT,
            ]))
            ->assertNotFound();
    }
}
