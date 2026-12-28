<?php

namespace Tests\Feature;

use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Models\User;
use App\Services\Dnd\DealerDevelopmentDeletion;
use App\Services\Dnd\LeaseReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LinkedLeaseOwnershipReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_source_dealer_deletion_retains_shared_lease_and_evidence_but_removes_dealer_files(): void
    {
        Storage::fake('local');
        [$source, $target] = $this->sites();
        $lease = SiteLease::create(['site_id' => $source->id, 'site_address' => 'Shared address']);
        $target->update(['current_lease_id' => $lease->id]);
        $file = $this->file(null, $lease->id, 'shared.pdf');
        $private = $this->file($source->id, null, 'dealer.pdf');
        $lease->update(['lease_contract_file_id' => $file->id]);
        $lease->priorTerms()->create(['terms' => ['lease_contract_file_id' => $file->id]]);
        $application = DealerApplication::create(['site_id' => $source->id, 'reference_code' => 'SOURCE-REVIEW']);

        app(DealerDevelopmentDeletion::class)->delete([$application->id]);

        $this->assertDatabaseMissing('sites', ['id' => $source->id]);
        $this->assertSame($lease->id, $target->fresh()->lease->id);
        $this->assertDatabaseHas('site_files', ['id' => $file->id]);
        $this->assertDatabaseMissing('site_files', ['id' => $private->id]);
        $this->assertSame(1, $lease->priorTerms()->count());
        Storage::disk('local')->assertExists($file->file_path);
        Storage::disk('local')->assertMissing($private->file_path);
    }

    public function test_deleting_the_last_dealer_retains_the_lease_and_its_history(): void
    {
        [$source] = $this->sites();
        $lease = SiteLease::create(['site_id' => $source->id]);
        $lease->priorTerms()->create(['terms' => ['start_date' => '2025-01-01']]);
        $source->delete();
        $this->assertDatabaseHas('site_leases', ['id' => $lease->id, 'site_id' => null]);
        $this->assertSame(1, $lease->priorTerms()->count());
    }

    public function test_lease_reminder_uses_surviving_dealer_after_source_is_deleted(): void
    {
        config(['compliance.features.dnd_lease_reminders' => true]);
        [$source, $target] = $this->sites();
        $owner = User::findOrFail($target->created_by);
        DealerApplication::create(['site_id' => $source->id, 'reference_code' => 'REMINDER-SOURCE']);
        $targetApplication = DealerApplication::create(['site_id' => $target->id, 'reference_code' => 'REMINDER-TARGET']);
        $lease = SiteLease::create(['site_id' => $source->id, 'end_date' => now()->addMonths(2)->toDateString()]);
        $target->update(['current_lease_id' => $lease->id]);
        $source->delete();
        $this->assertSame(1, app(LeaseReminders::class)->dispatch($owner));
        $this->assertSame($targetApplication->id, $owner->notifications()->sole()->data['dealer_application_id']);
        $this->assertSame(0, app(LeaseReminders::class)->dispatch($owner));
    }

    public function test_legacy_creation_assigns_the_current_lease_without_overwriting_an_existing_link(): void
    {
        [$source, $target] = $this->sites();
        $shared = SiteLease::create(['site_id' => $source->id]);
        $target->update(['current_lease_id' => $shared->id]);
        SiteLease::create(['site_id' => $target->id]);
        $this->assertSame($shared->id, $source->fresh()->lease->id);
        $this->assertSame($shared->id, $target->fresh()->lease->id);
    }

    public function test_changing_ownership_resets_exclusive_lease_and_returns_fresh_revisions(): void
    {
        Storage::fake('local');
        $owner = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Ownership Switch Co', 'legal_address' => '123 Main St']);
        $site = Site::create([
            'company_id' => $company->id,
            'operating_name' => 'Switch Dealer',
            'reference_code' => 'SW-001',
            'property_tenure' => Site::TENURE_LEASED,
            'facility_classification' => '3S',
            'facility_type' => 'Main Branch',
            'facility_hub' => 'Standalone',
            'lease_reference_address' => 'Old Lease Address',
            'city' => 'Makati',
            'region' => 'NCR District 1',
            'created_by' => $owner->id,
        ]);
        $application = DealerApplication::create([
            'site_id' => $site->id,
            'reference_code' => 'SW-001',
            'status' => 'incomplete',
            'created_by' => $owner->id,
        ]);
        $lease = SiteLease::create([
            'site_id' => $site->id,
            'site_address' => 'Old Lease Address',
            'city' => 'Makati',
            'region' => 'NCR District 1',
            'start_date' => '2026-01-01',
            'end_date' => '2030-12-31',
            'monthly_rent' => 50000,
        ]);
        $site->update(['current_lease_id' => $lease->id]);
        $leaseFile = $this->file($site->id, $lease->id, 'old-lease.pdf');
        $lease->update(['lease_contract_file_id' => $leaseFile->id]);

        $controller = app(DealerDevelopmentController::class);
        $revisions = (new \ReflectionMethod($controller, 'sectionRevisions'))->invoke($controller, $application->fresh(['site.lease', 'site.projectPlan.contractors']));

        $response = $this->actingAs($owner)->postJson(route('dnd.dealer-development.update', $application), [
            'payload' => json_encode([
                'submit_action' => 'progress',
                'section' => 'dealer-information',
                'section_scope' => 'dealer-information',
                'section_revision' => $revisions['dealer-information'],
                'company_id' => (string) $company->id,
                'company_name' => $company->legal_name,
                'dealer_name' => 'Switch Dealer',
                'facility_classification' => array_key_first(DealerDevelopmentController::facilityClassificationOptions()),
                'property_tenure' => Site::TENURE_OWNED,
                'confirm_tenure_reset' => true,
                'facility_type' => 'Main Branch',
                'facility_hub' => 'Standalone',
                'remarks' => '',
            ]),
        ])->assertOk()
            ->assertJsonPath('tenure_reset_applied', true)
            ->assertJsonPath('tenure_changed', true);

        $this->assertDatabaseMissing('site_leases', ['id' => $lease->id]);
        $this->assertDatabaseMissing('site_files', ['id' => $leaseFile->id]);
        Storage::disk('local')->assertMissing($leaseFile->file_path);

        $freshSite = $site->fresh();
        $this->assertSame(Site::TENURE_OWNED, $freshSite->property_tenure);
        $this->assertNull($freshSite->current_lease_id);
        $this->assertNull($freshSite->lease_reference_address);
        $this->assertNull($freshSite->city);
        $this->assertNull($freshSite->region);

        // Returned revision matches fresh post-delete database state (prevents 409 conflict on next save).
        $nextRevisions = $response->json('section_revisions');
        $postDeleteRevisions = (new \ReflectionMethod($controller, 'sectionRevisions'))
            ->invoke($controller, $application->fresh(['site.lease', 'site.projectPlan.contractors']));
        $this->assertSame($postDeleteRevisions['lease-details'], $nextRevisions['lease-details']);
        $this->assertSame($postDeleteRevisions['all'], $nextRevisions['all']);
        $this->assertNotSame($revisions['lease-details'], $nextRevisions['lease-details']);
    }

    public function test_lease_reminders_fire_once_for_12_9_6_and_3_month_milestones(): void
    {
        config()->set('compliance.features.dnd_lease_reminders', true);
        [$site] = $this->sites();
        $owner = User::findOrFail($site->created_by);
        DealerApplication::create([
            'site_id' => $site->id,
            'reference_code' => 'M-001',
            'status' => 'incomplete',
            'created_by' => $owner->id,
        ]);
        $expiry = now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay()->addMonthsNoOverflow(12);
        $lease = SiteLease::create(['site_id' => $site->id, 'end_date' => $expiry->toDateString()]);
        $site->update(['current_lease_id' => $lease->id]);
        $reminders = app(LeaseReminders::class);

        // 12 months left: advance notice fires once
        $this->assertSame(1, $reminders->dispatch($owner));
        $this->assertSame(0, $reminders->dispatch($owner));
        $this->assertSame(12, $owner->notifications()->latest()->first()->data['milestone_months']);
        $this->assertSame('info', $owner->notifications()->latest()->first()->data['severity']);

        // 9 months left: advance notice fires once
        $lease->update(['end_date' => now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay()->addMonthsNoOverflow(9)->toDateString()]);
        $this->assertSame(1, $reminders->dispatch($owner));
        $this->assertSame(0, $reminders->dispatch($owner));

        // 6 months left: expiring warning fires once
        $lease->update(['end_date' => now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay()->addMonthsNoOverflow(6)->toDateString()]);
        $this->assertSame(1, $reminders->dispatch($owner));
        $this->assertSame(0, $reminders->dispatch($owner));

        // 3 months left: expiring warning fires once
        $lease->update(['end_date' => now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay()->addMonthsNoOverflow(3)->toDateString()]);
        $this->assertSame(1, $reminders->dispatch($owner));
        $this->assertSame(0, $reminders->dispatch($owner));

        $this->assertCount(4, $owner->notifications);
    }

    private function sites(): array
    {
        $user = User::factory()->dnd()->create();
        $company = Company::create(['legal_name' => 'Lease Review Company', 'legal_address' => 'Review address']);

        return array_map(fn ($name) => Site::create(['company_id' => $company->id, 'operating_name' => $name,
            'reference_code' => $name, 'created_by' => $user->id]), ['SOURCE', 'TARGET']);
    }

    private function file(?int $site, ?int $lease, string $name): SiteFile
    {
        $path = 'dnd-sites/1/'.$name;
        Storage::disk('local')->put($path, '%PDF-1.4 review');

        return SiteFile::create(['site_id' => $site, 'site_lease_id' => $lease, 'context' => 'review',
            'original_file_name' => $name, 'file_path' => $path]);
    }
}
