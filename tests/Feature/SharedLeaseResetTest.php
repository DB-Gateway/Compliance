<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Models\SitePermit;
use App\Models\User;
use App\Services\DatabaseResetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SharedLeaseResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_dnd_reset_removes_shared_leases_history_and_lease_files_but_keeps_permit_sites(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        [$admin, $source, $linked, $lease, $file] = $this->sharedLease();
        $this->addPermit($linked);
        $term = $lease->priorTerms()->create(['terms' => ['lease_contract_file_id' => $file->id, 'end_date' => '2026-12-01']]);

        app(DatabaseResetService::class)->reset($admin, ['dnd'], null, null);

        $this->assertDatabaseMissing('site_leases', ['id' => $lease->id]);
        $this->assertDatabaseMissing('site_lease_terms', ['id' => $term->id]);
        $this->assertDatabaseMissing('site_files', ['id' => $file->id]);
        $this->assertDatabaseHas('sites', ['id' => $linked->id, 'current_lease_id' => null]);
        $this->assertDatabaseHas('site_permits', ['site_id' => $linked->id]);
        Storage::disk('local')->assertMissing($file->file_path);
    }

    public function test_permits_reset_preserves_a_site_linked_to_another_sites_lease(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        [$admin, $source, $linked, $lease, $file] = $this->sharedLease();
        $this->addPermit($linked);

        app(DatabaseResetService::class)->reset($admin, ['permits'], null, null);

        $this->assertDatabaseHas('sites', ['id' => $source->id]);
        $this->assertDatabaseHas('sites', ['id' => $linked->id, 'current_lease_id' => $lease->id]);
        $this->assertDatabaseHas('site_leases', ['id' => $lease->id]);
        $this->assertDatabaseHas('site_files', ['id' => $file->id]);
        Storage::disk('local')->assertExists($file->file_path);
    }

    private function addPermit(Site $site): void
    {
        $path = 'compliance-evidence/permits/test-dti.pdf';
        Storage::disk('local')->put($path, 'permit evidence');
        SitePermit::create([
            'site_id' => $site->id, 'permit_type' => SitePermit::TYPE_DTI_PERMIT,
            'file_path' => $path, 'original_file_name' => 'test-dti.pdf', 'file_sha256' => hash('sha256', 'permit evidence'),
        ]);
    }

    private function sharedLease(): array
    {
        $admin = User::factory()->admin()->create();
        $company = Company::create(['legal_name' => 'Reset Lease Company', 'legal_address' => 'Manila']);
        $source = Site::create(['company_id' => $company->id, 'operating_name' => 'Source', 'reference_code' => 'RESET-LEASE-SOURCE', 'created_by' => $admin->id, 'origin_type' => Site::ORIGIN_EXISTING_OPERATING]);
        $linked = Site::create(['company_id' => $company->id, 'operating_name' => 'Linked', 'reference_code' => 'RESET-LEASE-LINKED', 'created_by' => $admin->id, 'origin_type' => Site::ORIGIN_EXISTING_OPERATING]);
        $lease = SiteLease::create(['site_id' => $source->id]);
        $linked->update(['current_lease_id' => $lease->id]);
        $path = 'dnd-sites/'.$source->id.'/termination.pdf';
        Storage::disk('local')->put($path, 'lease evidence');
        $file = SiteFile::create(['site_lease_id' => $lease->id, 'context' => 'lease_pretermination_file_input', 'original_file_name' => 'termination.pdf', 'file_path' => $path]);
        $lease->update(['pretermination_file_id' => $file->id, 'pretermination_date' => '2026-11-01']);

        return [$admin, $source, $linked, $lease, $file];
    }
}
