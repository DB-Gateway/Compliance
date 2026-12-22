<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Models\SitePermit;
use App\Models\SiteProjectPlan;
use App\Models\User;
use App\Services\Dnd\DocumentDirectory;
use App\Services\Dnd\LeaseDirectory;
use App\Services\Dnd\LeaseRent;
use App\Services\Dnd\LinkedLeases;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LinkedLeaseHttpReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['compliance.features.linked_leases' => true]);
    }

    public function test_linking_reuses_one_live_lease_and_its_documents_after_reload(): void
    {
        [$user, $source, $target, $lease] = $this->fixture();
        $payload = $this->selection($user, $target, $lease);
        $this->actingAs($user)->postJson(route('dnd.dealer-development.update', $target), $payload)->assertOk();
        $this->assertSame($lease->id, $target->fresh()->site->lease->id);
        $this->assertSame($lease->id, $source->fresh()->site->lease->id);
        $this->assertSame(1, SiteLease::where('id', $lease->id)->count());
        $this->assertSame('123 Shared Site', $target->fresh()->site->lease_reference_address);
        $this->get(route('dnd.dealer-development.edit', $target))->assertOk()->assertViewHas('formState',
            fn ($state) => $state['lease']['lease_contract_file'] === 'lease_contract_file.pdf'
                && $state['lease']['monthly_rent'] === '50000'
                && $state['lease']['uses_existing_lease'] === true
                && count($state['lease']['linked_dealers']) === 2);
        $this->get(route('dnd.dealer-development.edit', $source))->assertOk()->assertViewHas('formState',
            fn ($state) => $state['lease']['uses_existing_lease'] === false);
        $this->assertSame(3, SiteFile::where('site_lease_id', $lease->id)->count());
    }

    public function test_lease_overview_progress_links_open_each_dealers_application(): void
    {
        [$user, $source, $target, $lease] = $this->fixture();
        $target->site->update(['current_lease_id' => $lease->id]);
        $target->update(['status' => 'completed']);

        $response = $this->actingAs($user)->get(route('dnd.dealer-development.leases.show', $lease))->assertOk();
        foreach (['edit' => $source, 'completed' => $target] as $destination => $dealer) {
            $url = route('dnd.dealer-development.'.$destination, $dealer);
            $response->assertSee('href="'.$url.'"', false)
                ->assertSee('Dealer Development for '.$dealer->site->operating_name);
        }
    }

    public function test_pending_lease_requires_confirmation_before_switching_and_preserves_its_evidence(): void
    {
        [$user, , $target, $lease] = $this->fixture();
        $pending = SiteLease::create(['site_id' => $target->site_id, 'site_address' => 'Pending address']);
        $path = 'pending-contract.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 pending');
        $file = SiteFile::create(['site_id' => null, 'site_lease_id' => $pending->id, 'context' => 'lease_contract_file_input',
            'original_file_name' => 'pending.pdf', 'file_path' => $path, 'mime_type' => 'application/pdf']);
        $pending->update(['lease_contract_file_id' => $file->id]);
        $payload = $this->selection($user, $target->fresh(), $lease);
        $this->actingAs($user)->postJson(route('dnd.dealer-development.update', $target), $payload)->assertStatus(422);
        $this->assertSame($pending->id, $target->fresh()->site->current_lease_id);

        $payload['lease']['replace_pending_lease'] = true;
        $this->postJson(route('dnd.dealer-development.update', $target), $payload)->assertOk();
        $this->assertSame($lease->id, $target->fresh()->site->current_lease_id);
        $this->assertSame($file->id, $pending->fresh()->lease_contract_file_id);
        Storage::disk('local')->assertExists($path);
    }

    public function test_confirmation_does_not_replace_a_lease_shared_with_another_dealer(): void
    {
        [$user, $source, $target, $lease] = $this->fixture();
        $pending = SiteLease::create(['site_id' => $target->site_id, 'site_address' => 'Shared pending address']);
        $other = Site::create(['company_id' => $source->site->company_id, 'operating_name' => 'Other Dealer',
            'reference_code' => 'HTTP-OTHER', 'origin_type' => Site::ORIGIN_DND_PROPOSAL]);
        $other->update(['current_lease_id' => $pending->id]);
        $payload = $this->selection($user, $target->fresh(), $lease);
        $payload['lease']['replace_pending_lease'] = true;

        $this->actingAs($user)->postJson(route('dnd.dealer-development.update', $target), $payload)->assertStatus(422);
        $this->assertSame($pending->id, $target->fresh()->site->current_lease_id);
        $this->assertSame($pending->id, $other->fresh()->current_lease_id);
    }

    public function test_shared_lease_evidence_is_available_only_to_sites_linked_to_its_owner(): void
    {
        [, $source, $target, $lease] = $this->fixture();
        $target->site->update(['current_lease_id' => $lease->id]);
        $evaluator = app(GreenPrerequisiteEvaluator::class);
        $today = CarbonImmutable::today('Asia/Manila');

        foreach ([$source, $target] as $dealer) {
            $items = $evaluator->evaluateDndHandoff($dealer->fresh()->site, $today);
            foreach ([SitePermit::TYPE_LEASE_CONTRACT, SitePermit::TYPE_TAX_DECLARATION, SitePermit::TYPE_RPT_DOCUMENT] as $key) {
                $this->assertSame('valid', $items[$key]['status']);
            }
        }

        Storage::disk('local')->delete($lease->rptFile->file_path);
        $items = $evaluator->evaluateDndHandoff($target->fresh()->site, $today);
        $this->assertSame('missing', $items[SitePermit::TYPE_RPT_DOCUMENT]['status']);

        $foreignLease = SiteLease::create(['site_id' => $target->site_id]);
        $lease->leaseContractFile->update(['site_lease_id' => $foreignLease->id]);
        $items = $evaluator->evaluateDndHandoff($source->fresh()->site, $today);
        $this->assertSame('missing', $items[SitePermit::TYPE_LEASE_CONTRACT]['status']);
        $this->assertSame('valid', $items[SitePermit::TYPE_TAX_DECLARATION]['status']);
    }

    public function test_missing_confirmation_or_stale_selection_does_not_link(): void
    {
        [$user, , $target, $lease] = $this->fixture();
        $payload = $this->selection($user, $target, $lease);
        $payload['lease']['address_verified'] = false;
        $this->actingAs($user)->postJson(route('dnd.dealer-development.update', $target), $payload)->assertStatus(422);
        $this->assertNotSame($lease->id, $target->fresh()->site->current_lease_id);
        $payload['lease']['address_verified'] = true;
        $lease->update(['monthly_rent' => 51000]);
        $this->postJson(route('dnd.dealer-development.update', $target), $payload)->assertStatus(422);
        $this->assertNotSame($lease->id, $target->fresh()->site->current_lease_id);
    }

    public function test_directory_distinguishes_missing_address_from_site_progress(): void
    {
        [$user, , , $lease] = $this->fixture();
        $lease->update(['site_address' => null, 'city' => null, 'region' => null, 'lot_area' => null]);
        $url = route('dnd.dealer-development.leases.index');
        $this->actingAs($user)->get($url)->assertOk()
            ->assertSeeInOrder(['Site address not recorded', 'Bacoor hub', 'Site Location', 'Not Started']);
        $lease->update(['city' => 'Bacoor']);
        $this->get($url)->assertOk()->assertDontSee('Site address not recorded')
            ->assertSeeInOrder(['Bacoor', 'Bacoor hub', 'Site Location', 'Pending']);
    }

    public function test_directory_shows_applicable_rent_and_only_completed_billing_months(): void
    {
        [$user, $source, $target, $lease] = $this->fixture();
        $lease->update(['start_date' => '2026-01-01', 'end_date' => '2030-12-31', 'pretermination_date' => '2027-03-15',
            'monthly_rent' => 10000, 'annual_escalation' => 5, 'escalation_start_date' => '2027-01-01']);
        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Asia/Manila'));
        $this->actingAs($user)->get(route('dnd.dealer-development.leases.index'))->assertOk()
            ->assertSee('Lease Directory')->assertSee('Bacoor hub')->assertSee('Mar 15, 2027')
            ->assertSee('Pre-termination')->assertSee('₱10,500.00')->assertSee('₱130,500.00');
        $this->travelTo(CarbonImmutable::parse('2027-04-10 10:00', 'Asia/Manila'));
        $row = app(LeaseDirectory::class)->rows()->sole();
        $this->assertNull($row['current_rent']);
        $this->assertEquals(141000, $row['cumulative_rent']);
        $this->assertSame([], app(LinkedLeases::class)->eligible($user, $target->site));
    }

    public function test_directory_prorates_a_mid_month_increase_only_after_that_month_finishes(): void
    {
        $lease = new SiteLease(['start_date' => '2026-01-01', 'end_date' => '2027-12-31',
            'monthly_rent' => 3100, 'annual_escalation' => 10, 'escalation_start_date' => '2026-01-16']);
        $amounts = fn ($date) => LeaseRent::amounts($lease, CarbonImmutable::parse($date, 'Asia/Manila'));
        $this->assertEquals(['current_rent' => null, 'cumulative_rent' => 0], $amounts('2025-12-31'));
        $this->assertEquals(['current_rent' => 3100, 'cumulative_rent' => 0], $amounts('2026-01-15'));
        $this->assertEquals(['current_rent' => 3410, 'cumulative_rent' => 0], $amounts('2026-01-16'));
        $this->assertEquals(['current_rent' => 3410, 'cumulative_rent' => 3260], $amounts('2026-02-01'));
        $this->assertEquals(['current_rent' => 3751, 'cumulative_rent' => 40770], $amounts('2027-01-01'));
        $lease->fill(['start_date' => '2028-01-31', 'end_date' => '2028-03-30', 'annual_escalation' => null]);
        $this->assertEquals(['current_rent' => 3100, 'cumulative_rent' => 3100], $amounts('2028-02-29'));
        $this->assertEquals(['current_rent' => null, 'cumulative_rent' => 6200], $amounts('2028-03-31'));
    }

    public function test_missing_physical_document_is_not_eligible(): void
    {
        [$user, , $target, $lease] = $this->fixture();
        Storage::disk('local')->delete($lease->rptFile->file_path);
        $options = app(LinkedLeases::class)->eligible($user, $target->site);
        $this->assertNotContains((string) $lease->id, array_column($options, 'id'));
    }

    public function test_link_is_available_without_a_feature_flag(): void
    {
        [$user, , $target, $lease] = $this->fixture();
        $payload = $this->selection($user, $target, $lease);
        config(['compliance.features.linked_leases' => false]);
        $response = $this->actingAs($user)->postJson(route('dnd.dealer-development.update', $target), $payload);
        $response->assertOk();
        $this->assertSame($lease->id, $target->fresh()->site->current_lease_id);
    }

    public function test_only_active_dealers_in_the_saved_hub_can_supply_a_lease(): void
    {
        [$user, $source, $target, $lease] = $this->fixture();
        $payload = $this->selection($user, $target, $lease);
        $this->actingAs($user);
        foreach (['Otis hub', 'Standalone', null] as $hub) {
            $target->site->update(['facility_hub' => $hub]);
            $this->getJson(route('dnd.dealer-development.leases.eligible', $target))->assertExactJson(['leases' => []]);
            $this->postJson(route('dnd.dealer-development.update', $target), $payload)
                ->assertJsonValidationErrors('lease.existing_lease_id');
            $this->postJson(route('dnd.dealer-development.update', $target), $payload + ['facility_hub' => 'Bacoor hub'])
                ->assertJsonValidationErrors('lease.existing_lease_id');
        }
        $target->site->update(['facility_hub' => 'Bacoor hub']);
        $source->site->forceFill(['dealer_operational_status' => Site::DEALER_STATUS_CLOSED])->save();
        $this->getJson(route('dnd.dealer-development.leases.eligible', $target))->assertExactJson(['leases' => []]);
        $this->postJson(route('dnd.dealer-development.update', $target), $payload)->assertJsonValidationErrors('lease.existing_lease_id');
        $this->assertNull($target->site->fresh()->current_lease_id);
        $this->assertTrue(app(LeaseDirectory::class)->rows()->isEmpty());
        $this->assertSame([], app(LeaseDirectory::class)->statusCounts());
        $this->assertSame($lease->id, $source->site->fresh()->current_lease_id);
    }

    public function test_standalone_is_not_a_shared_hub_and_incomplete_or_expired_terms_cannot_be_linked(): void
    {
        [$user, $source, $target, $lease] = $this->fixture();
        $url = route('dnd.dealer-development.leases.eligible', $target);
        $payload = $this->selection($user, $target, $lease);
        $source->site->update(['facility_hub' => 'Standalone']);
        $target->site->update(['facility_hub' => 'Standalone']);
        $this->actingAs($user)->getJson($url)->assertExactJson(['leases' => []]);
        $this->postJson(route('dnd.dealer-development.update', $target), $payload)
            ->assertJsonValidationErrors('lease.existing_lease_id');

        $source->site->update(['facility_hub' => 'Bacoor hub']);
        $target->site->update(['facility_hub' => 'Bacoor hub']);
        foreach ([['monthly_rent' => 0], ['monthly_rent' => 50000, 'end_date' => now()->subDay()]] as $changes) {
            $lease->update($changes);
            $payload['lease']['lease_revision'] = app(LinkedLeases::class)->revision($lease->fresh());
            $this->getJson($url)->assertExactJson(['leases' => []]);
            $this->postJson(route('dnd.dealer-development.update', $target), $payload)
                ->assertJsonValidationErrors('lease.existing_lease_id');
        }
        $this->assertNull($target->site->fresh()->current_lease_id);
    }

    public function test_picker_groups_active_dealers_and_shows_the_hub_without_company_names(): void
    {
        [$user, $source, $target, $lease] = $this->fixture();
        $other = Site::create(['company_id' => $source->site->company_id, 'operating_name' => 'Another Dealer',
            'facility_hub' => 'Bacoor hub', 'current_lease_id' => $lease->id, 'reference_code' => 'HTTP-3',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL, 'created_by' => $user->id]);
        DealerApplication::create(['site_id' => $other->id, 'reference_code' => 'HTTP-3',
            'status' => 'incomplete', 'created_by' => $user->id]);
        $this->actingAs($user)->getJson(route('dnd.dealer-development.leases.eligible', $target))
            ->assertOk()->assertJsonCount(1, 'leases')->assertJsonMissingPath('leases.0.company')
            ->assertJsonPath('leases.0.facility_hub', 'Bacoor hub')
            ->assertJsonPath('leases.0.dealer', 'Another Dealer, Source Dealer')
            ->assertJsonPath('leases.0.reference', 'HTTP-3, HTTP-1');
        $this->get(route('dnd.dealer-development.edit', $target))->assertOk()
            ->assertSee('x-show="isStandaloneFacility"', false)
            ->assertDontSee('Shared with')
            ->assertSeeInOrder(['Search eligible leases', 'Remaining validity', 'Dealer/s', 'Facility Hub', 'Site Address', 'Validity'])
            ->assertDontSee('lease-filter-company')->assertDontSee('lease-filter-region')->assertDontSee('option.company');
    }

    public function test_picker_and_directory_follow_the_remaining_active_dealer_after_closure(): void
    {
        [$user, $source, $target, $lease] = $this->fixture();
        $remaining = Site::create(['company_id' => $source->site->company_id, 'operating_name' => 'Remaining Dealer',
            'facility_hub' => 'Otis hub', 'current_lease_id' => $lease->id, 'reference_code' => 'HTTP-3',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL, 'created_by' => $user->id]);
        $application = DealerApplication::create(['site_id' => $remaining->id, 'reference_code' => 'HTTP-3',
            'status' => 'incomplete', 'created_by' => $user->id]);
        $url = route('dnd.dealer-development.leases.eligible', $target);
        $this->actingAs($user)->getJson($url)->assertJsonCount(1, 'leases.0.linked_dealers')
            ->assertJsonPath('leases.0.dealer', 'Source Dealer');
        $source->site->forceFill(['dealer_operational_status' => Site::DEALER_STATUS_CLOSED])->save();
        $this->getJson($url)->assertExactJson(['leases' => []]);
        $remaining->update(['facility_hub' => 'Bacoor hub']);
        $this->getJson($url)->assertJsonCount(1, 'leases')->assertJsonPath('leases.0.dealer', 'Remaining Dealer')
            ->assertJsonPath('leases.0.reference', 'HTTP-3')->assertJsonCount(1, 'leases.0.linked_dealers')
            ->assertJsonCount(1, 'leases.0.shared_lease_dealers')
            ->assertJsonPath('leases.0.shared_lease_dealers.0.name', 'Remaining Dealer');
        $this->get(route('dnd.dealer-development.leases.index'))->assertOk()->assertSee('Remaining Dealer')->assertDontSee('Source Dealer');
        $this->assertSame(['Active' => 1], app(LeaseDirectory::class)->statusCounts());
        $this->get(route('dnd.dealer-development.leases.show', $lease))->assertOk()
            ->assertViewHas('dealerApplicationId', $application->id)
            ->assertSeeInOrder(['Lease Overview', 'Remaining Dealer', 'Source Dealer', 'Closed', 'Shared Lease Review', 'Dealer Development', 'Pending'])
            ->assertSee('href="'.route('dnd.dealer-development.edit', $application).'"', false)
            ->assertDontSee('href="'.route('dnd.dealer-development.edit', $source), false)
            ->assertDontSee('Dealer Development for Source Dealer')
            ->assertViewHas('formState', fn ($state) => $state['lease']['is_shared']
                && array_column($state['lease']['linked_dealers'], 'name') === ['Remaining Dealer']
                && array_column($state['lease']['shared_lease_dealers'], 'name') === ['Remaining Dealer']);
        $company = Company::create(['legal_name' => 'Other Authorized Company', 'legal_address' => 'Other address']);
        $target->site->update(['company_id' => $company->id]);
        $payload = $this->selection($user, $target->fresh(), $lease);
        $this->actingAs($user)->postJson(route('dnd.dealer-development.update', $target), $payload)->assertOk();
        $this->assertSame($company->id, $target->fresh()->site->company_id);
        $this->assertSame($lease->id, $target->fresh()->site->current_lease_id);
        $this->assertSame(Site::DEALER_STATUS_CLOSED, $source->fresh()->site->dealer_operational_status);
    }

    public function test_other_departments_cannot_list_or_link_dnd_leases(): void
    {
        [, , $target, $lease] = $this->fixture();
        $this->actingAs(User::factory()->bir()->create())
            ->getJson(route('dnd.dealer-development.leases.eligible', $target))->assertForbidden();
        $this->postJson(route('dnd.dealer-development.update', $target), [
            'section' => 'lease-details', 'submit_action' => 'progress',
            'lease' => ['lease_source' => 'existing', 'existing_lease_id' => $lease->id, 'address_verified' => true],
        ])->assertForbidden();
        $this->assertNull($target->fresh()->site->current_lease_id);
    }

    public function test_shared_edit_requires_confirmation_and_updates_all_addresses(): void
    {
        [$user, $source, $target, $lease] = $this->fixture();
        $target->site->update(['current_lease_id' => $lease->id]);
        $payload = ['section' => 'lease-details', 'submit_action' => 'progress', 'lease' => [
            'monthly_rent' => '55000', 'site_address' => 'Changed Shared Address',
            'lease_revision' => app(LinkedLeases::class)->revision($lease->fresh()),
        ]];
        $this->actingAs($user)->postJson(route('dnd.dealer-development.update', $target), $payload)->assertStatus(422);
        $this->assertSame('50000.00', $lease->fresh()->monthly_rent);
        $payload['lease']['shared_lease_confirmed'] = true;
        $this->postJson(route('dnd.dealer-development.update', $target), $payload)->assertOk();
        $this->assertSame('55000.00', $source->fresh()->site->lease->monthly_rent);
        $this->assertSame('Changed Shared Address', $source->fresh()->site->lease_reference_address);
        $this->assertSame('Changed Shared Address', $target->fresh()->site->lease_reference_address);
    }

    public function test_replacing_and_removing_shared_lease_upload_updates_both_directories(): void
    {
        [$user, $source, $target, $lease] = $this->fixture();
        $target->site->update(['current_lease_id' => $lease->id]);
        $directory = app(DocumentDirectory::class);
        $url = route('dnd.dealer-development.update', $target);
        $old = $lease->taxDeclarationFile;
        $disk = Storage::disk('local');
        $payload = fn () => ['section' => 'lease-details', 'submit_action' => 'progress', 'lease' => [
            'shared_lease_confirmed' => true,
            'lease_revision' => app(LinkedLeases::class)->revision($lease->refresh()),
        ]];
        $this->actingAs($user)->post($url, [
            'payload' => json_encode($payload()),
            'files' => ['tax_declaration_file_input' => UploadedFile::fake()
                ->createWithContent('replacement-tax.pdf', "%PDF-1.4\nDocument\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();
        $new = $lease->refresh()->taxDeclarationFile;
        $disk->assertMissing($old->file_path);
        $disk->assertExists($new->file_path);
        foreach ([$source, $target] as $dealer) {
            $names = $directory->files($dealer->fresh())->pluck('file_name');
            $this->assertContains('replacement-tax.pdf', $names);
            $this->assertNotContains($old->original_file_name, $names);
        }

        $remove = $payload();
        $remove['lease']['tax_declaration_file'] = '';
        $this->postJson($url, $remove)->assertOk();
        $this->assertNull($lease->refresh()->tax_declaration_file_id);
        $disk->assertMissing($new->file_path);
        foreach ([$source, $target] as $dealer) {
            $this->assertNotContains('replacement-tax.pdf', $directory->files($dealer->fresh())->pluck('file_name'));
        }
    }

    public function test_replacing_and_removing_project_upload_cleans_storage_and_directory(): void
    {
        [$user, $dealer] = $this->fixture();
        $directory = app(DocumentDirectory::class);
        $plan = $dealer->site->projectPlan;
        $url = route('dnd.dealer-development.update', $dealer);
        $payload = ['section' => 'project-plan-billing', 'submit_action' => 'progress'];
        $upload = fn (string $name) => $this->post($url, [
            'payload' => json_encode($payload),
            'files' => ['pp_ocular_inspection_report_input' => UploadedFile::fake()
                ->createWithContent($name, "%PDF-1.4\nDocument\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->actingAs($user);
        $upload('old-ocular.pdf');
        $old = $plan->refresh()->ocularInspectionReportFile;
        $upload('new-ocular.pdf');
        $current = $plan->refresh()->ocularInspectionReportFile;
        Storage::disk('local')->assertMissing($old->file_path);
        $names = $directory->files($dealer->fresh())->pluck('file_name');
        $this->assertContains('new-ocular.pdf', $names);
        $this->assertNotContains('old-ocular.pdf', $names);

        $this->postJson($url, $payload + ['project_plan' => ['ocular_inspection_report_file' => '']])->assertOk();
        $this->assertNull($plan->refresh()->ocular_inspection_report_file_id);
        Storage::disk('local')->assertMissing($current->file_path);
        $this->assertNotContains('new-ocular.pdf', $directory->files($dealer->fresh())->pluck('file_name'));
    }

    public function test_removed_file_used_by_a_submitted_checklist_is_hidden_from_the_directory(): void
    {
        [$user, $dealer, , $lease] = $this->fixture();
        $old = $lease->taxDeclarationFile;
        $application = $dealer->site->businessPermitApplications()->create([
            'application_reference' => 'BP-SNAPSHOT-1', 'permit_year' => now()->year, 'status' => 'submitted',
        ]);
        $application->submissions()->create([
            'submission_number' => 1,
            'submitted_at' => now(),
            'checklist_snapshot' => ['items' => [SitePermit::TYPE_TAX_DECLARATION => ['dnd_file' => [
                'id' => $old->id, 'file_path' => $old->file_path,
            ]]]],
        ]);

        $this->actingAs($user)->postJson(route('dnd.dealer-development.update', $dealer), [
            'section' => 'lease-details', 'submit_action' => 'progress',
            'lease' => ['tax_declaration_file' => ''],
        ])->assertOk();

        $this->assertNull($lease->refresh()->tax_declaration_file_id);
        $this->assertModelExists($old);
        Storage::disk('local')->assertExists($old->file_path);
        $names = app(DocumentDirectory::class)->files($dealer->fresh())->pluck('file_name');
        $this->assertNotContains($old->original_file_name, $names);
    }

    public function test_explicit_save_replaces_only_the_selected_dealers_shared_lease(): void
    {
        [$user, $source, $target, $lease] = $this->fixture();
        $target->site->update(['current_lease_id' => $lease->id]);
        $url = route('dnd.dealer-development.update', $source);
        $payload = ['section' => 'lease-details', 'submit_action' => 'progress', 'lease' => [
            'lease_source' => 'new', 'replace_shared_lease' => true,
            'lease_revision' => app(LinkedLeases::class)->revision($lease),
            'site_address' => 'Separate Address', 'city' => $lease->city, 'region' => $lease->region,
            'lot_area' => '100', 'start_date' => '2026-12-01', 'end_date' => '2030-12-01', 'monthly_rent' => '60000',
        ]];
        $this->actingAs($user)->postJson($url, $payload)->assertJsonValidationErrors('lease.lease_source');
        $this->assertEquals($lease->id, $source->fresh()->site->current_lease_id);

        $payload['submit_action'] = 'continue';
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('lease_after_save.is_shared', false);
        $newLease = $source->fresh()->site->lease;
        $this->assertNotSame($lease->id, $newLease->id);
        $this->assertSame('Separate Address', $newLease->site_address);
        $this->assertNull($newLease->lease_contract_file_id);
        $remainingLease = $target->fresh()->site->lease;
        $this->assertSame($lease->id, $remainingLease->id);
        $this->assertSame($lease->site_address, $remainingLease->site_address);
        $this->assertSame($lease->lease_contract_file_id, $remainingLease->lease_contract_file_id);
    }

    public function test_stale_shared_edit_cannot_overwrite_a_newer_lease(): void
    {
        [$user, , $target, $lease] = $this->fixture();
        $target->site->update(['current_lease_id' => $lease->id]);
        $revision = app(LinkedLeases::class)->revision($lease->fresh());
        $lease->update(['monthly_rent' => 53000]);
        $this->actingAs($user)->postJson(route('dnd.dealer-development.update', $target), [
            'section' => 'lease-details', 'submit_action' => 'progress', 'lease' => [
                'monthly_rent' => '59000', 'lease_revision' => $revision, 'shared_lease_confirmed' => true,
            ],
        ])->assertStatus(422);
        $this->assertSame('53000.00', $lease->fresh()->monthly_rent);
    }

    public function test_nonlease_save_cannot_mutate_shared_lease_or_its_address_projection(): void
    {
        [$user, , $target, $lease] = $this->fixture();
        $target->site->update(['current_lease_id' => $lease->id, 'lease_reference_address' => $lease->site_address]);
        $response = $this->actingAs($user)->postJson(route('dnd.dealer-development.update', $target), [
            'section' => 'dealer-information', 'submit_action' => 'progress', 'remarks' => 'Independent dealer note',
            'lease' => ['monthly_rent' => '99999', 'site_address' => 'Injected unrelated address'],
        ]);
        $this->assertContains($response->status(), [200, 422, 403]);
        $this->assertSame('50000.00', $lease->fresh()->monthly_rent);
        $this->assertSame('123 Shared Site', $target->fresh()->site->lease_reference_address);
    }

    public function test_shared_lease_with_missing_evidence_is_incomplete_for_both_dealers(): void
    {
        [$user, $source, $target, $lease] = $this->fixture();
        $target->site->update(['current_lease_id' => $lease->id]);
        $entries = $this->actingAs($user)->get(route('dnd.dealer-development.index'))->assertOk()->viewData('entries');
        foreach ([$source, $target] as $application) {
            $this->assertTrue($entries->firstWhere('dealer_application_id', $application->id)['state']['lease']['primary_documents_available']);
        }
        Storage::disk('local')->delete($lease->rptFile->file_path);
        $entries = $this->get(route('dnd.dealer-development.index'))->assertOk()->viewData('entries');
        foreach ([$source, $target] as $application) {
            $this->assertFalse($entries->firstWhere('dealer_application_id', $application->id)['state']['lease']['primary_documents_available']);
            $this->actingAs($user)->get(route('dnd.dealer-development.edit', $application))->assertOk()
                ->assertViewHas('savedCompleteSections', fn ($sections) => ! in_array('lease-details', $sections, true));
        }
    }

    public function test_closed_dealer_shared_edit_retains_revision_and_confirmation_safeguards(): void
    {
        [$user, , $target, $lease] = $this->fixture();
        config(['compliance.features.dealer_operational_status' => true]);
        $target->site->forceFill(['current_lease_id' => $lease->id, 'dealer_operational_status' => Site::DEALER_STATUS_CLOSED])->save();
        $payload = ['section' => 'lease-details', 'submit_action' => 'progress', 'lease' => [
            'monthly_rent' => '56000', 'lease_revision' => app(LinkedLeases::class)->revision($lease->fresh()),
        ]];
        $this->actingAs($user)->postJson(route('dnd.dealer-development.update', $target), $payload)->assertStatus(422);
        $payload['lease']['shared_lease_confirmed'] = true;
        $this->postJson(route('dnd.dealer-development.update', $target), $payload)->assertOk();
        $this->assertSame('56000.00', $lease->fresh()->monthly_rent);
        $this->assertSame(Site::DEALER_STATUS_CLOSED, $target->fresh()->site->dealer_operational_status);
    }

    public function test_permits_downloads_current_shared_evidence_and_rejects_unrelated_lease_files(): void
    {
        [, $source, $target, $lease] = $this->fixture();
        $source->site->update(['origin_type' => Site::ORIGIN_EXISTING_OPERATING]);
        $target->site->update(['origin_type' => Site::ORIGIN_EXISTING_OPERATING, 'current_lease_id' => $lease->id]);
        $this->actingAs(User::factory()->permitsLicenses()->create());
        foreach ([$source->site, $target->site] as $site) {
            $this->get(route('permits-licenses.sites.files.download', [$site, $lease->leaseContractFile, 'preview' => 1]))->assertOk();
        }
        $target->site->update(['current_lease_id' => null]);
        $this->get(route('permits-licenses.sites.files.download', [$target->site, $lease->leaseContractFile]))->assertNotFound();
    }

    private function selection(User $user, DealerApplication $target, SiteLease $lease): array
    {
        $options = app(LinkedLeases::class)->eligible($user, $target->site);
        $option = collect($options)->firstWhere('id', (string) $lease->id);
        $this->assertNotNull($option, 'Fixture lease should be eligible.');

        return ['section' => 'lease-details', 'submit_action' => 'progress', 'lease' => [
            'lease_source' => 'existing', 'existing_lease_id' => (string) $lease->id,
            'address_verified' => true, 'lease_revision' => $option['revision'],
        ]];
    }

    private function fixture(): array
    {
        $user = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Shared Lease Review', 'legal_address' => 'Review Address']);
        $apps = [];
        foreach (['Source Dealer', 'Target Dealer'] as $index => $name) {
            $site = Site::create(['company_id' => $company->id, 'operating_name' => $name, 'reference_code' => 'HTTP-'.($index + 1),
                'facility_hub' => 'Bacoor hub', 'origin_type' => Site::ORIGIN_DND_PROPOSAL, 'created_by' => $user->id]);
            $awardPath = 'dnd-sites/'.$site->id.'/award.pdf';
            Storage::disk('local')->put($awardPath, '%PDF-1.4 test');
            $award = $site->files()->create([
                'context' => 'noa_award_file_input', 'original_file_name' => 'award.pdf', 'file_path' => $awardPath,
            ]);
            $planPath = 'dnd-sites/'.$site->id.'/plan.pdf';
            Storage::disk('local')->put($planPath, '%PDF-1.4 plan');
            $plan = $site->files()->create([
                'context' => 'bp_final_file_input', 'original_file_name' => 'plan.pdf', 'file_path' => $planPath,
            ]);
            $apps[] = DealerApplication::create(['site_id' => $site->id, 'reference_code' => $site->reference_code,
                'bp_status' => 'approved', 'bp_file_id' => $plan->id,
                'status' => 'incomplete', 'created_by' => $user->id, 'noa_status' => 'signed_and_notarized', 'noa_file_id' => $award->id]);
            SiteProjectPlan::create(['site_id' => $site->id]);
        }
        $lease = SiteLease::create(['site_id' => $apps[0]->site_id, 'site_address' => '123 Shared Site', 'city' => 'Cebu',
            'region' => 'Visayas', 'lot_area' => 1500, 'start_date' => now()->subYear()->toDateString(),
            'end_date' => now()->addYears(3)->toDateString(), 'monthly_rent' => 50000,
            'annual_escalation' => 5, 'escalation_start_date' => now()->toDateString()]);
        foreach (['lease_contract_file', 'tax_declaration_file', 'rpt_file'] as $field) {
            $path = 'dnd-sites/'.$apps[0]->site_id.'/'.$field.'.pdf';
            Storage::disk('local')->put($path, '%PDF-1.4 test');
            $file = SiteFile::create(['site_id' => null, 'site_lease_id' => $lease->id, 'context' => $field.'_input',
                'original_file_name' => $field.'.pdf', 'file_path' => $path, 'mime_type' => 'application/pdf']);
            $lease->update([$field.'_id' => $file->id]);
        }

        return [$user, $apps[0]->fresh(), $apps[1]->fresh(), $lease->fresh()];
    }
}
