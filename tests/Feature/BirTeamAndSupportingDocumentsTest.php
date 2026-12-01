<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BirUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BirTeamAndSupportingDocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-28 10:00:00 Asia/Manila');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_bir_seeder_provisions_network_wide_bir_team_account(): void
    {
        config([
            'auth.admin_bootstrap_password' => 'AdminBootstrap@2026',
            'auth.bir_bootstrap_password' => 'BirBootstrap@2026',
        ]);

        $this->seed();

        $this->assertDatabaseHas('users', [
            'username' => BirUserSeeder::USERNAME,
            'email' => BirUserSeeder::EMAIL,
            'system_role' => User::ROLE_BIR,
            'department' => User::defaultDepartmentForRole(User::ROLE_BIR),
            'area_id' => null,
            'branch_id' => null,
            'account_status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_bir_dashboard_mirrors_dnd_dashboard_and_syncs_with_dnd_dealers(): void
    {
        $dnd = User::factory()->dnd()->create();
        $bir = User::factory()->bir()->create(['name' => 'BIR Officer']);

        $this->actingAs($bir)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('BIR Compliance Dashboard')
            ->assertSee('All Activity')
            ->assertSee('Lacking Documents')
            ->assertSee('View Supporting Documents')
            ->assertSee('<span>Supporting Documents</span>', false)
            ->assertDontSee('Create New Dealer')
            ->assertViewHas('workflow', fn ($data) => $data['counts']['all'] === 0);

        $company = Company::create([
            'legal_name' => 'Gateway BIR Sync Motors Corp.',
            'legal_address' => 'Makati City',
        ]);

        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), [
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => 'Gateway Makati BIR Sync',
            'proposed_location' => 'Chino Roces Ave., Makati City',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership',
            'section' => 'lease-details',
            'submit_action' => 'draft',
            'lease' => [
                'end_date' => '2026-11-28',
                'region' => 'NCR District 1',
            ],
        ])->assertOk();

        $application = DealerApplication::latest('id')->firstOrFail();

        $response = $this->actingAs($bir)->get(route('dashboard'))->assertOk();
        $workflow = $response->viewData('workflow');

        $this->assertSame(1, $workflow['counts']['applications']);
        $this->assertSame(1, $workflow['counts']['expiring']);
        $this->assertGreaterThan(0, $workflow['counts']['missing']);

        $applicationRow = $workflow['rows']->firstWhere('type', 'Dealer Application');
        $this->assertSame(route('bir.supporting-documents.show', $application), $applicationRow['url']);
        $this->assertSame('Gateway Makati BIR Sync', $applicationRow['dealer']);
        $this->assertSame('Gateway BIR Sync Motors Corp.', $applicationRow['subject']);
        $this->assertSame('NCR District 1', $applicationRow['region']);
    }

    public function test_bir_supporting_documents_list_syncs_with_dnd_dealers_and_filters(): void
    {
        Storage::fake('local');

        $dnd = User::factory()->dnd()->create();
        $bir = User::factory()->bir()->create();

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.index'))
            ->assertOk()
            ->assertSee('Supporting Documents')
            ->assertSee('No dealers have been created in Dealer Development yet.');

        $companyA = Company::create(['legal_name' => 'Alpha Motors Corp.', 'legal_address' => 'Cebu City']);
        $companyB = Company::create(['legal_name' => 'Beta Motors Corp.', 'legal_address' => 'Davao City']);

        $pdfBytes = "%PDF-1.4\nBIR Sync File\n%%EOF";
        $payload = json_encode([
            'submit_action' => 'draft',
            'section' => 'lease-details',
            'company_id' => (string) $companyA->id,
            'company_name' => $companyA->legal_name,
            'dealer_name' => 'Gateway Cebu North',
            'proposed_location' => 'Mandaue City, Cebu',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership',
            'lease' => [
                'lease_contract_file' => 'cebu-lease.pdf',
                'region' => 'Visayas',
            ],
        ], JSON_THROW_ON_ERROR);

        $this->actingAs($dnd)->post(route('dnd.dealer-development.store'), [
            'payload' => $payload,
            'files' => [
                'lease_contract_file_input' => UploadedFile::fake()->createWithContent('cebu-lease.pdf', $pdfBytes),
            ],
        ])->assertRedirect();

        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), [
            'company_id' => (string) $companyB->id,
            'company_name' => $companyB->legal_name,
            'dealer_name' => 'Gateway Davao South',
            'proposed_location' => 'Davao City',
            'facility_classification' => '2S (Service & Spare Parts)',
            'facility_type' => 'Branch Outlet',
            'section' => 'dealer-information',
            'submit_action' => 'draft',
        ])->assertOk();

        $cebuApp = DealerApplication::whereHas('site', fn ($q) => $q->where('operating_name', 'Gateway Cebu North'))->firstOrFail();

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.index'))
            ->assertOk()
            ->assertSee('Gateway Cebu North')
            ->assertSee('Alpha Motors Corp.')
            ->assertSee('Gateway Davao South')
            ->assertSee('Beta Motors Corp.');

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.index', ['search' => 'Cebu', 'company' => 'Alpha Motors Corp.']))
            ->assertOk()
            ->assertSee('Gateway Cebu North')
            ->assertDontSee('Gateway Davao South');

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.show', $cebuApp))
            ->assertOk()
            ->assertSee('Gateway Cebu North')
            ->assertSee($cebuApp->reference_code)
            ->assertSee('Dealer Information')
            ->assertSee('Documents')
            ->assertDontSee('Save and Continue');

        $leaseFile = $cebuApp->site->files()->where('context', 'lease_contract_file_input')->firstOrFail();

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.files.download', [$cebuApp, $leaseFile, 'preview' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertStreamedContent($pdfBytes);

        $davaoApp = DealerApplication::whereHas('site', fn ($q) => $q->where('operating_name', 'Gateway Davao South'))->firstOrFail();

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.files.download', [$davaoApp, $leaseFile]))
            ->assertNotFound();
    }

    public function test_bir_role_boundaries_and_admin_provisioning(): void
    {
        $bir = User::factory()->bir()->create();
        $dnd = User::factory()->dnd()->create();
        $permits = User::factory()->permitsLicenses()->create();
        $admin = User::factory()->admin()->create();

        foreach ([
            route('admin.dashboard'),
            route('admin.users.index'),
            route('dnd.dealer-development.index'),
            route('dnd.dealer-development.create'),
            route('permits-licenses.sites.index'),
            route('permits-licenses.dealer-compliance.index'),
        ] as $forbiddenUrl) {
            $this->actingAs($bir)->get($forbiddenUrl)->assertForbidden();
        }

        $this->actingAs($dnd)->get(route('bir.supporting-documents.index'))->assertForbidden();
        $this->actingAs($permits)->get(route('bir.supporting-documents.index'))->assertForbidden();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Ana BIR',
            'username' => 'ana.bir',
            'system_role' => User::ROLE_BIR,
            'department' => '',
        ])->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('temporary_credentials');

        $this->assertDatabaseHas('users', [
            'username' => 'ana.bir',
            'system_role' => User::ROLE_BIR,
            'department' => User::defaultDepartmentForRole(User::ROLE_BIR),
            'must_change_password' => true,
        ]);

        $this->actingAs($admin)->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('BIR Team');

        $this->actingAs($admin)->get(route('bir.supporting-documents.index'))->assertOk();
    }
}
