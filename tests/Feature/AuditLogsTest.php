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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

            $this->post(route('admin.audit-logs.cleanup.review'))->assertForbidden();
            $this->post(route('admin.audit-logs.cleanup.destroy'))->assertForbidden();
        }
    }

    public function test_admin_reviews_and_clears_only_dated_logs_before_the_manila_cutoff(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 09:30:00', 'Asia/Manila'));
        $admin = User::factory()->admin()->create();
        $event = fn (?string $at, string $action = 'user_updated') => DB::table('audit_logs')->insertGetId([
            'action' => $action, 'module' => 'System', 'created_at' => $at,
        ]);
        $old = $event('2026-09-10 15:59:59');
        $cutoff = $event('2026-09-10 16:00:00');
        $unknown = $event(null);
        $reset = $event('2026-01-01 00:00:00', 'database_reset');
        $previousCleanup = $event('2026-01-01 00:00:00', 'audit_logs_cleared');
        $index = route('admin.audit-logs.index');
        $review = route('admin.audit-logs.cleanup.review');
        $destroy = route('admin.audit-logs.cleanup.destroy');

        $this->actingAs($admin)->get($index)->assertOk()->assertSee('Clear audit logs');
        $this->post($destroy, ['confirmation' => 'invalid'])->assertSessionHasErrorsIn('auditCleanup');
        $this->post($review, ['months' => 0, 'password' => 'password'])->assertSessionHasErrorsIn('auditCleanup', 'months');
        $this->post($review, ['months' => 3, 'password' => 'wrong'])->assertSessionHasErrorsIn('auditCleanup', 'password');
        $this->post($review, ['months' => 3, 'password' => 'password'])
            ->assertRedirect(route('admin.audit-logs.index', ['cleanup' => 'review']));
        $this->assertDatabaseHas('audit_logs', ['id' => $old]);
        $this->get(route('admin.audit-logs.index', ['cleanup' => 'review']))
            ->assertSee('Sep 11, 2026')->assertSee('1 matching entry');
        $token = session('audit_cleanup.token');
        $late = $event('2026-03-01 00:00:00');
        $this->post($destroy, ['confirmation' => $token, 'months' => 1, 'cutoff' => '2027-01-01'])
            ->assertRedirect($index)->assertSessionHas('success');
        $this->assertDatabaseMissing('audit_logs', ['id' => $old]);
        foreach ([$cutoff, $unknown, $reset, $previousCleanup, $late] as $retained) {
            $this->assertDatabaseHas('audit_logs', ['id' => $retained]);
        }
        $audit = AuditLog::where('action', 'audit_logs_cleared')->where('user_id', $admin->id)->sole();
        $this->assertSame(1, $audit->new_values['deleted_count']);
        $this->assertSame('2026-09-11', $audit->new_values['before_date']);
        $this->post($destroy, ['confirmation' => $token])->assertSessionHasErrorsIn('auditCleanup');
    }

    public function test_audit_cleanup_requires_a_fresh_review_and_handles_an_empty_period(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('admin.audit-logs.cleanup.review'), ['months' => 6, 'password' => 'password'])
            ->assertSessionHas('audit_cleanup.count', 0);
        $token = session('audit_cleanup.token');
        $this->get(route('admin.audit-logs.index', ['cleanup' => 'review']))
            ->assertSee('0 matching entries')->assertDontSee(route('admin.audit-logs.cleanup.destroy').'"', false);

        $this->travel(5)->minutes();
        $this->post(route('admin.audit-logs.cleanup.destroy'), ['confirmation' => $token])
            ->assertSessionHasErrorsIn('auditCleanup', 'password')->assertSessionMissing('audit_cleanup');
        $this->assertDatabaseMissing('audit_logs', ['action' => 'audit_logs_cleared']);
    }

    public function test_admin_can_clear_all_eligible_logs_including_recent_and_undated_entries(): void
    {
        $admin = User::factory()->admin()->create();
        $recent = AuditLog::create(['action' => 'user_updated']);
        $undated = DB::table('audit_logs')->insertGetId(['action' => 'user_updated']);
        $reset = AuditLog::create(['action' => 'database_reset']);
        $previousCleanup = AuditLog::create(['action' => AuditLog::ACTION_LOGS_CLEARED]);

        $this->actingAs($admin)->get(route('admin.audit-logs.index'))->assertSee('All eligible logs');
        $this->post(route('admin.audit-logs.cleanup.review'), ['months' => 'all', 'password' => 'password'])
            ->assertRedirect(route('admin.audit-logs.index', ['cleanup' => 'review']))
            ->assertSessionHas('audit_cleanup.count', 2);
        $this->get(route('admin.audit-logs.index', ['cleanup' => 'review']))
            ->assertSee('All eligible entries, including recent and undated logs.')->assertSee('2 matching entries');
        $token = session('audit_cleanup.token');
        $new = AuditLog::create(['action' => 'user_updated']);
        $this->post(route('admin.audit-logs.cleanup.destroy'), ['confirmation' => $token])
            ->assertSessionHas('success', '2 audit log entries cleared.');
        $this->assertDatabaseMissing('audit_logs', ['id' => $recent->id]);
        $this->assertDatabaseMissing('audit_logs', ['id' => $undated]);
        foreach ([$reset, $previousCleanup, $new] as $retained) {
            $this->assertModelExists($retained);
        }
        $cleanup = AuditLog::where('action', AuditLog::ACTION_LOGS_CLEARED)->where('user_id', $admin->id)->sole();
        $this->assertSame('all', $cleanup->new_values['scope']);
        $this->assertSame(2, $cleanup->new_values['deleted_count']);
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
