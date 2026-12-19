<?php

namespace Tests\Feature;

use App\Models\{Company, DealerApplication, Site, SiteFile, SiteLease, SiteProjectPlan, User};
use App\Services\Dnd\LinkedLeases;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Models\SitePermit;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
                && $state['lease']['monthly_rent'] === '50000');
        $this->assertSame(3, SiteFile::where('site_lease_id', $lease->id)->count());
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

    public function test_closed_source_and_different_company_do_not_add_unapproved_visibility_restrictions(): void
    {
        [$user, $source, $target, $lease] = $this->fixture();
        $source->site->forceFill(['dealer_operational_status' => Site::DEALER_STATUS_CLOSED])->save();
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
        Storage::disk('local')->delete($lease->rptFile->file_path);
        foreach ([$source, $target] as $application) {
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
                'origin_type' => Site::ORIGIN_DND_PROPOSAL, 'created_by' => $user->id]);
            $apps[] = DealerApplication::create(['site_id' => $site->id, 'reference_code' => $site->reference_code,
                'status' => 'incomplete', 'created_by' => $user->id]);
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
