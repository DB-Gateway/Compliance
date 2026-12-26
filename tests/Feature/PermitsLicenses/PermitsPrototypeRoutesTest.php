<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\CompanyDocumentRosterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PermitsPrototypeRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_gfmc_certificate_is_listed_only_with_its_private_pdf_and_serves_the_same_bytes_for_both_actions(): void
    {
        Storage::fake('local');
        $company = Company::create(['legal_name' => 'Gateway Fairview Motors Corp.', 'legal_address' => 'Quezon City', 'document_acronym' => 'GFMC']);
        $url = route('permits-licenses.company-documents.secretary-certificate');
        $index = route('permits-licenses.company-documents.index');
        $this->get($url)->assertRedirect(route('login'));
        $dnd = User::factory()->dnd()->create();
        $this->actingAs($dnd)->get($url)->assertNotFound();
        $this->actingAs(User::factory()->permitsLicenses()->create())->get($url)->assertNotFound();

        $bytes = "%PDF-1.4\nTest certificate\n%%EOF";
        $this->post(route('permits-licenses.company-documents.store', $company), [
            'document_type' => 'secretary_certificate',
            'document_file' => UploadedFile::fake()->createWithContent('unstructured.pdf', $bytes),
        ])->assertSessionHasNoErrors()->assertRedirect(route('permits-licenses.company-documents.show', $company));

        $document = CorporateDocument::sole();
        $name = 'GFMC_Secretary-Certificate_'.now('Asia/Manila')->toDateString().'_v01.pdf';
        $this->assertSame($name, basename($document->file_path));
        $this->assertSame('unstructured.pdf', $document->original_file_name);
        $folders = $this->get($index)->assertOk()
            ->assertSee('id="viewCurrentFileDialog"', false)->viewData('folders');
        $this->get(route('permits-licenses.company-documents.show', $company))->assertOk()
            ->assertSee('id="viewCurrentFileDialog"', false)
            ->assertSee("dispatch('company-document-preview'", false)
            ->assertSee('class="dr-pdf-frame"', false)
            ->assertSeeInOrder(['Cancel', 'printUploadedFile()', 'downloadUploadedFile()'])
            ->assertSee($document->downloadName());
        $this->assertSame([], collect($folders)->sole()['files']);
        $file = [
            'preview_url' => route('corporate-documents.download', [$document, 'preview' => 1]),
            'download_url' => route('corporate-documents.download', $document),
        ];
        $preview = $this->get($file['preview_url'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $preview->headers->get('Content-Disposition'));
        $preview->assertStreamedContent($bytes);
        $this->get($file['download_url'])->assertDownload($name)->assertStreamedContent($bytes);
        $this->get($url)->assertOk()->assertStreamedContent($bytes);
        $company->update(['is_active' => false]);
        $this->post(route('permits-licenses.company-documents.store', $company), [
            'document_type' => 'secretary_certificate',
            'document_file' => UploadedFile::fake()->createWithContent('again.pdf', $bytes),
        ])->assertSessionHasErrors('company_id', null, 'uploadCorporateDocument');
        $this->assertSame(1, CorporateDocument::count());
        $this->actingAs($dnd)->get($file['download_url'])->assertDownload($name)->assertStreamedContent($bytes);
        $this->get($file['preview_url'])->assertOk()->assertStreamedContent($bytes);
        $folder = collect($this->get($index)->assertOk()->viewData('folders'))->sole();
        $this->assertSame([$name], array_column($folder['files'], 'file_name'));
        $this->assertSame(['corporate', 'business_local', 'dti_insurance', 'bir_denr'], array_column($folder['categories'], 'key'));
        $this->get($folder['details_url'])->assertOk()->assertSee($name)->assertDontSee('Upload document');

        config(['compliance.features.permits_licenses' => false]);
        $this->get($url)->assertNotFound();
    }

    public function test_real_roster_has_five_empty_folders_before_any_uploads(): void
    {
        $legacy = Company::create(['legal_name' => 'Gatewayfairview Motors Corp. Mantrade Corp.',
            'legal_address' => 'Fairview', 'document_acronym' => 'GFMC']);
        $this->seed(CompanyDocumentRosterSeeder::class);
        $this->assertSame('Gateway Fairview Motors Corp.', $legacy->refresh()->legal_name);
        $this->seed(CompanyDocumentRosterSeeder::class);
        $folders = collect($this->actingAs(User::factory()->permitsLicenses()->create())
            ->get(route('permits-licenses.company-documents.index'))->assertOk()->viewData('folders'));
        $this->assertEqualsCanonicalizing([
            'Gateway Motors (Cebu) Inc. (GMCI)', 'MG Gateway Mantrade Corp. (MGGMC)',
            'MG Gateway South Corp. (MGGSC)', 'Gateway Fairview Motors Corp. (GFMC)', 'Autowelt Inc.',
        ], $folders->pluck('name')->all());
        $this->assertEmpty($folders->pluck('files')->flatten());
    }

    public function test_empty_account_has_no_fixture_dealers_or_renewals(): void
    {
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $this->assertSame(url('/permits-licenses'), route('permits-licenses.dealer-compliance.index'));
        $this->get('/permits-licenses/dealer-compliance?status=completed')
            ->assertRedirect('/permits-licenses?status=completed');
        $dashboard = route('permits-licenses.dashboard');
        $this->get(route('permits-licenses.dealer-compliance.index'))
            ->assertRedirect($dashboard)
            ->assertSessionHas('permits_entry_blocked', true);
        $this->get($dashboard)->assertOk()
            ->assertSee('data-toast-variant="warning"', false)
            ->assertSee('No dealerships are available to start permit work.')
            ->assertDontSee('Permits Progress')
            ->assertDontSee('Gateway MG Otis Manila');
        $this->get($dashboard)->assertOk()->assertDontSee('No dealerships are available to start permit work.');
        $this->get(route('permits-licenses.renewals.index'))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->isEmpty());
        $this->get('/permits-licenses/dealer-compliance/dlr-mg-otis')->assertNotFound();
        $this->get('/permits-licenses/renewals/rnw-sf-fsic-2027')->assertNotFound();
    }

    public function test_permits_and_admin_users_can_view_the_live_workspace_with_four_item_menu(): void
    {
        $permitsUser = User::factory()->permitsLicenses()->create();

        $company = Company::create(['legal_name' => 'Registered Company', 'legal_address' => 'Cebu City']);
        Site::create([
            'reference_code' => 'SITE-TEST-001',
            'company_id' => $company->id,
            'operating_name' => 'Gateway Cebu Test',
        ]);
        $routes = [
            route('dashboard') => 'Recent Activity',
            route('permits-licenses.dashboard') => 'Recent Activity',
            route('permits-licenses.company-documents.index') => 'Document file manager',
            route('permits-licenses.company-documents.show', $company) => 'Registered Company',
            route('permits-licenses.dealer-compliance.index') => 'In-Scope Dealerships',
            route('permits-licenses.renewals.index') => 'Permits Directory',
        ];

        foreach ($routes as $url => $expectedText) {
            $this->actingAs($permitsUser)
                ->get($url)
                ->assertOk()
                ->assertSee($expectedText)
                ->assertDontSee('Back to Renewals')
                ->assertDontSee('pl-proto-bar', false)
                ->assertDontSee('Fixture data controls', false)
                ->assertSee('<span>Dashboard</span>', false)
                ->assertSee('<span>Permits</span>', false)
                ->assertSee('<span>Renewals</span>', false)
                ->assertSee('<span>Documents</span>', false);
        }

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.company-documents.index'))
            ->assertOk()
            ->assertSee('Registered Company')
            ->assertDontSee('MG Gateway Mantrade Corp.')
            ->assertSee('aria-label="Company folders"', false)
            ->assertSee('aria-label="View options"', false)
            ->assertSee('id="pl-fm-search"', false)
            ->assertSee('id="pl-fm-expiry"', false)
            ->assertDontSee('id="pl-fm-category"', false)
            ->assertSee('id="pl-fm-sort"', false)
            ->assertDontSee('Active Companies')
            ->assertDontSee('Preview empty registry state');

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.dealer-compliance.index', ['search' => 'Cebu']))
            ->assertOk()
            ->assertSee('Permits Progress')
            ->assertSee('name="status"', false)
            ->assertSee('Gateway Cebu Test')
            ->assertViewHas('filters', fn (array $filters) => $filters['search'] === 'Cebu')
            ->assertSeeInOrder(['href="'.route('permits-licenses.dealer-compliance.index').'"', '<span>Permits</span>'], false);

        $this->get(route('permits-licenses.dealer-compliance.index', ['search' => 'No matching site']))
            ->assertOk()->assertSee('No permit records match your current filters.');

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.sites.index'))
            ->assertRedirect(route('permits-licenses.dealer-compliance.index'));

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.prototype.dealer-compliance.index'))
            ->assertRedirect(route('permits-licenses.dealer-compliance.index'));

        // Legacy prototype URLs redirect cleanly to the real frontend routes
        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.prototype.index'))
            ->assertRedirect(route('permits-licenses.company-documents.index'));

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.prototype.renewals.index'))
            ->assertRedirect(route('permits-licenses.renewals.index'));

        // System admin also has access
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get(route('permits-licenses.company-documents.index'))
            ->assertOk();
    }

    public function test_dnd_can_open_company_documents_directly_when_the_feature_is_enabled(): void
    {
        $dnd = User::factory()->dnd()->create();

        $index = route('permits-licenses.company-documents.index');
        $this->actingAs($dnd)->get(route('dashboard'))->assertOk()->assertDontSee('href="'.$index.'"', false);
        $this->get($index)->assertOk()->assertSee('Document file manager');
        $this->get(route('permits-licenses.renewals.index'))->assertForbidden();

        config(['compliance.features.permits_licenses' => false]);
        $this->get($index)->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('href="'.$index.'"', false);
        $permitsUser = User::factory()->permitsLicenses()->create();

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.company-documents.index'))
            ->assertNotFound();
    }

    public function test_unknown_prototype_keys_return_not_found(): void
    {
        $permitsUser = User::factory()->permitsLicenses()->create();

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.company-documents.show', 'nonexistent-company'))
            ->assertNotFound();

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.dealer-compliance.show', 'nonexistent-dealer'))
            ->assertNotFound();

        $this->actingAs($permitsUser)
            ->get('/permits-licenses/renewals/nonexistent-renewal')
            ->assertNotFound();
    }

    public function test_license_dashboard_renders_aligned_gateway_dashboard_cards_for_license_workflow(): void
    {
        $permitsUser = User::factory()->permitsLicenses()->create();

        foreach ([route('dashboard'), route('permits-licenses.dashboard')] as $dashboardUrl) {
            $this->actingAs($permitsUser)
                ->get($dashboardUrl)
                ->assertOk()
                ->assertSee('branch-summary-cols-5', false)
                ->assertDontSee('aria-label="All Activity"', false)
                ->assertSeeInOrder(['Permits', 'Pending', 'Completed', 'Business Permit', 'Pending', 'Completed', 'Renewal', 'Expiring permits', 'Due permits', 'Submit Documents', 'To DND', 'To Sales Support', 'Receive Documents', 'From DND', 'Recent Activity'])
                ->assertSee('href="'.e(route('permits-licenses.dealer-compliance.index', ['stage' => 'business-permit', 'status' => 'pending'])).'"', false)
                ->assertSee('href="'.e(route('permits-licenses.dealer-compliance.index', ['stage' => 'business-permit', 'status' => 'completed'])).'"', false)
                ->assertDontSee('Incomplete')
                ->assertSee(route('permits-licenses.dealer-compliance.index', ['status' => 'not_started']), false)
                ->assertSee(route('permits-licenses.dealer-compliance.index', ['status' => 'completed']), false)
                ->assertDontSee('DND documents needed')
                ->assertDontSee('Gateway MG Otis')
                ->assertDontSee('Simulated reminders');
        }

    }
}
