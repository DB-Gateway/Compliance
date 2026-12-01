<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PermitsPrototypeRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_gfmc_certificate_is_listed_only_with_its_private_pdf_and_serves_the_same_bytes_for_both_actions(): void
    {
        $disk = Storage::fake('local');
        $url = '/permits-licenses/company-documents/gfmc/secretary-certificate';
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->dnd()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->permitsLicenses()->create())->get($url)->assertNotFound();
        $index = route('permits-licenses.company-documents.index');
        $this->get($index)->assertDontSee('gfmc-secretary-certificate');

        $bytes = "%PDF-1.4\nTest certificate\n%%EOF";
        $disk->put('compliance-evidence/company-documents/gfmc/secretary-certificate.pdf', $bytes);
        $folders = collect($this->get($index)->assertOk()->viewData('prototypeData')['company_document_folders']);
        $owners = $folders->filter(fn ($folder) => collect($folder['files'])->contains('id', 'gfmc-secretary-certificate'));
        $this->assertSame(['gfmc'], $owners->pluck('key')->all());
        $file = collect($owners->first()['files'])->firstWhere('id', 'gfmc-secretary-certificate');
        $this->assertSame('corporate', $file['category_key']);
        $this->assertSame(url($url).'#page=3', $file['preview_url']);
        $preview = $this->get($file['preview_url'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $preview->headers->get('Content-Disposition'));
        $preview->assertStreamedContent($bytes);
        $this->get($file['download_url'])->assertDownload("UNDERTAKING SEC CERT ID'S.pdf")->assertStreamedContent($bytes);

        config(['compliance.features.permits_licenses' => false]);
        $this->get($url)->assertNotFound();
    }

    public function test_business_permit_sections_start_collapsed_on_each_visit(): void
    {
        $this->actingAs(User::factory()->permitsLicenses()->create());
        $url = route('permits-licenses.dealer-compliance.show', 'dlr-mg-otis');

        $this->get($url)->assertOk()
            ->assertSee('Applicable permits')
            ->assertSee('applicablePermits', false)
            ->assertSee('pl-permits-panel', false)
            ->assertSee('pl-prereq-btn', false)
            ->assertSee('pl-badge-expiring', false)
            ->assertSee('pl-badge-expired', false)
            ->assertSee('pl-permit-drawer', false)
            ->assertSee('pl-optional-btn', false)
            ->assertDontSee('id="prerequisites-content"', false);

        foreach ([$url.'?tab=business_permit_package', $url.'?tab=business_local'] as $entryUrl) {
            $page = $this->get($entryUrl)->assertOk();
            foreach (['prerequisites', 'bfp', 'sanitary', 'building-inspection', 'dti', 'insurance', 'bir', 'denr'] as $section) {
                $page->assertSee('aria-controls="'.$section.'-content" aria-expanded="false"', false)
                    ->assertSee('id="'.$section.'-content" x-show=', false);
            }
        }
    }

    public function test_permits_and_admin_users_can_view_all_prototype_screens_with_four_item_menu(): void
    {
        $permitsUser = User::factory()->permitsLicenses()->create();

        $routes = [
            route('dashboard') => 'Recent Activity',
            route('permits-licenses.dashboard') => 'Recent Activity',
            route('permits-licenses.company-documents.index') => 'Company documents file manager',
            route('permits-licenses.company-documents.show', 'cmp-gateway-north-luzon') => 'Gateway North Luzon Automotive Corp.',
            route('permits-licenses.dealer-compliance.index') => 'In-Scope Dealerships',
            route('permits-licenses.dealer-compliance.show', 'dlr-mg-otis') => 'Gateway MG Otis Manila',
            route('permits-licenses.renewals.index') => 'Renewal Candidates & Active Drafts',
            route('permits-licenses.renewals.show', 'rnw-dlr-mg-otis-bfp_fsic-draft') => 'Manage Permit Renewal',
            route('permits-licenses.renewals.show', 'rnw-dlr-mg-otis-bfp_fsic-draft-2') => 'Manage Permit Renewal',
            route('permits-licenses.renewals.show', 'rnw-sf-fsic-2027') => 'Manage Permit Renewal',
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
                ->assertSee('<span>Company Documents</span>', false);
        }

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.company-documents.index'))
            ->assertOk()
            ->assertSee('Gateway Motors (Cebu) Inc. (GMCI)')
            ->assertSee('MG Gateway Mantrade Corp. (MGGMC)')
            ->assertSee('MG Gateway South Corp. (MGGSC)')
            ->assertSee('Gatewayfairview Motors Corp. (GFMC)')
            ->assertSee('Autowelt Inc.')
            ->assertSee('aria-label="Company folders"', false)
            ->assertSee('aria-label="View options"', false)
            ->assertSee('id="pl-fm-search"', false)
            ->assertSee('id="pl-fm-expiry"', false)
            ->assertSee('id="pl-fm-category"', false)
            ->assertSee('id="pl-fm-sort"', false)
            ->assertDontSee('Active Companies')
            ->assertDontSee('Preview empty registry state');

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.dealer-compliance.index'))
            ->assertOk()
            ->assertSee('aria-label="Filter dealer compliance records"', false)
            ->assertDontSee('class="ui-panel-header"', false)
            ->assertSee(':data-row-href="detailUrl(dealer)"', false)
            ->assertSee(':href="detailUrl(dealer)"', false)
            ->assertDontSee('scope="col">Legal Company</th>', false)
            ->assertDontSee('data-label="Legal Company"', false)
            ->assertDontSee('scope="col">Facility &amp; Region</th>', false)
            ->assertDontSee('data-label="Facility &amp; Region"', false);

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.renewals.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'scope="col">Validity</th>',
                'scope="col">Expiry Date</th>',
                ':data-row-href="manageUrl(row)"',
                'data-label="Permit"',
                ':href="manageUrl(row)"',
                'data-label="Validity"',
                'x-text="row.validity.label"',
                'data-label="Expiry Date"',
                'x-text="formatDate(row.validity_date)"',
            ], false)
            ->assertDontSee('>Action</th>', false)
            ->assertDontSee('data-label="Action"', false);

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

    public function test_dnd_users_cannot_access_permits_prototype_and_feature_gate_is_respected(): void
    {
        $dnd = User::factory()->dnd()->create();

        $this->actingAs($dnd)
            ->get(route('permits-licenses.company-documents.index'))
            ->assertForbidden();

        config(['compliance.features.permits_licenses' => false]);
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
            ->get(route('permits-licenses.renewals.show', 'nonexistent-renewal'))
            ->assertNotFound();
    }

    public function test_license_dashboard_renders_aligned_gateway_dashboard_cards_for_license_workflow(): void
    {
        $permitsUser = User::factory()->permitsLicenses()->create();

        foreach ([route('dashboard'), route('permits-licenses.dashboard')] as $dashboardUrl) {
            $this->actingAs($permitsUser)
                ->get($dashboardUrl)
                ->assertOk()
                ->assertSee('class="branch-summary branch-summary-cols-4"', false)
                ->assertSee('class="branch-summary-stack"', false)
                ->assertDontSee('branch-cards-4', false)
                ->assertSeeInOrder(['Recent Activity', 'scope="col">Activity', 'scope="col">Type', 'Activity Progress'], false)
                ->assertDontSee('Daily Compliance Priorities')
                ->assertDontSee('Requires Attention')
                ->assertSee('Dealership Compliance')
                ->assertSee('With Pending')
                ->assertSee('Up to Date')
                ->assertSee('Pending Requirements')
                ->assertSee('Expiring Permits')
                ->assertSee('Expired Permits')
                ->assertSee('Company Doc Gaps')
                ->assertSee(e(route('permits-licenses.dealer-compliance.index', ['queue' => 'expiring'])), false)
                ->assertSee(e(route('permits-licenses.renewals.index', ['window' => 'expired'])), false)
                ->assertSee(e(route('permits-licenses.company-documents.index', ['status' => 'Pending'])), false);
        }

        $this->actingAs($permitsUser)
            ->get(route('permits-licenses.dealer-compliance.show', ['dealerKey' => 'dlr-mg-otis', 'tab' => 'business_permit_package']))
            ->assertOk()
            ->assertSee('class="pl-permit-page"', false)
            ->assertDontSee('dd-entry-page', false)
            ->assertDontSee('dd-entry-title', false)
            ->assertSee('class="dd-sections"', false)
            ->assertSee('aria-label="Business Permit compliance sections"', false)
            ->assertSeeInOrder(['role="progressbar"', 'Save and Continue', 'class="ui-sticky-stepper-list"'], false)
            ->assertSee("nextStep ? 'Save and Continue' : 'Save changes'", false)
            ->assertSee('Needs attention')
            ->assertDontSee('>Save changes</span>', false)
            ->assertSee('id="section-prerequisites"', false)
            ->assertSee('class="dd-repo-list"', false)
            ->assertSee('id="section-bfp"', false)
            ->assertSee('id="section-sanitary"', false)
            ->assertSee('id="section-building-inspection"', false)
            ->assertSee('id="section-dti"', false)
            ->assertSee('id="section-insurance"', false)
            ->assertSee('id="section-bir"', false)
            ->assertSee('id="section-denr"', false)
            ->assertSee('Mark Optional')
            ->assertDontSee('DND Reference Site Address (Lease-Derived)', false)
            ->assertDontSee('pl-proto-metric-strip', false)
            ->assertDontSee('pl-proto-section-tabs', false);
    }
}
