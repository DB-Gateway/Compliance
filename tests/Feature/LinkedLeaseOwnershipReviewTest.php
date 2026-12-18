<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Models\User;
use App\Services\Dnd\DealerDevelopmentDeletion;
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
        $this->assertSame(1, app(\App\Services\Dnd\LeaseReminders::class)->dispatch($owner));
        $this->assertSame($targetApplication->id, $owner->notifications()->sole()->data['dealer_application_id']);
        $this->assertSame(0, app(\App\Services\Dnd\LeaseReminders::class)->dispatch($owner));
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
