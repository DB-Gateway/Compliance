<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SitePermit;
use App\Models\User;
use App\Notifications\BusinessPermitFilesReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminDashboardActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_displays_structured_operational_user_activity_and_excludes_audit_logs(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin User']);
        $dnd = User::factory()->dnd()->create(['name' => 'DND Officer']);
        $permits = User::factory()->permitsLicenses()->create(['name' => 'Permits Officer']);
        $permitsSecond = User::factory()->permitsLicenses()->create(['name' => 'Permits Reviewer']);
        $sales = User::factory()->create(['name' => 'Sales Support Rep', 'system_role' => User::ROLE_SALES_SUPPORT]);

        // Audit-only entry must NOT appear in dashboard Recent Activity
        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'user_logged_in',
            'module' => AuditLog::MODULE_AUTHENTICATION,
            'description' => 'Admin User (admin) signed in to the system.',
        ]);

        $company = Company::create([
            'legal_name' => 'Gateway Motors Visayas Corp.',
            'legal_address' => 'Cebu City',
            'is_active' => true,
        ]);

        $site = Site::create([
            'company_id' => $company->id,
            'reference_code' => 'SITE-2026-001',
            'operating_name' => 'Gateway Cebu South',
            'region' => 'Central Visayas',
            'status' => 'active',
        ]);

        // 1. Dealer Development
        $dealerApp = DealerApplication::create([
            'reference_code' => 'DD-2026-001',
            'site_id' => $site->id,
            'status' => 'completed',
            'current_stage' => 'project-plan-billing',
            'created_by' => $dnd->id,
            'updated_by' => $dnd->id,
        ]);

        // 2. Permits (v1) + Renewal (v2)
        SitePermit::create([
            'site_id' => $site->id,
            'permit_type' => SitePermit::TYPE_BFP_FSIC,
            'version_number' => 1,
            'is_current' => false,
            'permit_number' => 'FSIC-2025-101',
            'file_path' => 'compliance-evidence/fsic-v1.pdf',
            'original_file_name' => 'fsic-v1.pdf',
            'file_sha256' => hash('sha256', 'v1'),
            'uploaded_by' => $permits->id,
        ]);

        SitePermit::create([
            'site_id' => $site->id,
            'permit_type' => SitePermit::TYPE_BFP_FSIC,
            'version_number' => 2,
            'is_current' => true,
            'permit_number' => 'FSIC-2026-202',
            'file_path' => 'compliance-evidence/fsic-v2.pdf',
            'original_file_name' => 'fsic-v2.pdf',
            'file_sha256' => hash('sha256', 'v2'),
            'uploaded_by' => $permits->id,
        ]);

        // 3. Business Permit Renewal
        BusinessPermitApplication::create([
            'site_id' => $site->id,
            'application_reference' => 'BP-2026-0001',
            'application_type' => BusinessPermitApplication::TYPE_RENEWAL,
            'permit_year' => 2026,
            'status' => BusinessPermitApplication::STATUS_ISSUED,
            'started_by' => $permits->id,
            'issued_by' => $permits->id,
            'issued_permit_number' => 'MP-2026-888',
        ]);

        // 4. Uploaded Files (Corporate Document + Site File)
        CorporateDocument::create([
            'company_id' => $company->id,
            'document_type' => CorporateDocument::TYPE_VAT_2303,
            'version_number' => 1,
            'document_label' => 'VAT Registration (Form 2303)',
            'file_path' => 'compliance-evidence/vat-2303.pdf',
            'original_file_name' => 'vat-2303.pdf',
            'file_sha256' => hash('sha256', 'vat'),
            'is_current' => true,
            'uploaded_by' => $permits->id,
        ]);

        SiteFile::create([
            'site_id' => $site->id,
            'context' => 'lease_contract_file_input',
            'original_file_name' => 'cebu-lease-contract.pdf',
            'file_path' => 'dnd-sites/1/cebu-lease-contract.pdf',
            'uploaded_by' => $dnd->id,
        ]);

        // 5. Received Files (dispatched to 2 Permits users; must deduplicate to 1 row)
        Notification::send([$permits, $permitsSecond], new BusinessPermitFilesReceived($site, [SitePermit::TYPE_LEASE_CONTRACT]));

        // 6. LTO Requirement
        LtoDraftItem::create([
            'user_id' => $sales->id,
            'reference' => LtoDraftItem::REFERENCE,
            'item_key' => 'confirmation',
            'fields' => ['account-number' => 'MAIR-999'],
            'files' => [],
            'version' => 1,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Dealer Development', 'Business Permit', 'Permits Renewal', 'LTO Accreditation', 'Users', 'Dealers / Branches'])
            ->assertSee('branch-summary-cols-5', false)
            ->assertSee('branch-summary-stack', false)
            ->assertSee('Recent Activity')
            ->assertDontSee('Recent Audit Activity')
            ->assertDontSee('Admin User (admin) signed in to the system.')
            ->assertSeeInOrder(['Category', 'Record &amp; Dealership', 'Activity', 'Status', 'User / Team', 'Date &amp; Time'], false)
            ->assertSee('DD-2026-001')
            ->assertSee('Dealer Application Completed')
            ->assertSee('FSIC-2025-101')
            ->assertSee('FSIC-2026-202')
            ->assertSee('Business Permit Renewal (2026)')
            ->assertSee('vat-2303.pdf')
            ->assertSee('cebu-lease-contract.pdf')
            ->assertSee('Lease Contract received')
            ->assertSee('Saved MAIRDOE Account Confirmation')
            ->assertSee(route('dnd.dealer-development.completed', $dealerApp));

        // Verify summary card metrics match live operational records
        $cards = $response->viewData('dashboardCards');
        $this->assertSame(['pending' => 0, 'completed' => 1], $cards['dealer_development']);
        $this->assertSame(['pending' => 0, 'completed' => 0], $cards['business_permit']);
        $this->assertSame(['pending' => 0, 'completed' => 2], $cards['permits_renewal']);
        $this->assertSame(['application' => 1, 'renewal' => 0], $cards['lto_accreditation']);
        $this->assertSame(5, $response->viewData('userCount'));

        // Verify received-file fan-out deduplicated to exactly 1 row
        $counts = $response->viewData('recentActivity')['counts'];
        $this->assertSame(1, $counts['received_files']);
        $this->assertSame(1, $counts['dealer_development']);
        $this->assertSame(1, $counts['permits']);
        $this->assertSame(2, $counts['uploads']);
        $this->assertSame(2, $counts['renewals']);
        $this->assertSame(1, $counts['lto']);
        $this->assertSame(8, $counts['all']);

        // Category tab filtering works cleanly
        $this->get(route('admin.dashboard', ['activity' => 'received_files']))
            ->assertOk()
            ->assertSee('Lease Contract received')
            ->assertDontSee('Dealer Application Completed')
            ->assertDontSee('Saved MAIRDOE Account Confirmation');

        $this->get(route('admin.dashboard', ['activity' => 'renewals']))
            ->assertOk()
            ->assertSee('Business Permit Renewal (2026)')
            ->assertSee('FSIC-2026-202')
            ->assertDontSee('Dealer Application Completed');

        // Search filtering works cleanly
        $this->get(route('admin.dashboard', ['search' => 'cebu-lease-contract']))
            ->assertOk()
            ->assertSee('cebu-lease-contract.pdf')
            ->assertDontSee('vat-2303.pdf');

        // Status filtering works cleanly
        $this->get(route('admin.dashboard', ['status' => 'Received']))
            ->assertOk()
            ->assertSee('Lease Contract received')
            ->assertDontSee('Dealer Application Completed');

        // Dealer / Branch filtering works cleanly
        $this->get(route('admin.dashboard', ['dealer' => 'Gateway Motors Visayas Corp.']))
            ->assertOk()
            ->assertSee('vat-2303.pdf')
            ->assertDontSee('cebu-lease-contract.pdf');
    }
}
