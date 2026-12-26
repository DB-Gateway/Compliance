<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\Company;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\SitePrerequisiteDecision;
use App\Models\User;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SitePermitsAndGreenGateTest extends TestCase
{
    use RefreshDatabase;

    private function createCompany(): Company
    {
        return Company::create([
            'legal_name' => 'Gateway Motors Philippines Inc.',
            'legal_address' => '1188 EDSA Balintawak, Quezon City 1106',
        ]);
    }

    public function test_permit_card_rejects_stale_edits_and_preserves_valid_replacements(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $site = Site::create([
            'reference_code' => 'SITE-CARD-001',
            'company_id' => $this->createCompany()->id,
            'operating_name' => 'Gateway Permit Card',
        ]);
        $url = route('permits-licenses.sites.permits.store', $site);
        $type = SitePermit::TYPE_BFP_FSIC;
        $upload = fn (string $name) => UploadedFile::fake()->create($name, 100, 'application/pdf');
        $today = today('Asia/Manila')->toImmutable();
        $metadata = ['permit_type' => $type, 'expiry_date' => $today->addMonth()->toDateString()];

        $this->get(route('permits-licenses.sites.show', [$site, 'tab' => 'permits']))
            ->assertOk()
            ->assertSee('name="current_permit_id" value="0"', false)
            ->assertSee(':value="currentPermitIds[permitType] ?? 0"', false);
        $this->post($url, $metadata + [
            'permit_number' => 'FSIC-NO-VERSION',
            'permit_file' => $upload('cache.pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('current_permit_id');
        $this->assertNull($site->currentPermit($type));

        $this->post($url, $metadata + [
            'current_permit_id' => 0,
            'permit_number' => 'FSIC-ORIGINAL',
            'permit_file' => $upload('original.pdf'),
        ])->assertSessionHasNoErrors();
        $original = $site->currentPermit($type);
        $this->get(route('permits-licenses.sites.show', [$site, 'tab' => 'permits']))
            ->assertOk()->assertSee('name="current_permit_id" value="'.$original->id.'"', false);

        $this->post($url, $metadata + [
            'current_permit_id' => $original->id,
            'permit_number' => 'FSIC-NEW',
            'permit_file' => $upload('replacement.pdf'),
        ])->assertSessionHasNoErrors();
        $replacement = $site->currentPermit($type);
        Storage::disk('local')->assertMissing($original->file_path);
        Storage::disk('local')->assertExists($replacement->file_path);

        $this->post($url, $metadata + [
            'permit_number' => 'FSIC-STALE-UPLOAD',
            'permit_file' => $upload('cache.pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('current_permit_id');
        $this->post($url, $metadata + [
            'current_permit_id' => 0,
            'permit_number' => 'FSIC-STALE-CREATE',
            'permit_file' => $upload('stale-create.pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('current_permit_id');

        $this->postJson($url, $metadata + [
            'current_permit_id' => $original->id,
            'permit_number' => 'FSIC-ORIGINAL',
            'keep_existing_file' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('current_permit_id');

        $this->post($url, [
            'permit_type' => $type,
            'current_permit_id' => $replacement->id,
            'permit_number' => 'FSIC-EXPIRED',
            'expiry_date' => $today->subDay()->toDateString(),
            'permit_file' => $upload('expired.pdf'),
        ])->assertSessionHasErrors('expiry_date', null, 'uploadSitePermit');

        $this->assertSame(2, $site->permits()->count());
        $this->assertTrue($site->currentPermit($type)->is($replacement));
        $this->assertSame('replacement.pdf', $site->currentPermit($type)->original_file_name);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_pco_accreditation_can_satisfy_the_checklist_without_a_separate_pco_name_or_coverage_checkbox(): void
    {
        Storage::fake('local');
        $user = User::factory()->permitsLicenses()->create();
        $site = Site::create([
            'reference_code' => 'SITE-PCO-001',
            'company_id' => $this->createCompany()->id,
            'operating_name' => 'Gateway PCO Site',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'project_type' => Site::PROJECT_RENOVATION,
        ]);
        $permitType = SitePermit::TYPE_PCO_DENR_ACCREDITATION;
        $this->actingAs($user)->post(route('permits-licenses.sites.permits.store', $site), [
            'permit_type' => $permitType,
            'permit_number' => 'PCO-001',
            'current_permit_id' => 0,
            'expiry_date' => now('Asia/Manila')->addYear()->toDateString(),
            'permit_file' => UploadedFile::fake()->create('accreditation.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $this->assertNull($site->currentPermit($permitType)->pco_name);
        $this->assertTrue(app(GreenPrerequisiteEvaluator::class)->evaluate($site)['items'][$permitType]['passes_gate']);
        $this->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']))->assertOk()
            ->assertDontSee('name="pco_name"', false)
            ->assertDontSee('name="pco_covered_site_confirmed"', false);
    }

    public function test_building_inspection_certificate_can_be_uploaded_without_expiry_and_edited(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $site = Site::create([
            'reference_code' => 'SITE-INSPECTION-001',
            'company_id' => $this->createCompany()->id,
            'operating_name' => 'Gateway Renovation',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'project_type' => Site::PROJECT_RENOVATION,
        ]);
        $type = SitePermit::TYPE_BUILDING_INSPECTION;
        $show = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']);
        $store = route('permits-licenses.sites.permits.store', $site);

        $this->post($store, [
            'permit_type' => $type,
            'permit_number' => 'INS-001',
            'current_permit_id' => 0,
            'permit_file' => UploadedFile::fake()->create('inspection.txt', 1, 'text/plain'),
        ], ['Accept' => 'application/json, text/html', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('permit_file');
        $this->assertNull($site->currentPermit($type));

        $this->followingRedirects()->from($show)->post($store, [
            'permit_type' => $type,
            'permit_number' => 'INS-001',
            'current_permit_id' => 0,
            'permit_file' => UploadedFile::fake()->create('inspection.pdf', 100, 'application/pdf'),
        ])->assertOk()->assertSessionHasNoErrors()->assertSee('INS-001');

        $permit = $site->currentPermit($type);
        $this->assertNull($permit->expiry_date);
        Storage::disk('local')->assertExists($permit->file_path);

        $this->post($store, [
            'permit_type' => $type,
            'permit_number' => 'INS-002',
            'current_permit_id' => $permit->id,
            'keep_existing_file' => '1',
        ])->assertSessionHasNoErrors();

        $updated = $site->currentPermit($type);
        $this->assertSame('INS-002', $updated->permit_number);
        $this->assertSame($permit->file_path, $updated->file_path);
    }

    public function test_denr_panel_has_one_edit_and_save_action_and_no_certificate_badges(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $site = Site::create([
            'reference_code' => 'SITE-DENR-001',
            'company_id' => $this->createCompany()->id,
            'operating_name' => 'Gateway DENR Site',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'project_type' => Site::PROJECT_RENOVATION,
        ]);
        $show = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']);
        $store = route('permits-licenses.sites.permits.store', $site);
        $types = [SitePermit::TYPE_DEALER_DENR, SitePermit::TYPE_PCO_DENR_ACCREDITATION, SitePermit::TYPE_DEALER_HWGR];
        $assertEditingForms = function (int $expected) use ($show): void {
            $html = $this->get($show)->assertOk()->getContent();
            $document = new \DOMDocument;
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $this->assertSame($expected, $xpath->query('//*[@id="section-denr"]//form[contains(@class,"pl-permit-form") and not(contains(@class,"is-readonly"))]')->length);
        };

        $assertEditingForms(3);
        foreach ($types as $index => $type) {
            $this->post($store, [
                'permit_type' => $type,
                'permit_number' => 'DENR-001',
                'current_permit_id' => 0,
                'expiry_date' => now()->addWeek()->toDateString(),
                'permit_file' => UploadedFile::fake()->create($type.'.pdf', 10, 'application/pdf'),
            ])->assertSessionHasNoErrors();
            if ($index === 0) {
                $assertEditingForms(0);
            }
        }

        $checkPanel = function ($response) use ($types): void {
            $doc = new \DOMDocument;
            $doc->loadHTML($response->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($doc);
            $panel = '//*[@id="section-denr"]';
            $edit = $panel.'//button[normalize-space(.)="Edit"]';
            $this->assertSame(1, $xpath->query($edit)->length);
            $this->assertSame(1, $xpath->query($edit.'/ancestor::div[contains(@class,"pl-permit-actions-end")]')->length);
            $this->assertSame(1, $xpath->query($edit.'/*[@class="ui-btn-icon"]')->length);
            foreach (['Cancel', 'Save & Upload'] as $action) {
                $this->assertSame(1, $xpath->query($panel.'//button[normalize-space(.)="'.$action.'"]/*[@class="ui-btn-icon"]')->length);
            }
            $this->assertSame(0, $xpath->query($panel.'//form[@class="pl-permit-form"]//button[@type="submit"]')->length);
            $this->assertSame(1, $xpath->query($panel.'//*[@id="permit-panel-actions-denr"]')->length);
            foreach ($types as $type) {
                $item = $panel.'//*[@id="permit-item-'.$type.'"]';
                $this->assertSame(0, $xpath->query($item.'//*[@class="pl-permit-panel-badges"]')->length);
                foreach (['permit_number', 'permit_file', 'current_permit_id'] as $name) {
                    $this->assertSame(1, $xpath->query($item.'//input[@name="'.$name.'"]')->length);
                }
                $expectedExpiryCount = $type === SitePermit::TYPE_PCO_DENR_ACCREDITATION ? 1 : 0;
                $this->assertSame($expectedExpiryCount, $xpath->query($item.'//input[@name="expiry_date"]')->length);
            }
            $this->assertSame(0, $xpath->query($panel.'//input[@name="pco_covered_site_confirmed"]')->length);
        };

        $checkPanel($this->get($show)->assertSeeInOrder([
            'For Dealer: DENR Certificate',
            'For Dealer: DENR HWGR Certificate',
            'For PCO: DENR COA',
        ]));
        $saved = $this->followingRedirects()->from($show)->post($store, [
            'permit_type' => SitePermit::TYPE_DEALER_DENR,
            'permit_number' => 'DENR-002',
            'current_permit_id' => $site->currentPermit(SitePermit::TYPE_DEALER_DENR)->id,
            'keep_existing_file' => '1',
        ]);
        $saved->assertSee('DENR-002');
        $checkPanel($saved);

        $older = $site->currentPermit(SitePermit::TYPE_DEALER_DENR);
        $preview = route('permits-licenses.sites.permits.download', [$site, $older, 'preview' => 1]);
        $oldPdf = "%PDF-1.4\n% Previous DENR certificate\n%%EOF";
        Storage::disk('local')->put($older->file_path, $oldPdf);
        $this->get($preview)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="'.$older->original_file_name.'"')
            ->assertStreamedContent($oldPdf);

        $this->post($store, [
            'permit_type' => SitePermit::TYPE_DEALER_DENR,
            'permit_number' => 'DENR-003',
            'current_permit_id' => $older->id,
            'permit_file' => UploadedFile::fake()->createWithContent('replacement.pdf', "%PDF-1.4\n% Replacement DENR certificate\n%%EOF"),
        ])->assertSessionHasNoErrors();

        $replacement = $site->currentPermit(SitePermit::TYPE_DEALER_DENR);
        $this->assertSame($replacement->id, $older->fresh()->superseded_by_id);
        Storage::disk('local')->assertMissing($older->file_path);
        $this->get($show)->assertOk()
            ->assertDontSee('aria-label="Preview '.$older->original_file_name.'"', false)
            ->assertDontSee($preview)
            ->assertSee('replacement.pdf');
        $this->get($preview)->assertNotFound();
        $this->get(route('permits-licenses.sites.permits.download', [$site, $replacement, 'preview' => 1]))
            ->assertOk()->assertStreamedContent("%PDF-1.4\n% Replacement DENR certificate\n%%EOF");
    }

    public function test_dnd_checklist_shows_document_validity_in_days_and_months(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $site = Site::create([
            'reference_code' => 'SITE-VALIDITY-001',
            'company_id' => $this->createCompany()->id,
            'operating_name' => 'Gateway Existing Site',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
        ]);
        $today = now('Asia/Manila')->setDate(2027, 1, 31)->startOfDay();
        $this->travelTo($today);
        foreach ([
            SitePermit::TYPE_LEASE_CONTRACT => 36,
            SitePermit::TYPE_RPT_DOCUMENT => 36,
            SitePermit::TYPE_BFP_FSIC => 12,
            SitePermit::TYPE_TAX_DECLARATION => null,
            SitePermit::TYPE_BUILDING_PERMIT => 15,
            SitePermit::TYPE_OCCUPANCY_PERMIT => null,
            SitePermit::TYPE_SANITARY_PERMIT => 59,
            SitePermit::TYPE_DTI_PERMIT => 60,
            SitePermit::TYPE_DEALER_DENR => -1,
        ] as $type => $days) {
            $this->post(route('permits-licenses.sites.permits.store', $site), [
                'permit_type' => $type,
                'permit_number' => 'VALIDITY-001',
                'current_permit_id' => 0,
                'expiry_date' => $days === null ? null : $today->copy()->addDays($days)->toDateString(),
                'permit_file' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
            ])->assertSessionHasNoErrors();
        }
        $response = $this->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']))->assertOk()
            ->assertSeeInOrder(['Requirements from DND', '>Validity</span>', 'aria-label="Preview Lease Contract"', '>n/a</span>', 'aria-label="Preview Tax Declaration"', '>n/a</span>', 'aria-label="Preview Real Property Tax (RPT) Document"', '>n/a</span>', 'No validity date', 'aria-label="Preview BFP / FSIC"', '12 days left'], false)
            ->assertDontSee('1.2 mos. left')
            ->assertDontSee('aria-label="Download Lease Contract"', false)
            ->assertDontSee('aria-label="Download BFP / FSIC"', false);
        foreach ([
            SitePermit::TYPE_TAX_DECLARATION => 'undated',
            SitePermit::TYPE_LEASE_CONTRACT => 'undated',
            SitePermit::TYPE_RPT_DOCUMENT => 'undated',
            SitePermit::TYPE_SANITARY_PERMIT => 'expiring',
            SitePermit::TYPE_DTI_PERMIT => 'current',
            SitePermit::TYPE_DEALER_DENR => 'expired',
        ] as $type => $state) {
            $this->assertMatchesRegularExpression('/id="rail-doc-'.$type.'"[^>]+data-validity-state="'.$state.'"/', $response->getContent());
        }

        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame('15 days left', $xpath->evaluate('normalize-space(//*[@id="rail-doc-building_permit"]//time[@datetime="2027-02-15"]/text()[last()])'));
        $this->assertSame(1, $xpath->query('//*[@id="rail-doc-occupancy_permit"]//span[normalize-space(.)="No validity date"]')->length);

        $site->currentPermit(SitePermit::TYPE_BUILDING_PERMIT)->update(['expiry_date' => null]);
        $site->currentPermit(SitePermit::TYPE_OCCUPANCY_PERMIT)->update(['expiry_date' => '2027-02-15']);
        $document->loadHTML($this->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']))->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//*[@id="rail-doc-building_permit"]//span[normalize-space(.)="No validity date"]')->length);
        $this->assertSame('15 days left', $xpath->evaluate('normalize-space(//*[@id="rail-doc-occupancy_permit"]//time[@datetime="2027-02-15"]/text()[last()])'));
    }

    public function test_permits_team_can_onboard_existing_site_but_cannot_mutate_dnd_proposal_baseline_docs(): void
    {
        Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $admin = User::factory()->admin()->create();
        $company = $this->createCompany();
        $directory = route('permits-licenses.dealer-compliance.index');

        // Permits user onboarding forces origin_type = existing_operating_site
        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.sites.store'), [
                'company_id' => $company->id,
                'operating_name' => 'Gateway Cebu Legacy',
                'origin_type' => Site::ORIGIN_DND_PROPOSAL, // ignored for non-admin
                'facility_type' => Site::FACILITY_TYPE_MAIN,
                'facility_classification' => '1S',
                'has_workshop' => false,
                'project_type' => Site::PROJECT_RENOVATION,
                'lease_reference_address' => 'A.S. Fortuna St., Banilad, Mandaue City 6014',
            ])
            ->assertRedirect();

        $existingSite = Site::where('operating_name', 'Gateway Cebu Legacy')->firstOrFail();
        $this->assertSame(Site::ORIGIN_EXISTING_OPERATING, $existingSite->origin_type);
        $this->get($directory)->assertOk()
            ->assertDontSee('data-dialog-open="onboardSiteDialog"', false)
            ->assertSee('action="'.route('permits-licenses.sites.store').'"', false)
            ->assertSee($existingSite->reference_code)
            ->assertSee('href="'.route('permits-licenses.sites.show', $existingSite).'"', false);
        $this->from($directory)->post(route('permits-licenses.sites.store'))
            ->assertRedirect($directory)
            ->assertSessionHasErrors('operating_name', null, 'createSite');
        $this->get($directory)->assertSee('Please fix the following');
        $this->get(route('permits-licenses.sites.index', [
            'search' => 'A.S. Fortuna',
            'origin' => Site::ORIGIN_EXISTING_OPERATING,
            'company_id' => $company->id,
        ]))->assertRedirect(route('permits-licenses.dealer-compliance.index', [
            'search' => 'A.S. Fortuna',
            'origin' => Site::ORIGIN_EXISTING_OPERATING,
            'company' => $company->id,
        ]));

        $this->get(route('permits-licenses.dashboard'))->assertOk()
            ->assertViewHas('permitStatusCounts', ['not_started' => 1, 'pending' => 0, 'completed' => 0]);
        $this->get($directory.'?status=incomplete')->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$existingSite->id]);
        $this->get($directory.'?status=not_started')->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$existingSite->id]);

        // Permits user CAN upload baseline lease contract on existing operating site
        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.sites.permits.store', $existingSite), [
                'permit_type' => SitePermit::TYPE_LEASE_CONTRACT,
                'permit_number' => 'LEASE-CEB-001',
                'current_permit_id' => 0,
                'permit_file' => UploadedFile::fake()->create('lease.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->get($directory.'?stage=dnd_documents&status=in_progress')->assertOk()
            ->assertSee($existingSite->reference_code)
            ->assertSeeInOrder(['Requirements from DND', 'Business Permits', 'BFP Certificate', 'BIR Permit', 'Other Permits']);
        $this->get($directory.'?status=completed')->assertOk()->assertDontSee($existingSite->reference_code);
        $this->get(route('permits-licenses.dashboard'))->assertOk()
            ->assertViewHas('permitStatusCounts', ['not_started' => 0, 'pending' => 1, 'completed' => 0]);
        $this->get($directory.'?status=incomplete')->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$existingSite->id]);
        $this->get($directory.'?status=pending')->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$existingSite->id]
                && $rows->first()['entry']['progress']['Requirements from DND'] === 'Pending');
        $this->get($directory.'?status=in_progress')->assertOk()
            ->assertViewHas('filters', fn ($filters) => $filters['status'] === 'pending')
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$existingSite->id]);

        $combined = ['dealer' => $existingSite->id, 'company' => $company->id, 'search' => 'Cebu'];
        $url = fn (array $filters) => route('permits-licenses.dealer-compliance.index', $combined + $filters);
        $this->get($url(['stage' => 'sanitary', 'status' => 'not_started']))->assertOk()
            ->assertSee($existingSite->reference_code)
            ->assertViewHas('stageOptions', fn ($stages) => $stages['sanitary'] === 'Sanitary Permit' && $stages['denr'] === 'DENR')
            ->assertViewHas('statusOptions', ['not_started' => 'Not Started', 'pending' => 'Pending', 'completed' => 'Completed', 'incomplete' => 'Incomplete']);
        $this->get($url(['stage' => 'sanitary', 'status' => 'completed']))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->isEmpty());
        $this->get($url(['stage' => 'dnd-requirements', 'status' => 'pending']))->assertOk()
            ->assertSee($existingSite->reference_code);
        $this->get($url(['stage' => 'dnd-requirements', 'status' => 'pending', 'document_request' => 'sent']))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->isEmpty());

        // Admin creates a DND proposal site
        $dndSite = Site::create([
            'reference_code' => 'SITE-2026-900',
            'company_id' => $company->id,
            'operating_name' => 'Gateway New Proposal',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'has_workshop' => true,
            'project_type' => Site::PROJECT_GROUND_UP,
            'lease_reference_address' => '1520 Paz St., Paco, Manila 1007',
        ]);

        // Permits user is blocked (403) from overwriting DND baseline docs or editing DND site
        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.sites.permits.store', $dndSite), [
                'permit_type' => SitePermit::TYPE_LEASE_CONTRACT,
                'permit_number' => 'SPOOF',
                'permit_file' => UploadedFile::fake()->create('lease.pdf', 100, 'application/pdf'),
            ])
            ->assertForbidden();

        $this->actingAs($permitsUser)
            ->put(route('permits-licenses.sites.update', $dndSite), [
                'company_id' => $company->id,
                'operating_name' => 'Tampered Name',
                'facility_type' => Site::FACILITY_TYPE_MAIN,
                'facility_classification' => '3S',
                'lease_reference_address' => 'Other address',
            ])
            ->assertForbidden();

        // System Admin CAN upload baseline docs on DND proposal site
        $this->actingAs($admin)
            ->post(route('permits-licenses.sites.permits.store', $dndSite), [
                'permit_type' => SitePermit::TYPE_LEASE_CONTRACT,
                'permit_number' => 'LEASE-DND-001',
                'current_permit_id' => 0,
                'permit_file' => UploadedFile::fake()->create('lease.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();
    }

    public function test_cgli_card_can_record_and_reverse_a_site_exception(): void
    {
        Storage::fake('local');
        $user = User::factory()->permitsLicenses()->create();
        $site = Site::create([
            'reference_code' => 'SITE-CGLI-001',
            'company_id' => $this->createCompany()->id,
            'operating_name' => 'Gateway Insurance Site',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'project_type' => Site::PROJECT_RENOVATION,
        ]);
        $key = SitePermit::TYPE_CGLI_INSURANCE;
        $show = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits', 'section' => 'insurance']);
        $decision = route('permits-licenses.sites.prerequisites.update', [$site, $key]);
        $evaluator = app(GreenPrerequisiteEvaluator::class);
        $response = $this->actingAs($user)->get($show)->assertOk()
            ->assertSeeInOrder([
                'id="permit-item-cgli_insurance"', '>Insurance - CGLI</h3>', 'Set as optional — CGLI Insurance Policy',
                'data-lifecycle-step="insurance"', 'class="pl-lifecycle-step-title">Insurance</span>',
            ], false)
            ->assertSeeInOrder(['id="rail-doc-cgli_insurance"', 'data-validity-state="undated"', 'Not Started', 'No validity date'], false)
            ->assertDontSee('id="rail-doc-performance_bond"', false);
        $this->assertMatchesRegularExpression('/<h2\b[^>]*\bid="insurance-heading"[^>]*>\s*Insurance\s*<\/h2>/', $response->getContent());

        $this->put($decision, ['applicability' => 'not_applicable', 'not_applicable_reason' => 'Marked optional in the Compliance checklist.'])
            ->assertSessionHasNoErrors()->assertRedirect($show);
        $this->assertDatabaseHas('site_prerequisite_decisions', ['site_id' => $site->id, 'prerequisite_key' => $key, 'decided_by' => $user->id]);
        $this->assertSame('not_applicable', $evaluator->evaluate($site->fresh())['dti_renewal']['cgli']['status']);
        $this->assertSame('locked', $evaluator->evaluate($site->fresh())['dti_renewal']['performance_bond']['status']);
        $this->get($show)->assertOk()->assertSee('Set as required — CGLI Insurance Policy');

        $this->put($decision, ['applicability' => 'applicable'])->assertSessionHasNoErrors()->assertRedirect($show);
        $this->assertSame('missing', $evaluator->evaluate($site->fresh())['dti_renewal']['cgli']['status']);

        $this->freezeTime();
        $expiry = now('Asia/Manila')->addDays(12)->toDateString();
        $this->post(route('permits-licenses.sites.permits.store', $site), [
            'permit_type' => $key,
            'permit_number' => 'CGLI-001',
            'current_permit_id' => 0,
            'expiry_date' => $expiry,
            'permit_file' => UploadedFile::fake()->create('insurance.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $this->get($show)->assertOk()->assertSeeInOrder([
            'id="rail-doc-cgli_insurance"', 'data-validity-state="expiring"',
            'aria-label="Preview Insurance - CGLI"', '>Insurance - CGLI</button>', 'datetime="'.$expiry.'"', '12 days left',
        ], false);
    }

    public function test_cgli_history_excludes_replaced_uploads_and_metadata_edits_keep_the_file(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $site = Site::create([
            'reference_code' => 'SITE-CGLI-HISTORY',
            'company_id' => $this->createCompany()->id,
            'operating_name' => 'Gateway Insurance Site',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
        ]);
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 12));
        $store = route('permits-licenses.sites.permits.store', $site);
        $show = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']);
        $this->get($show)->assertOk()->assertSeeInOrder([
            'id="permit-item-cgli_insurance"', '<details class="pl-permit-history">', 'Document History',
            '<span>0</span>', 'No previous uploads.',
        ], false);
        foreach ([2024, 2025, 2026] as $year) {
            $this->post($store, [
                'permit_type' => SitePermit::TYPE_CGLI_INSURANCE,
                'permit_number' => 'CGLI-'.$year,
                'current_permit_id' => $site->currentPermit(SitePermit::TYPE_CGLI_INSURANCE)?->id ?? 0,
                'expiry_date' => $year.'-12-31',
                'permit_file' => UploadedFile::fake()->create('CGLI_Policy_'.$year.'.pdf', 100, 'application/pdf'),
            ])->assertSessionHasNoErrors();
        }
        $this->post($store, [
            'permit_type' => SitePermit::TYPE_CGLI_INSURANCE,
            'permit_number' => 'CGLI-2026-EDITED',
            'expiry_date' => '2026-12-31',
            'current_permit_id' => $site->currentPermit(SitePermit::TYPE_CGLI_INSURANCE)->id,
            'keep_existing_file' => '1',
        ])->assertSessionHasNoErrors();

        $response = $this->get($show)->assertOk();
        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $history = '//*[@id="permit-item-cgli_insurance"]//details[@class="pl-permit-history" and not(@open)]';
        $this->assertSame(1, $xpath->query($history)->length);
        $this->assertSame(1, $xpath->query($history.'/preceding-sibling::div[contains(@class,"pl-permit-entry-row")]')->length);
        $this->assertSame(1, $xpath->query($history.'/following-sibling::div[contains(@class,"pl-permit-actions-end")]')->length);
        $this->assertSame('0', trim($xpath->evaluate('string('.$history.'/summary/span[contains(@class,"ui-badge")])')));
        $response->assertDontSee('CGLI_Policy_2025.pdf')->assertDontSee('CGLI_Policy_2024.pdf');
        $this->assertSame([$site->currentPermit(SitePermit::TYPE_CGLI_INSURANCE)->file_path], Storage::disk('local')->allFiles());
    }

    public function test_auto_na_rules_mandatory_waiver_blocks_and_dti_rating_bond_and_bir(): void
    {
        Storage::fake('local');
        $permitsUser = User::factory()->permitsLicenses()->create();
        $company = $this->createCompany();
        $evaluator = app(GreenPrerequisiteEvaluator::class);

        // Ground-up 1S without workshop -> Building Inspection auto-N/A AND DTI auto-N/A
        $groundUp1S = Site::create([
            'reference_code' => 'SITE-2026-901',
            'company_id' => $company->id,
            'operating_name' => 'Gateway 1S Ground-Up',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '1S',
            'has_workshop' => false,
            'project_type' => Site::PROJECT_GROUND_UP,
            'lease_reference_address' => '1520 Paz St., Paco, Manila 1007',
        ]);

        $eval1 = $evaluator->evaluate($groundUp1S);
        $this->assertSame(
            array_intersect_key($eval1['items'], array_flip(SitePermit::DND_HANDOFF_TYPES)),
            $evaluator->evaluateDndHandoff($groundUp1S, CarbonImmutable::today('Asia/Manila')),
        );
        $this->assertSame('not_applicable', $eval1['items'][SitePermit::TYPE_BUILDING_INSPECTION]['status']);
        $this->assertTrue($eval1['items'][SitePermit::TYPE_BUILDING_INSPECTION]['is_auto_resolved']);
        $this->assertSame('not_applicable', $eval1['items'][SitePermit::TYPE_DTI_PERMIT]['status']);
        $this->assertFalse($eval1['dti_renewal']['required']);

        // Cannot waive BFP FSIC or Lease Contract or Building Permit (on ground-up DND site)
        foreach ([SitePermit::TYPE_BFP_FSIC, SitePermit::TYPE_LEASE_CONTRACT, SitePermit::TYPE_BUILDING_PERMIT] as $nonWaivable) {
            $this->actingAs($permitsUser)
                ->put(route('permits-licenses.sites.prerequisites.update', [$groundUp1S, $nonWaivable]), [
                    'applicability' => SitePrerequisiteDecision::NOT_APPLICABLE,
                    'not_applicable_reason' => 'Trying to waive mandatory item',
                ])
                ->assertSessionHasErrors('applicability');
        }

        // Local requirement N/A requires a recorded reason
        $this->actingAs($permitsUser)
            ->put(route('permits-licenses.sites.prerequisites.update', [$groundUp1S, SitePermit::TYPE_SANITARY_PERMIT]), [
                'applicability' => SitePrerequisiteDecision::NOT_APPLICABLE,
                'not_applicable_reason' => '',
            ])
            ->assertSessionHasErrors('not_applicable_reason');

        // A renovation defaults to requiring a Building Inspection Certificate.
        $renovationWorkshop = Site::create([
            'reference_code' => 'SITE-2026-902',
            'company_id' => $company->id,
            'operating_name' => 'Gateway 2S Workshop',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '2S',
            'has_workshop' => true,
            'project_type' => Site::PROJECT_RENOVATION,
            'lease_reference_address' => '1520 Paz St., Paco, Manila 1007',
        ]);

        $eval2 = $evaluator->evaluate($renovationWorkshop);
        $this->assertSame('missing', $eval2['items'][SitePermit::TYPE_BUILDING_INSPECTION]['status']);
        $this->assertTrue($eval2['dti_renewal']['required']);
        $this->assertTrue($eval2['dti_renewal']['rating_needed']);
        $this->assertSame('locked', $eval2['dti_renewal']['performance_bond']['status']);

        $this->actingAs($permitsUser)->get(route('permits-licenses.sites.show', ['site' => $renovationWorkshop, 'tab' => 'permits']))
            ->assertOk()->assertSee('Locked until DTI is complete')->assertDontSee('id="permit-number-performance_bond"', false);
        $this->post(route('permits-licenses.sites.permits.store', $renovationWorkshop), [
            'permit_type' => SitePermit::TYPE_PERFORMANCE_BOND,
            'permit_number' => 'BOND-01',
            'current_permit_id' => 0,
            'expiry_date' => now()->addYear()->toDateString(),
            'permit_file' => UploadedFile::fake()->create('bond.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('permit_type', null, 'uploadSitePermit');

        // Upload 5-star DTI permit -> Performance Bond becomes required (missing) while outside green gate
        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.sites.permits.store', $renovationWorkshop), [
                'permit_type' => SitePermit::TYPE_DTI_PERMIT,
                'permit_number' => 'DTI-2026-5STAR',
                'current_permit_id' => 0,
                'expiry_date' => now('Asia/Manila')->addMonths(8)->toDateString(),
                'dti_star_rating' => 5,
                'printed_address' => '1520 Paz St., Paco, Manila 1007',
                'permit_file' => UploadedFile::fake()->create('dti.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $evalAfterDti = $evaluator->evaluate($renovationWorkshop->fresh());
        $this->assertFalse($evalAfterDti['dti_renewal']['rating_needed']);
        $this->assertTrue($evalAfterDti['dti_renewal']['performance_bond']['required']);
        $this->assertSame('missing', $evalAfterDti['dti_renewal']['performance_bond']['status']);

        // Record Site BIR OCN & TIN (no expiry, non-gate, address checked)
        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.sites.permits.store', $renovationWorkshop), [
                'permit_type' => SitePermit::TYPE_BIR_REGISTRATION_OCN,
                'bir_ocn' => '3RC0001999111',
                'current_permit_id' => 0,
                'bir_tin' => '008-451-220-00007',
                'printed_address' => '1520 Paz St., Paco, Manila', // missing ZIP -> nonblocking warning
                'permit_file' => UploadedFile::fake()->create('bir_cor.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $bir = $renovationWorkshop->fresh()->currentPermit(SitePermit::TYPE_BIR_REGISTRATION_OCN);
        $this->assertNotNull($bir);
        $this->assertNull($bir->expiry_date);
        $this->assertSame('3RC0001999111', $bir->bir_ocn);
        $this->assertSame(SitePermit::ADDRESS_POSTAL_CODE_WARNING, $bir->address_check_status);
        $this->assertTrue($bir->isAddressCleared());

        $response = $this->get(route('permits-licenses.sites.show', ['site' => $renovationWorkshop, 'tab' => 'permits']))->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        foreach ([
            SitePermit::TYPE_BFP_FSIC => 'Certificate File',
            SitePermit::TYPE_BUILDING_INSPECTION => 'Certificate File',
            SitePermit::TYPE_BIR_REGISTRATION_OCN => 'Certificate File',
            SitePermit::TYPE_DEALER_DENR => 'Certificate File',
            SitePermit::TYPE_DEALER_HWGR => 'Certificate File',
            SitePermit::TYPE_PCO_DENR_ACCREDITATION => 'Certificate File',
            SitePermit::TYPE_CGLI_INSURANCE => 'Policy File',
            SitePermit::TYPE_PERFORMANCE_BOND => 'Policy File',
            SitePermit::TYPE_SANITARY_PERMIT => 'Permit File',
            SitePermit::TYPE_DTI_PERMIT => 'Permit File',
        ] as $permitType => $expectedLabel) {
            $this->assertSame($expectedLabel, $xpath->evaluate('normalize-space(//label[@for="permit-document-'.$permitType.'"]/text()[1])'), $permitType);
        }
    }

    public function test_material_address_discrepancy_blocks_until_confirmed_with_reason_and_reviewer(): void
    {
        Storage::fake('local');
        $uploader = User::factory()->permitsLicenses()->create(['name' => 'Uploader Officer']);
        $reviewer = User::factory()->permitsLicenses()->create(['name' => 'Reviewer Officer']);
        $company = $this->createCompany();

        $site = Site::create([
            'reference_code' => 'SITE-2026-903',
            'company_id' => $company->id,
            'operating_name' => 'Gateway Otis',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'facility_type' => Site::FACILITY_TYPE_MAIN,
            'facility_classification' => '3S',
            'has_workshop' => true,
            'project_type' => Site::PROJECT_GROUND_UP,
            'lease_reference_address' => '1520 Paz St., Paco, Manila 1007',
        ]);

        // A site edit commits after the upload request has bound its site.
        $printed = $site->lease_reference_address;
        $current = '1520 Old Otis Rd., Brgy. 831, Manila 1007';
        Site::retrieved(function (Site $bound) use ($site, $printed, $current): void {
            if ($bound->is($site) && $bound->lease_reference_address === $printed) {
                Site::whereKey($site->id)->update(['lease_reference_address' => $current]);
            }
        });

        $this->actingAs($uploader)
            ->post(route('permits-licenses.sites.permits.store', $site), [
                'permit_type' => SitePermit::TYPE_BFP_FSIC,
                'permit_number' => 'FSIC-2026-01',
                'current_permit_id' => 0,
                'expiry_date' => now('Asia/Manila')->addMonths(9)->toDateString(),
                'printed_address' => $printed,
                'permit_file' => UploadedFile::fake()->create('fsic.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $bfp = $site->currentPermit(SitePermit::TYPE_BFP_FSIC);
        $this->assertSame($current, $bfp->compared_reference_address);
        $this->assertSame(SitePermit::ADDRESS_MATERIAL_MISMATCH, $bfp->address_check_status);

        $eval = app(GreenPrerequisiteEvaluator::class)->evaluate($site->fresh());
        $this->assertSame('address_pending', $eval['items'][SitePermit::TYPE_BFP_FSIC]['status']);
        $this->assertFalse($eval['items'][SitePermit::TYPE_BFP_FSIC]['passes_gate']);

        // Reviewer confirms same site with reason
        $this->actingAs($reviewer)
            ->post(route('permits-licenses.sites.permits.confirm-address', [$site, $bfp]), [
                'reason' => 'Old Otis Rd. is the LGU legacy street label for the same leased parcel.',
            ])
            ->assertRedirect();

        $bfp->refresh();
        $this->assertSame(SitePermit::ADDRESS_CONFIRMED_SAME_SITE, $bfp->address_check_status);
        $this->assertSame($reviewer->id, $bfp->address_reviewed_by);
        $this->assertStringContainsString('legacy street label', (string) $bfp->address_review_reason);

        $evalAfter = app(GreenPrerequisiteEvaluator::class)->evaluate($site->fresh());
        $this->assertSame('valid', $evalAfter['items'][SitePermit::TYPE_BFP_FSIC]['status']);
        $this->assertTrue($evalAfter['items'][SitePermit::TYPE_BFP_FSIC]['passes_gate']);

        $repair = require database_path('migrations/2026_12_01_000002_recheck_current_site_permit_addresses.php');
        $repair->up();
        $this->assertSame($reviewer->id, $bfp->fresh()->address_reviewed_by);
        $bfp->update(['compared_reference_address' => $printed]);
        $repair->up();
        $this->assertSame(SitePermit::ADDRESS_MATERIAL_MISMATCH, $bfp->fresh()->address_check_status);
        $this->assertNull($bfp->fresh()->address_reviewed_by);
    }

    public function test_past_permit_record_dialog_and_validation_enforce_archive_rules(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $site = Site::create([
            'reference_code' => 'SITE-ARCH-001',
            'company_id' => $this->createCompany()->id,
            'operating_name' => 'Gateway Archive Site',
            'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
            'status' => 'active',
        ]);

        $tz = config('compliance.sla.timezone', 'Asia/Manila');
        $currentYear = now($tz)->year;
        $maxArchiveYear = $currentYear - 1;

        $response = $this->get(route('permits-licenses.sites.show', [$site, 'tab' => 'permits']))
            ->assertOk()
            ->assertSee('BFP Certificate')
            ->assertSee('Add Document Archive')
            ->assertSee('Save Archive')
            ->assertSee('Permit Number')
            ->assertSee('Validity Date')
            ->assertDontSee('Reference # (Optional)')
            ->assertDontSee('Validity Date (Optional)')
            ->assertSee('id="past-record-year"', false)
            ->assertSee('id="past-record-file"', false)
            ->assertSee('dd-dropzone', false);

        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new \DOMXPath($dom);

        // + Add past record button is outside <summary> and rendered on the "No previous uploads." row when empty
        $this->assertSame(0.0, $xpath->evaluate('count(//details[contains(@class,"pl-permit-history")]/summary//button[contains(normalize-space(.), "+ Add past record")])'));
        $this->assertGreaterThan(0, (int) $xpath->evaluate('count(//details[contains(@class,"pl-permit-history")]/table//tbody//div[contains(@class,"pl-permit-history-empty-row")]/button[contains(normalize-space(.), "+ Add past record")])'));

        // DENR Certificate and DENR HWGR Certificate do not render Validity Date fields
        $this->assertSame(0.0, $xpath->evaluate('count(//*[@id="permit-validity-dealer_denr_certificate"])'));
        $this->assertSame(0.0, $xpath->evaluate('count(//*[@id="permit-validity-dealer_hwgr_certificate"])'));

        // Locked Business Permit step is placed last in the lifecycle rail
        $railSteps = [];
        foreach ($xpath->query('//aside[@id="permits-lifecycle-rail"]/ul/li/@data-lifecycle-step') as $stepAttr) {
            $railSteps[] = $stepAttr->nodeValue;
        }
        $this->assertSame('business-permit', $railSteps[count($railSteps) - 1] ?? null);

        // #past-record-year is a <select> from (currentYear - 1) down to 2004
        $options = $xpath->query('//select[@id="past-record-year"]/option/@value');
        $years = [];
        foreach ($options as $opt) {
            $years[] = (int) $opt->nodeValue;
        }
        $this->assertSame($maxArchiveYear, $years[0] ?? null);
        $this->assertSame(2004, $years[count($years) - 1] ?? null);
        $this->assertNotContains($currentYear, $years);
        $this->assertNotContains(2003, $years);

        // Required attributes and Dec 31 default on validity_date and reference_number
        $this->assertSame(1.0, $xpath->evaluate('count(//input[@id="past-record-reference" and @required])'));
        $this->assertSame(1.0, $xpath->evaluate('count(//input[@id="past-record-validity" and @required and @value="'.$maxArchiveYear.'-12-31"])'));
        $this->assertSame(1.0, $xpath->evaluate('count(//select[@id="past-record-year" and @x-model="selectedYear"])'));
        $this->assertSame(1.0, $xpath->evaluate('count(//input[@id="past-record-validity" and @x-model="validityDate"])'));

        // Backend validation checks
        $storeUrl = route('permits-licenses.documents.archives.store', $site);
        $file = fn () => UploadedFile::fake()->create('bfp-2020.pdf', 20, 'application/pdf');

        $this->post($storeUrl, [
            'document_type' => SitePermit::TYPE_BFP_FSIC,
            'document_year' => $maxArchiveYear,
            'attachment' => $file(),
        ])->assertSessionHasErrors(['validity_date', 'reference_number']);

        $this->post($storeUrl, [
            'document_type' => SitePermit::TYPE_BFP_FSIC,
            'document_year' => 2003,
            'validity_date' => '2003-12-31',
            'reference_number' => 'FSIC-2003',
            'attachment' => $file(),
        ])->assertSessionHasErrors('document_year');

        $this->post($storeUrl, [
            'document_type' => SitePermit::TYPE_BFP_FSIC,
            'document_year' => $currentYear,
            'validity_date' => "{$currentYear}-12-31",
            'reference_number' => 'FSIC-CUR',
            'attachment' => $file(),
        ])->assertSessionHasErrors('document_year');

        $this->post($storeUrl, [
            'document_type' => SitePermit::TYPE_BFP_FSIC,
            'document_year' => 2004,
            'validity_date' => '2004-12-31',
            'reference_number' => 'FSIC-2004',
            'attachment' => $file(),
        ])->assertSessionHasNoErrors()->assertRedirect();
    }
}
