<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CorporateDocument;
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
            ->assertDontSee('aria-label="All Activity"', false)
            ->assertSee('Lacking Documents')
            ->assertSee('View DND Documents')
            ->assertSee('<span>DND Documents</span>', false)
            ->assertDontSee('<span>Notifications</span>', false)
            ->assertSee('id="gw-notification-trigger"', false)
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
            'facility_hub' => 'Standalone',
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
            ->assertSee('<h1 class="gateway-topbar-title">DND Documents</h1>', false)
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
            'facility_hub' => 'Standalone',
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
            'facility_type' => 'Satellite Dealership',
            'facility_hub' => 'Standalone',
            'section' => 'dealer-information',
            'submit_action' => 'draft',
        ])->assertOk();

        $cebuApp = DealerApplication::whereHas('site', fn ($q) => $q->where('operating_name', 'Gateway Cebu North'))->firstOrFail();

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.index'))
            ->assertOk()
            ->assertSeeInOrder([
                '<th scope="col">Reference</th>',
                '<th scope="col">Dealer &amp; Company</th>',
                '<th scope="col">Document</th>',
                '<th scope="col">Last Updated / Status</th>',
            ], false)
            ->assertSee('Gateway Cebu North')
            ->assertSee('Alpha Motors Corp.')
            ->assertSee('Gateway Davao South')
            ->assertSee('Beta Motors Corp.')
            ->assertSee('Financial Statement')
            ->assertSee('Not Started')
            ->assertDontSee('Current Stage');

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.index', ['search' => 'Cebu', 'company' => 'Alpha Motors Corp.', 'status' => 'not_started']))
            ->assertOk()
            ->assertSee('Gateway Cebu North')
            ->assertDontSee('Gateway Davao South');

        $this->get(route('bir.supporting-documents.index', ['region' => 'Visayas']))
            ->assertOk()
            ->assertSee('Gateway Cebu North')
            ->assertDontSee('Gateway Davao South');

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.show', $cebuApp))
            ->assertOk()
            ->assertSee('aria-label="DND Documents sections"', false)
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

    public function test_bir_supporting_documents_auto_focuses_part_d_with_toast_and_uploads_only_financial_statement(): void
    {
        Storage::fake('local');

        $dnd = User::factory()->dnd()->create();
        $bir = User::factory()->bir()->create();
        $permits = User::factory()->permitsLicenses()->create();

        $company = Company::create([
            'legal_name' => 'Gateway BIR Financial Corp.',
            'legal_address' => 'Taguig City',
            'document_acronym' => 'GBFC',
        ]);

        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), [
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => 'Gateway BGC Flagship',
            'proposed_location' => 'Bonifacio Global City, Taguig',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership',
            'facility_hub' => 'Standalone',
            'section' => 'dealer-information',
            'submit_action' => 'draft',
        ])->assertOk();

        $application = DealerApplication::with('site')->latest('id')->firstOrFail();
        $this->post(route('dnd.dealer-development.update', $application), [
            'payload' => json_encode([
                'submit_action' => 'progress',
                'section' => 'documents',
                'documents' => [
                    'business_plan' => ['status' => 'approved'],
                    'notice_of_award' => ['status' => 'signed_and_notarized'],
                ],
            ], JSON_THROW_ON_ERROR),
            'files' => [
                'bp_final_file_input' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nPlan\n%%EOF"),
                'noa_award_file_input' => UploadedFile::fake()->createWithContent('award.pdf', "%PDF-1.4\nAward\n%%EOF"),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('Gateway BGC Flagship')
            ->assertViewHas('entries', fn ($entries) => $entries->sole()['status'] === 'pending');

        // When Financial Statement is missing, Documents auto-opens with Part D toast + red border highlight
        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.show', $application))
            ->assertOk()
            ->assertViewHas('lackingSupportingDocKeys', [CorporateDocument::TYPE_FINANCIAL_STATEMENT])
            ->assertSee('id="bir_ro_facility_hub"', false)
            ->assertSee('Standalone')
            ->assertSeeInOrder([
                'Part D. Other Documents',
                'Have all corporate documents been dispatched to the Distributor?',
                'Part E. Dealer Agreement',
            ])
            ->assertSee('Financial Statement')
            ->assertDontSee('Official Site Plan Blueprint')
            ->assertSee('name="files[financial_statement]"', false)
            ->assertDontSee('name="files[vat_2303]"', false)
            ->assertDontSee('name="files[sec_registration]"', false)
            ->assertDontSee('name="files[gis]"', false)
            ->assertSee('aria-controls="documents-content" aria-expanded="true"', false)
            ->assertSee('aria-controls="dealer-information-content" aria-expanded="false"', false)
            ->assertSee('id="supporting-other-docs-upload"', false)
            ->assertSee('class="pl-part-toast"', false)
            ->assertSee('Lacking document:')
            ->assertSee('data-lacking-upload="financial_statement"', false);

        // Non-Financial Statement keys are rejected
        $pdfBytes = "%PDF-1.4\nFinancial Statement 2026\n%%EOF";
        $this->actingAs($bir)
            ->post(route('bir.supporting-documents.store', $application), [
                'files' => [
                    'vat_2303' => UploadedFile::fake()->createWithContent('vat.pdf', $pdfBytes),
                ],
            ])
            ->assertSessionHasErrors('files.vat_2303', null, 'uploadSupportingDocuments');

        // DND and Permits users cannot post to BIR Financial Statement upload
        $this->actingAs($dnd)
            ->post(route('bir.supporting-documents.store', $application), [
                'files' => ['financial_statement' => UploadedFile::fake()->createWithContent('fs.pdf', $pdfBytes)],
            ])
            ->assertForbidden();

        $this->actingAs($permits)
            ->post(route('bir.supporting-documents.store', $application), [
                'files' => ['financial_statement' => UploadedFile::fake()->createWithContent('fs.pdf', $pdfBytes)],
            ])
            ->assertForbidden();

        // Upload Financial Statement as BIR
        $this->actingAs($bir)
            ->post(route('bir.supporting-documents.store', $application), [
                'files' => [
                    'financial_statement' => UploadedFile::fake()->createWithContent('fs-2026.pdf', $pdfBytes),
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('bir.supporting-documents.show', $application));

        $document = CorporateDocument::where('company_id', $company->id)
            ->where('document_type', CorporateDocument::TYPE_FINANCIAL_STATEMENT)
            ->where('is_current', true)
            ->firstOrFail();

        $this->assertSame(1, $document->version_number);

        $this->get(route('bir.supporting-documents.index', ['status' => 'completed']))
            ->assertOk()
            ->assertSee('Gateway BGC Flagship')
            ->assertSee($bir->name)
            ->assertViewHas('entries', fn ($entries) => $entries->sole()['status'] === 'completed');

        $this->get(route('bir.supporting-documents.index', ['status' => 'pending']))
            ->assertOk()
            ->assertDontSee('Gateway BGC Flagship');

        // Reloading now shows On File, no lacking toast, and no lacking red border highlight
        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.show', $application))
            ->assertOk()
            ->assertViewHas('lackingSupportingDocKeys', [])
            ->assertSee('On File · v1')
            ->assertDontSee('class="pl-part-toast"', false)
            ->assertDontSee('data-lacking-upload=', false);

        // BIR can preview/download the uploaded Financial Statement
        $this->actingAs($bir)
            ->get(route('corporate-documents.download', [$document, 'preview' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertStreamedContent($pdfBytes);

        // DND edit page also sees the uploaded Financial Statement
        $this->actingAs($dnd)
            ->get(route('dnd.dealer-development.edit', $application))
            ->assertOk()
            ->assertViewHas('companyDocumentsByCompany', fn (array $map): bool => count($map[$company->id] ?? []) === 1
                && ($map[$company->id][0]['title'] ?? '') === 'Financial Statement');

        // Archived company is read-only
        $company->update(['is_active' => false]);
        $this->actingAs($bir)
            ->post(route('bir.supporting-documents.store', $application), [
                'files' => [
                    'financial_statement' => UploadedFile::fake()->createWithContent('fs-v2.pdf', $pdfBytes),
                ],
            ])
            ->assertSessionHasErrors('files', null, 'uploadSupportingDocuments');
    }
}
