<?php

namespace Tests\Feature\Admin;

use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentsDirectoryRootTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_admin_opens_documents_root_with_account_folders_search_and_sort(): void
    {
        $this->withoutVite();
        $disk = Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $company = Company::create(['legal_name' => 'Alpha Motors', 'legal_address' => 'Manila']);

        // Create 2 DND dealer applications, 1 of which is visible to Permits (has NOA file)
        $site1 = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-ADMIN-001',
            'operating_name' => 'Admin Alpha',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'status' => 'active',
        ]);
        $site1->timestamps = false;
        $site1->forceFill(['updated_at' => now()->subDays(2)])->saveQuietly();

        $app1 = DealerApplication::create([
            'site_id' => $site1->id,
            'reference_code' => 'DD-ADMIN-001',
            'noa_status' => 'pending',
        ]);
        $app1->timestamps = false;
        $app1->forceFill(['updated_at' => now()->subDays(1)])->saveQuietly();

        $site2 = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-ADMIN-002',
            'operating_name' => 'Admin Beta',
            'origin_type' => Site::ORIGIN_DND_PROPOSAL,
            'status' => 'active',
        ]);
        $site2->timestamps = false;
        $site2->forceFill(['updated_at' => now()])->saveQuietly();

        $noaPath = "dnd-sites/{$site2->id}/admin-noa.pdf";
        $disk->put($noaPath, 'noa');
        $noaFile = SiteFile::create([
            'site_id' => $site2->id,
            'context' => 'noa_award_file_input',
            'file_path' => $noaPath,
            'original_file_name' => 'admin-noa.pdf',
            'file_size' => 3,
            'mime_type' => 'application/pdf',
        ]);

        $app2 = DealerApplication::create([
            'site_id' => $site2->id,
            'reference_code' => 'DD-ADMIN-002',
            'noa_status' => 'signed_and_notarized',
            'noa_file_id' => $noaFile->id,
        ]);
        $app2->timestamps = false;
        $app2->forceFill(['updated_at' => now()->subDays(3)])->saveQuietly();

        $response = $this->actingAs($admin)
            ->get(route('admin.documents.index'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Documents Directory')
            ->assertSeeInOrder(['Dealer Development', '2 dealers', 'Permits &amp; Licenses', '1 dealer', 'Sales Support', '0 dealers'], false);

        // Sort name_desc puts Sales Support, Permits & Licenses, then Dealer Development
        $this->actingAs($admin)
            ->get(route('admin.documents.index', ['sort' => 'name_desc']))
            ->assertOk()
            ->assertSeeInOrder(['Sales Support', 'Permits &amp; Licenses', 'Dealer Development'], false);

        // Sort updated_desc puts Permits & Licenses (site2 updated today) before Dealer Development (app1 updated 1 day ago)
        $this->actingAs($admin)
            ->get(route('admin.documents.index', ['sort' => 'updated_desc']))
            ->assertOk()
            ->assertSeeInOrder(['Permits &amp; Licenses', 'Dealer Development', 'Sales Support'], false);

        // Search filters account folders case-insensitively
        $this->actingAs($admin)
            ->get(route('admin.documents.index', ['search' => 'permits']))
            ->assertOk()
            ->assertSee('Permits &amp; Licenses', false)
            ->assertSee('1 account')
            ->assertDontSee('href="'.route('dnd.documents.index').'"', false)
            ->assertDontSee('href="'.route('sales-support.documents.index').'"', false);
    }

    public function test_drilling_into_department_as_system_admin_preserves_root_breadcrumb_and_group_select(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $rootUrl = route('admin.documents.index');

        $this->actingAs($admin)
            ->get(route('dnd.documents.index'))
            ->assertOk()
            ->assertSee('href="'.$rootUrl.'"', false)
            ->assertSeeInOrder(['Documents Directory', 'Dealer Development'], false)
            ->assertSee('id="dnd-documents-group"', false);

        $this->actingAs($admin)
            ->get(route('permits-licenses.documents.index'))
            ->assertOk()
            ->assertSee('href="'.$rootUrl.'"', false)
            ->assertSeeInOrder(['Documents Directory', 'Permits &amp; Licenses'], false)
            ->assertSee('id="dnd-documents-group"', false);

        $this->actingAs($admin)
            ->get(route('sales-support.documents.index'))
            ->assertOk()
            ->assertSee('href="'.$rootUrl.'"', false)
            ->assertSeeInOrder(['Documents Directory', 'Sales Support'], false)
            ->assertSee('id="dnd-documents-group"', false);
    }

    public function test_disabling_permits_licenses_or_sales_support_feature_hides_its_account_folder(): void
    {
        $this->withoutVite();
        config(['compliance.features.permits_licenses' => false]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.documents.index'))
            ->assertOk()
            ->assertSee('Dealer Development')
            ->assertSee('Sales Support')
            ->assertSee('2 accounts')
            ->assertDontSee('href="'.route('permits-licenses.documents.index').'"', false);

        config(['compliance.features.sales_support' => false]);
        $this->actingAs($admin)
            ->get(route('admin.documents.index'))
            ->assertOk()
            ->assertSee('Dealer Development')
            ->assertSee('1 account')
            ->assertDontSee('href="'.route('sales-support.documents.index').'"', false);
    }

    public function test_non_admin_roles_receive_403_on_admin_documents_root(): void
    {
        $this->withoutVite();

        foreach ([
            User::factory()->permitsLicenses()->create(),
            User::factory()->dnd()->create(),
            User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]),
            User::factory()->bir()->create(),
            User::factory()->inventory()->create(),
        ] as $user) {
            $this->actingAs($user)
                ->get(route('admin.documents.index'))
                ->assertForbidden();
        }
    }

    public function test_system_admin_sidebar_shows_single_documents_directory_link(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk();

        $html = $response->getContent();
        $adminRootUrl = route('admin.documents.index');

        $this->assertSame(1, substr_count($html, 'href="'.$adminRootUrl.'"'));
        $response->assertDontSee('href="'.route('dnd.documents.index').'"', false)
            ->assertDontSee('href="'.route('permits-licenses.documents.index').'"', false)
            ->assertDontSee('href="'.route('sales-support.documents.index').'"', false);
    }
}
