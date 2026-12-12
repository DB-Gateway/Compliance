<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\Company;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\SitePrerequisiteDecision;
use App\Models\User;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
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

    public function test_pco_accreditation_can_satisfy_the_checklist_without_a_separate_pco_name(): void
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
            'expiry_date' => now('Asia/Manila')->addYear()->toDateString(),
            'pco_covered_site_confirmed' => '1',
            'permit_file' => UploadedFile::fake()->create('accreditation.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $this->assertNull($site->currentPermit($permitType)->pco_name);
        $this->assertTrue(app(GreenPrerequisiteEvaluator::class)->evaluate($site)['items'][$permitType]['passes_gate']);
        $this->get(route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']))->assertOk()
            ->assertDontSee('name="pco_name"', false)
            ->assertSee('name="pco_covered_site_confirmed"', false);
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
            'permit_file' => UploadedFile::fake()->create('inspection.txt', 1, 'text/plain'),
        ], ['Accept' => 'application/json, text/html', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('permit_file');
        $this->assertNull($site->currentPermit($type));

        $this->followingRedirects()->from($show)->post($store, [
            'permit_type' => $type,
            'permit_number' => 'INS-001',
            'permit_file' => UploadedFile::fake()->create('inspection.pdf', 100, 'application/pdf'),
        ])->assertOk()->assertSessionHasNoErrors()->assertSee('INS-001');

        $permit = $site->currentPermit($type);
        $this->assertNull($permit->expiry_date);
        Storage::disk('local')->assertExists($permit->file_path);

        $this->post($store, [
            'permit_type' => $type,
            'permit_number' => 'INS-002',
            'keep_existing_file' => '1',
        ])->assertSessionHasNoErrors();

        $updated = $site->currentPermit($type);
        $this->assertSame('INS-002', $updated->permit_number);
        $this->assertSame($permit->file_path, $updated->file_path);
    }

    public function test_denr_panel_has_one_edit_action_and_one_status_per_certificate_after_save(): void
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
        foreach ($types as $type) {
            $this->post($store, [
                'permit_type' => $type,
                'permit_number' => 'DENR-001',
                'expiry_date' => now()->addWeek()->toDateString(),
                'pco_covered_site_confirmed' => '1',
                'permit_file' => UploadedFile::fake()->create($type.'.pdf', 10, 'application/pdf'),
            ])->assertSessionHasNoErrors();
        }

        $checkPanel = function ($response, string $expectedStatus) use ($types): void {
            $doc = new \DOMDocument;
            $doc->loadHTML($response->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($doc);
            $panel = '//*[@id="section-denr"]';
            $edit = $panel.'//button[normalize-space(.)="Edit"]';
            $this->assertSame(1, $xpath->query($edit)->length);
            $this->assertSame(1, $xpath->query($edit.'/ancestor::div[contains(@class,"pl-permit-actions-end")]')->length);
            $this->assertSame(1, $xpath->query($edit.'/*[@class="ui-btn-icon"]')->length);
            foreach ($types as $type) {
                $item = $panel.'//*[@id="permit-item-'.$type.'"]';
                $group = $item.'//*[@class="pl-permit-panel-badges"]';
                $this->assertSame(1, $xpath->query($group.'/*')->length);
                $this->assertSame($type === SitePermit::TYPE_DEALER_DENR ? $expectedStatus : 'Expiring Soon',
                    trim($xpath->evaluate('string('.$group.'/*[@data-permit-item-status="'.$type.'"])')));
                foreach (['permit_number', 'expiry_date', 'permit_file'] as $name) {
                    $this->assertSame(1, $xpath->query($item.'//input[@name="'.$name.'"]')->length);
                }
                foreach (['Cancel', 'Save Changes'] as $action) {
                    $this->assertSame(1, $xpath->query($item.'//button[normalize-space(.)="'.$action.'"]/*[@class="ui-btn-icon"]')->length);
                }
            }
            $this->assertSame(1, $xpath->query($panel.'//input[@name="pco_covered_site_confirmed"]')->length);
        };

        $checkPanel($this->get($show), 'Expiring Soon');
        $saved = $this->followingRedirects()->from($show)->post($store, [
            'permit_type' => SitePermit::TYPE_DEALER_DENR,
            'permit_number' => 'DENR-002',
            'expiry_date' => now()->addYear()->toDateString(),
            'keep_existing_file' => '1',
        ]);
        $saved->assertSee('DENR-002');
        $checkPanel($saved, 'Valid');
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
            ->assertViewHas('permitStatusCounts', ['not_started' => 1, 'completed' => 0]);
        $this->get($directory.'?status=not_started')->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$existingSite->id]);

        // Permits user CAN upload baseline lease contract on existing operating site
        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.sites.permits.store', $existingSite), [
                'permit_type' => SitePermit::TYPE_LEASE_CONTRACT,
                'permit_number' => 'LEASE-CEB-001',
                'permit_file' => UploadedFile::fake()->create('lease.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->get($directory.'?stage=dnd_documents&status=in_progress')->assertOk()
            ->assertSee($existingSite->reference_code)
            ->assertSeeInOrder(['DND Documents', 'Business Permits', 'BFP Permit', 'BIR Permit', 'Other Permits']);
        $this->get($directory.'?status=completed')->assertOk()->assertDontSee($existingSite->reference_code);
        $this->get(route('permits-licenses.dashboard'))->assertOk()
            ->assertViewHas('permitStatusCounts', ['not_started' => 0, 'completed' => 0]);
        $this->get($directory.'?status=pending')->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$existingSite->id]
                && $rows->first()['entry']['progress']['DND Documents'] === 'Pending');
        $this->get($directory.'?status=in_progress')->assertOk()
            ->assertViewHas('filters', fn ($filters) => $filters['status'] === 'pending')
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('site.id')->all() === [$existingSite->id]);

        $combined = ['dealer' => $existingSite->id, 'company' => $company->id, 'search' => 'Cebu'];
        $url = fn (array $filters) => route('permits-licenses.dealer-compliance.index', $combined + $filters);
        $this->get($url(['stage' => 'sanitary', 'status' => 'not_started']))->assertOk()
            ->assertSee($existingSite->reference_code)
            ->assertViewHas('stageOptions', fn ($stages) => $stages['sanitary'] === 'Sanitary Permit' && $stages['denr'] === 'DENR')
            ->assertViewHas('statusOptions', ['not_started' => 'Not Started', 'pending' => 'Pending', 'completed' => 'Completed']);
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
                'permit_file' => UploadedFile::fake()->create('lease.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();
    }

    public function test_cgli_card_can_record_and_reverse_a_site_exception(): void
    {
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
        $this->actingAs($user)->get($show)->assertOk()
            ->assertSeeInOrder(['id="insurance-heading"', 'Set as optional — CGLI Insurance Policy', 'data-lifecycle-step="insurance"'], false)
            ->assertDontSee('id="rail-doc-cgli_insurance"', false)
            ->assertDontSee('id="rail-doc-performance_bond"', false);

        $this->put($decision, ['applicability' => 'not_applicable', 'not_applicable_reason' => 'Marked optional in the Compliance checklist.'])
            ->assertSessionHasNoErrors()->assertRedirect($show);
        $this->assertDatabaseHas('site_prerequisite_decisions', ['site_id' => $site->id, 'prerequisite_key' => $key, 'decided_by' => $user->id]);
        $this->assertSame('not_applicable', $evaluator->evaluate($site->fresh())['dti_renewal']['cgli']['status']);
        $this->assertSame('locked', $evaluator->evaluate($site->fresh())['dti_renewal']['performance_bond']['status']);
        $this->get($show)->assertOk()->assertSee('Set as required — CGLI Insurance Policy');

        $this->put($decision, ['applicability' => 'applicable'])->assertSessionHasNoErrors()->assertRedirect($show);
        $this->assertSame('missing', $evaluator->evaluate($site->fresh())['dti_renewal']['cgli']['status']);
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
            'expiry_date' => now()->addYear()->toDateString(),
            'permit_file' => UploadedFile::fake()->create('bond.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('permit_type', null, 'uploadSitePermit');

        // Upload 5-star DTI permit -> Performance Bond becomes required (missing) while outside green gate
        $this->actingAs($permitsUser)
            ->post(route('permits-licenses.sites.permits.store', $renovationWorkshop), [
                'permit_type' => SitePermit::TYPE_DTI_PERMIT,
                'permit_number' => 'DTI-2026-5STAR',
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
}
