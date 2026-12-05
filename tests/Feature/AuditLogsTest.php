<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuditLogsTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_admin_sidebar_shows_audit_logs_menu_and_active_state(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('admin.audit-logs.index').'"', false)
            ->assertSee('<span>Audit Logs</span>', false);

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertSee('class="gateway-menu-link is-active"', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('Audit Logs');
    }

    public function test_non_admin_roles_cannot_see_audit_logs_menu_or_access_routes(): void
    {
        $roles = [
            User::factory()->dnd()->create(),
            User::factory()->permitsLicenses()->create(),
            User::factory()->create(['system_role' => User::ROLE_BIR]),
            User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]),
        ];

        foreach ($roles as $user) {
            $this->actingAs($user)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertDontSee('<span>Audit Logs</span>', false);

            $this->actingAs($user)
                ->get(route('admin.audit-logs.index'))
                ->assertForbidden();

            $this->actingAs($user)
                ->get(route('admin.audit-logs.export'))
                ->assertForbidden();
        }
    }

    public function test_audit_logs_filter_by_module_category_actor_search_and_event(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Reviewer', 'username' => 'admin.rev']);
        $dnd = User::factory()->dnd()->create(['name' => 'DND Officer', 'username' => 'dnd.off']);

        $securityLog = AuditLog::create([
            'user_id' => $admin->id,
            'subject_type' => User::class,
            'subject_id' => $dnd->id,
            'action' => 'user_updated',
            'module' => 'User Management', // Legacy alias for Administration
            'description' => 'Updated account status for dnd.off.',
            'old_values' => ['account_status' => 'active'],
            'new_values' => ['account_status' => 'suspended'],
            'ip_address' => '10.20.30.40',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/125.0.0.0',
        ]);

        $complianceLog = AuditLog::create([
            'user_id' => $dnd->id,
            'action' => 'dealer_application_created',
            'module' => AuditLog::MODULE_DEALER_DEVELOPMENT,
            'description' => 'Created dealer application for Gateway Cebu.',
            'ip_address' => '10.20.30.41',
        ]);

        $systemLog = AuditLog::create([
            'user_id' => null,
            'action' => 'database_reset',
            'module' => AuditLog::MODULE_SYSTEM,
            'description' => 'Operational data reset executed.',
        ]);

        // Canonical module filter maps legacy "User Management" into "Administration"
        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index', ['module' => AuditLog::MODULE_ADMINISTRATION]))
            ->assertOk()
            ->assertSee('Updated account status for dnd.off.')
            ->assertDontSee('Created dealer application for Gateway Cebu.');

        // Category filter: compliance
        $this->get(route('admin.audit-logs.index', ['category' => 'compliance']))
            ->assertOk()
            ->assertSee('Created dealer application for Gateway Cebu.')
            ->assertDontSee('Updated account status for dnd.off.');

        // Category filter: critical
        $this->get(route('admin.audit-logs.index', ['category' => 'critical']))
            ->assertOk()
            ->assertSee('Operational data reset executed.')
            ->assertDontSee('Created dealer application for Gateway Cebu.');

        // Actor filter: system / deleted account
        $this->get(route('admin.audit-logs.index', ['actor' => 'system']))
            ->assertOk()
            ->assertSee('Operational data reset executed.')
            ->assertDontSee('Updated account status for dnd.off.');

        // Search by AUD reference and IP address
        $ref = sprintf('AUD-%06d', $securityLog->id);
        $this->get(route('admin.audit-logs.index', ['search' => $ref]))
            ->assertOk()
            ->assertSee('Updated account status for dnd.off.')
            ->assertDontSee('Created dealer application for Gateway Cebu.');

        $this->get(route('admin.audit-logs.index', ['search' => '10.20.30.40']))
            ->assertOk()
            ->assertSee('Updated account status for dnd.off.')
            ->assertDontSee('Created dealer application for Gateway Cebu.');

        // Focused single event view (from admin dashboard)
        $this->get(route('admin.audit-logs.index', ['event' => $securityLog->id]))
            ->assertOk()
            ->assertSee('Viewing Event '.$ref)
            ->assertSee('Inspect Details')
            ->assertDontSee('Created dealer application for Gateway Cebu.');

        // Payload includes structured diff and never exposes secrets
        $response = $this->get(route('admin.audit-logs.index', ['event' => $securityLog->id]))->assertOk();
        $payloads = $response->viewData('eventPayloads');
        $eventData = $payloads[(string) $securityLog->id];
        $this->assertSame('Administration', $eventData['module']);
        $this->assertSame('Chrome on Windows', $eventData['user_agent_summary']);
        $this->assertSame('User #'.$dnd->id, $eventData['subject_label']);
        $this->assertSame('account_status', $eventData['changes'][0]['key']);
        $this->assertSame('active', $eventData['changes'][0]['before']);
        $this->assertSame('suspended', $eventData['changes'][0]['after']);

        $this->assertNotNull($complianceLog);
        $this->assertNotNull($systemLog);
    }

    public function test_csv_export_respects_filters_sanitizes_formulas_and_logs_export_event(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Audit Admin', 'username' => 'audit.admin']);

        $description = 'Exported document labeled \"signed copy\"';
        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'branch_updated',
            'module' => AuditLog::MODULE_AREAS_BRANCHES,
            'description' => $description,
        ]);

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'branch_created',
            'module' => AuditLog::MODULE_AREAS_BRANCHES,
            'description' => '=CMD("calc") Formula Injection Attempt',
            'ip_address' => '192.168.1.50',
        ]);

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'user_logged_in',
            'module' => AuditLog::MODULE_AUTHENTICATION,
            'description' => 'Unrelated login event',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.audit-logs.export', ['module' => AuditLog::MODULE_AREAS_BRANCHES]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=CMD(\"\"calc\"\") Formula Injection Attempt", $csv);
        $this->assertStringNotContainsString('Unrelated login event', $csv);
        $rows = array_map(fn ($line) => str_getcsv($line, escape: ''), explode("\n", trim($csv)));
        $this->assertContains($description, array_column($rows, 8));

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'audit_logs_exported',
            'module' => AuditLog::MODULE_ADMINISTRATION,
        ]);
    }

    public function test_authentication_profile_and_password_changes_are_audited_without_credentials(): void
    {
        $user = User::factory()->dnd()->mustChangePassword()->create([
            'name' => 'Original Name',
            'username' => 'orig.user',
            'password' => bcrypt('SecretLogin@2026'),
        ]);

        // 1. Sign in
        $this->post('/login', ['username' => $user->username, 'password' => 'SecretLogin@2026'])
            ->assertRedirect(route('password.change.show'));

        $loginLog = AuditLog::where('action', 'user_logged_in')->sole();
        $this->assertSame($user->id, $loginLog->user_id);
        $this->assertSame(AuditLog::MODULE_AUTHENTICATION, $loginLog->module);
        $this->assertArrayNotHasKey('password', $loginLog->new_values ?? []);
        $this->assertStringNotContainsString('SecretLogin@2026', $loginLog->toJson());

        // 2. First-login password change
        $this->put('/change-password', [
            'current_password' => 'SecretLogin@2026',
            'password' => 'SecurePass@2026',
            'password_confirmation' => 'SecurePass@2026',
        ])->assertRedirect(route('dashboard'));

        $pwLog = AuditLog::where('action', 'password_changed')->sole();
        $this->assertSame('first_login', $pwLog->new_values['reason']);
        $this->assertStringNotContainsString('SecurePass@2026', $pwLog->toJson());

        // 3. Profile update
        $this->patch('/profile', [
            'name' => 'Renamed Officer',
            'username' => 'orig.user',
        ])->assertRedirect(route('profile.edit'));

        $profileLog = AuditLog::where('action', 'profile_updated')->sole();
        $this->assertSame('Original Name', $profileLog->old_values['name']);
        $this->assertSame('Renamed Officer', $profileLog->new_values['name']);

        // 4. Sign out
        $this->post('/logout')->assertRedirect(route('login'));

        $logoutLog = AuditLog::where('action', 'user_logged_out')->sole();
        $this->assertSame($user->id, $logoutLog->user_id);
    }

    public function test_master_data_dnd_and_lto_workflows_record_structured_audit_logs(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $dnd = User::factory()->dnd()->create();
        $sales = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);

        // Master data: Area, Brand, Branch create/update/delete
        $this->actingAs($admin)->post(route('admin.areas.store'), [
            'name' => 'Central Visayas',
            'code' => 'CVIS',
        ])->assertRedirect();
        $area = Area::where('code', 'CVIS')->sole();

        $this->post(route('admin.brands.store'), [
            'name' => 'Toyota',
            'code' => 'TOYOTA',
        ])->assertRedirect();
        $brand = Brand::where('code', 'TOYOTA')->sole();

        $this->post(route('admin.branches.store'), [
            'area_id' => $area->id,
            'code' => 'TOY-CEBU',
            'name' => 'Toyota Cebu',
            'brand_ids' => [$brand->id],
        ])->assertRedirect();
        $branch = Branch::where('code', 'TOY-CEBU')->sole();

        $this->put(route('admin.branches.update', $branch), [
            'area_id' => $area->id,
            'code' => 'TOY-CEBU',
            'name' => 'Toyota Cebu North',
            'brand_ids' => [$brand->id],
            'is_active' => '1',
        ])->assertRedirect();

        $this->delete(route('admin.branches.destroy', $branch))->assertRedirect();

        foreach (['area_created', 'brand_created', 'branch_created', 'branch_updated', 'branch_deleted'] as $action) {
            $this->assertDatabaseHas('audit_logs', [
                'action' => $action,
                'module' => AuditLog::MODULE_AREAS_BRANCHES,
                'user_id' => $admin->id,
            ]);
        }

        // DND: Company registration + Dealer Application create
        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.companies.store'), [
            'name' => 'Gateway Visayas Motors Corp.',
            'address' => 'Cebu City',
        ])->assertCreated();
        $company = Company::where('legal_name', 'Gateway Visayas Motors Corp.')->sole();

        $this->postJson(route('dnd.dealer-development.store'), [
            'submit_action' => 'progress',
            'section' => 'dealer-information',
            'company_id' => (string) $company->id,
            'company_name' => $company->legal_name,
            'dealer_name' => 'Gateway Cebu South',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'company_created',
            'module' => AuditLog::MODULE_DEALER_DEVELOPMENT,
            'user_id' => $dnd->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'dealer_application_created',
            'module' => AuditLog::MODULE_DEALER_DEVELOPMENT,
            'user_id' => $dnd->id,
        ]);

        $dealer = DealerApplication::sole();
        $this->post(route('dnd.dealer-development.update', $dealer), [
            'payload' => json_encode([
                'submit_action' => 'progress',
                'section' => 'documents',
                'documents' => ['business_plan' => ['status' => 'approved']],
            ], JSON_THROW_ON_ERROR),
            'files' => ['bp_final_file_input' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nPlan\n%%EOF")],
        ], ['Accept' => 'application/json'])->assertOk();

        // Sales Support: LTO requirement save logs with canonical module & IP
        $this->actingAs($sales)->postJson(route('sales-support.applications.save', [
            'item' => 'confirmation', 'dealer' => $dealer->reference_code,
        ]), [
            'version' => 0,
            'fields' => ['account-number' => 'LTO-7788'],
        ])->assertOk();

        $ltoLog = AuditLog::where('action', 'lto_item_saved')->sole();
        $this->assertSame(AuditLog::MODULE_SALES_SUPPORT, $ltoLog->module);
        $this->assertSame('127.0.0.1', $ltoLog->ip_address);
    }
}
