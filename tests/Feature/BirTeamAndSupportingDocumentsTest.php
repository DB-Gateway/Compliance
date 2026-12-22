<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\SiteLease;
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
            ->assertSee('aria-label="All Activity"', false)
            ->assertDontSee('Lacking Documents')
            ->assertSeeInOrder(['aria-label="Submit Documents"', 'Pending documents', 'Completed documents', 'aria-label="All Activity"'], false)
            ->assertSee(route('bir.supporting-documents.index', ['status' => 'pending']))
            ->assertSee(route('bir.supporting-documents.index', ['status' => 'completed']))
            ->assertSee('View All Activity')
            ->assertSeeInOrder(['>Activity</th>', '>Type</th>', '>Activity Progress</th>'], false)
            ->assertSee('<span>BIR Documents</span>', false)
            ->assertDontSee('<span>Notifications</span>', false)
            ->assertSee('id="gw-notification-trigger"', false)
            ->assertDontSee('Create New Dealer')
            ->assertViewHas('total', 0);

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
            'section' => 'dealer-information',
            'submit_action' => 'draft',
        ])->assertOk();

        $application = DealerApplication::latest('id')->firstOrFail();

        $response = $this->actingAs($bir)->get(route('dashboard'))->assertOk();
        $response->assertViewHas('total', 0)
            ->assertDontSee('Gateway Makati BIR Sync')
            ->assertDontSee('Lease Expiry');
    }

    public function test_bir_supporting_documents_list_syncs_with_dnd_dealers_and_filters(): void
    {
        Storage::fake('local');

        $dnd = User::factory()->dnd()->create();
        $bir = User::factory()->bir()->create();

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.index'))
            ->assertOk()
            ->assertSee('<h1 class="gateway-topbar-title">BIR Documents</h1>', false)
            ->assertSee('No dealers have been created in Dealer Development yet.');

        $companyA = Company::create(['legal_name' => 'Alpha Motors Corp.', 'legal_address' => 'Cebu City']);
        $companyB = Company::create(['legal_name' => 'Beta Motors Corp.', 'legal_address' => 'Davao City']);

        $pdfBytes = "%PDF-1.4\nBIR Sync File\n%%EOF";
        $payload = json_encode([
            'submit_action' => 'draft',
            'section' => 'dealer-information',
            'company_id' => (string) $companyA->id,
            'company_name' => $companyA->legal_name,
            'dealer_name' => 'Gateway Cebu North',
            'proposed_location' => 'Mandaue City, Cebu',
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership',
            'facility_hub' => 'Standalone',
        ], JSON_THROW_ON_ERROR);

        $this->actingAs($dnd)->post(route('dnd.dealer-development.store'), [
            'payload' => $payload,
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
        SiteLease::create(['site_id' => $cebuApp->site_id, 'region' => 'Visayas']);
        Storage::disk('local')->put('test/cebu-lease.pdf', $pdfBytes);
        $cebuApp->site->files()->create([
            'context' => 'lease_contract_file_input',
            'file_path' => 'test/cebu-lease.pdf',
            'original_file_name' => 'cebu-lease.pdf',
            'mime_type' => 'application/pdf',
        ]);

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.index'))
            ->assertOk()
            ->assertSeeInOrder([
                '<th scope="col">Reference</th>',
                '<th scope="col">Dealer &amp; Company</th>',
                '<th scope="col">Status</th>',
                '<th scope="col">Document</th>',
                '<th scope="col">Last Updated</th>',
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
            ->assertSee('Gateway Cebu North')
            ->assertSee($cebuApp->reference_code)
            ->assertSee('Alpha Motors Corp.')
            ->assertSee('Financial Statement')
            ->assertDontSee('aria-label="DND Documents sections"', false)
            ->assertDontSee('section-dealer-information')
            ->assertDontSee('section-lease-details')
            ->assertDontSee('section-project-plan-billing');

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

    public function test_bir_detail_shows_and_uploads_only_the_financial_statement(): void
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

        $this->actingAs($bir)->get(route('dashboard', ['activity' => 'pending']))->assertOk()
            ->assertViewHas('total', 1)
            ->assertViewHas('pending', 1)
            ->assertSee('Pending (1)')
            ->assertSee('Completed (0)')
            ->assertViewHas('entries', fn ($rows) => $rows->sole()['updated_by'] === null)
            ->assertViewHas('entries', fn ($rows) => $rows->sole()['status'] === 'pending')
            ->assertSee('Gateway BGC Flagship');

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('Gateway BGC Flagship')
            ->assertSee('<span>1 Pending</span>', false)
            ->assertViewHas('entries', fn ($entries) => $entries->sole()['status'] === 'pending');

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.show', $application))
            ->assertOk()
            ->assertViewHas('lackingSupportingDocKeys', [CorporateDocument::TYPE_FINANCIAL_STATEMENT])
            ->assertSee('Financial Statement')
            ->assertSee('Upload File')
            ->assertDontSee('Part D. Other Documents')
            ->assertDontSee('Have all corporate documents been dispatched to the Distributor?')
            ->assertDontSee('Notice of Award')
            ->assertDontSee('Dealer Agreement')
            ->assertDontSee('Official Site Plan Blueprint')
            ->assertSee('name="files[financial_statement]"', false)
            ->assertDontSee('name="files[vat_2303]"', false)
            ->assertDontSee('name="files[sec_registration]"', false)
            ->assertDontSee('name="files[gis]"', false)
            ->assertSee('id="supporting-other-docs-upload"', false)
            ->assertSee('data-upload-state="incomplete"', false);

        // Non-Financial Statement keys are rejected
        $pdfBytes = "%PDF-1.4\nFinancial Statement 2026\n%%EOF";
        $this->actingAs($bir)
            ->post(route('bir.supporting-documents.store', $application), [
                'applicant_company_id' => $application->site->company_id,
                'files' => [
                    'vat_2303' => UploadedFile::fake()->createWithContent('vat.pdf', $pdfBytes),
                ],
            ])
            ->assertSessionHasErrors('files.vat_2303', null, 'uploadSupportingDocuments');

        // DND and Permits users cannot post to BIR Financial Statement upload
        $this->actingAs($dnd)
            ->post(route('bir.supporting-documents.store', $application), [
                'applicant_company_id' => $application->site->company_id,
                'files' => ['financial_statement' => UploadedFile::fake()->createWithContent('fs.pdf', $pdfBytes)],
            ])
            ->assertForbidden();

        $this->actingAs($permits)
            ->post(route('bir.supporting-documents.store', $application), [
                'applicant_company_id' => $application->site->company_id,
                'files' => ['financial_statement' => UploadedFile::fake()->createWithContent('fs.pdf', $pdfBytes)],
            ])
            ->assertForbidden();

        // Upload Financial Statement as BIR
        $this->actingAs($bir)
            ->post(route('bir.supporting-documents.store', $application), [
                'applicant_company_id' => $application->site->company_id,
                'files' => [
                    'financial_statement' => UploadedFile::fake()->createWithContent('fs-2026.pdf', $pdfBytes),
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('bir.supporting-documents.show', $application));
        $this->get(route('bir.supporting-documents.show', $application))->assertOk()
            ->assertSee('data-toast-variant="success"', false)
            ->assertSee('Uploaded Financial Statement (v1)');

        $document = CorporateDocument::where('company_id', $company->id)
            ->where('document_type', CorporateDocument::TYPE_FINANCIAL_STATEMENT)
            ->where('is_current', true)
            ->firstOrFail();

        $this->assertSame(1, $document->version_number);

        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('total', 1)
            ->assertViewHas('entries', fn ($rows) => $rows->sole()['status'] === 'completed')
            ->assertSee('Completed (1)')
            ->assertSee('Gateway BGC Flagship');

        $this->get(route('bir.supporting-documents.index', ['status' => 'completed']))
            ->assertOk()
            ->assertSee('Gateway BGC Flagship')
            ->assertSee($bir->name)
            ->assertViewHas('entries', fn ($entries) => $entries->sole()['status'] === 'completed');

        $this->get(route('dashboard', ['activity' => 'pending']))
            ->assertViewHas('entries', fn ($rows) => $rows->isEmpty());

        $this->get(route('bir.supporting-documents.index', ['status' => 'pending']))
            ->assertOk()
            ->assertDontSee('Gateway BGC Flagship');

        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.show', $application))
            ->assertOk()
            ->assertViewHas('lackingSupportingDocKeys', [])
            ->assertSee('On File · v1')
            ->assertSee($document->downloadName())
            ->assertSee('aria-label="View Financial Statement"', false)
            ->assertSee('aria-label="Download Financial Statement"', false)
            ->assertSee('aria-label="Replace Financial Statement"', false)
            ->assertSee('aria-label="Remove file for Financial Statement"', false)
            ->assertSee('data-bir-statement-edit', false)
            ->assertSee('data-upload-state="completed"', false);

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

        $this->actingAs($bir)->post(route('bir.supporting-documents.store', $application), [
            'applicant_company_id' => $application->site->company_id,
            'files' => ['financial_statement' => UploadedFile::fake()->createWithContent('fs-v2.pdf', $pdfBytes)],
        ])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($document->file_path);
        $this->get(route('corporate-documents.download', $document))->assertNotFound();

        $current = $company->currentApplicantDocuments($application->site->fresh())
            ->get(CorporateDocument::TYPE_FINANCIAL_STATEMENT);
        $remove = route('bir.supporting-documents.destroy', $application);
        $removeData = ['document_id' => $current->id, 'applicant_company_id' => $company->id, 'confirm' => '1'];
        $this->actingAs($permits)->delete($remove, $removeData)->assertForbidden();
        $this->actingAs($bir)->delete($remove, array_merge($removeData, ['confirm' => '0']))
            ->assertSessionHasErrors('confirm', null, 'removeSupportingDocument');
        $this->delete($remove, array_merge($removeData, ['document_id' => $document->id]))
            ->assertSessionHasErrors('document_id', null, 'removeSupportingDocument');
        $this->assertTrue($current->fresh()->is_current);
        $this->delete($remove, $removeData)->assertRedirect(route('bir.supporting-documents.show', $application));
        $this->assertFalse($current->fresh()->is_current);
        Storage::disk('local')->assertExists($current->file_path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'corporate_document_removed', 'subject_id' => $current->id]);

        $this->get(route('bir.supporting-documents.show', $application))->assertOk()
            ->assertViewHas('savedFile', null)
            ->assertViewHas('lackingSupportingDocKeys', [CorporateDocument::TYPE_FINANCIAL_STATEMENT])
            ->assertSee('Financial Statement removed');
        $this->post(route('bir.supporting-documents.store', $application), [
            'applicant_company_id' => $company->id,
            'files' => ['financial_statement' => UploadedFile::fake()->createWithContent('fs-v3.pdf', $pdfBytes)],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('corporate_documents', ['company_id' => $company->id, 'version_number' => 3, 'is_current' => true]);

        // Archived company is read-only
        $company->update(['is_active' => false]);
        $this->actingAs($bir)
            ->get(route('bir.supporting-documents.show', $application))
            ->assertOk()
            ->assertSee('aria-label="Download Financial Statement"', false)
            ->assertDontSee('data-bir-statement-edit', false)
            ->assertDontSee('name="files[financial_statement]"', false);
        $this->delete($remove, $removeData)->assertForbidden();

        $this->actingAs($bir)
            ->post(route('bir.supporting-documents.store', $application), [
                'applicant_company_id' => $application->site->company_id,
                'files' => [
                    'financial_statement' => UploadedFile::fake()->createWithContent('fs-v2.pdf', $pdfBytes),
                ],
            ])
            ->assertSessionHasErrors('files', null, 'uploadSupportingDocuments');
    }
}
