<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_dnd_user_cannot_access_admin_pages(): void
    {
        $dnd = User::factory()->dnd()->create();

        foreach ([
            route('admin.dashboard'),
            route('admin.users.index'),
            route('admin.areas-branches.index'),
            route('admin.roles.index'),
            route('admin.audit-logs.index'),
            route('admin.settings.index'),
        ] as $url) {
            $this->actingAs($dnd)->get($url)->assertForbidden();
        }
    }

    public function test_system_admin_can_view_all_administration_pages(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee('User Management');
        $this->actingAs($admin)->get(route('admin.areas-branches.index'))->assertOk()->assertSee('Areas & Branches');
        $this->actingAs($admin)->get(route('admin.roles.index'))->assertOk()->assertSee('DND (Dealers Network Development)');
        $this->actingAs($admin)->get(route('admin.audit-logs.index'))->assertOk()->assertSee('Audit Logs');
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('System Settings');
    }

    public function test_system_admin_can_create_edit_reset_password_and_delete_dnd_user(): void
    {
        $admin = User::factory()->admin()->create();
        $area = Area::create(['name' => 'Metro Manila', 'code' => 'NCR', 'is_active' => true]);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Alex DND',
            'username' => 'alex.dnd',
            'system_role' => User::ROLE_DND,
            'department' => 'Dealers Network Development',
            'area_id' => $area->id,
        ])->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('temporary_credentials');

        $created = User::where('username', 'alex.dnd')->firstOrFail();
        $this->assertTrue($created->must_change_password);
        $this->assertSame(User::ROLE_DND, $created->system_role);

        $this->actingAs($admin)->get(route('admin.users.show', $created))->assertOk()->assertSee('Alex DND');
        $this->actingAs($admin)->get(route('admin.users.edit', $created))->assertOk();

        $this->actingAs($admin)->put(route('admin.users.update', $created), [
            'name' => 'Alex Updated',
            'username' => 'alex.dnd',
            'system_role' => User::ROLE_DND,
            'department' => 'Dealers Network Development',
            'area_id' => $area->id,
            'account_status' => User::STATUS_SUSPENDED,
        ])->assertRedirect(route('admin.users.index'));

        $this->assertSame(User::STATUS_SUSPENDED, $created->fresh()->account_status);

        $this->actingAs($admin)->post(route('admin.users.reset-password', $created))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('temporary_credentials');

        $this->actingAs($admin)->delete(route('admin.users.destroy', $created))
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseMissing('users', ['id' => $created->id]);
    }

    public function test_system_admin_can_manage_areas_brands_and_branches(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.areas.store'), [
            'name' => 'Metro Manila',
            'code' => 'NCR',
        ])->assertRedirect(route('admin.areas-branches.index'));

        $this->actingAs($admin)->post(route('admin.brands.store'), [
            'name' => 'Honda',
            'code' => 'HONDA',
        ])->assertRedirect(route('admin.areas-branches.index'));

        $area = Area::where('code', 'NCR')->firstOrFail();
        $brand = Brand::where('code', 'HONDA')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.branches.store'), [
            'area_id' => $area->id,
            'code' => 'HONDA-MAKATI',
            'name' => 'Honda Makati',
            'brand_ids' => [$brand->id],
            'branch_head_name' => 'Cora Ortega',
        ])->assertRedirect(route('admin.areas-branches.index'));

        $branch = Branch::where('code', 'HONDA-MAKATI')->firstOrFail();
        $this->assertSame('Cora Ortega', $branch->branch_head_name);

        $this->actingAs($admin)->get(route('admin.branches.show', $branch))->assertOk();
        $this->actingAs($admin)->get(route('admin.branches.edit', $branch))->assertOk();
    }

    public function test_system_admin_database_reset_preserves_accounts_and_audit_history(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $dnd = User::factory()->dnd()->create();
        $area = Area::create(['name' => 'Metro Manila', 'code' => 'NCR', 'is_active' => true]);
        $entry = AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'user_updated',
            'module' => 'User Management',
            'description' => 'Updated account status.',
        ]);
        $this->seed(\Database\Seeders\CompanyDocumentRosterSeeder::class);
        $company = \App\Models\Company::firstOrFail();
        $folder = "compliance-evidence/corporate-documents/company-{$company->id}/gis";
        $path = $folder.'/example.pdf';
        Storage::disk('local')->put($path, 'operational evidence');
        $company->corporateDocuments()->create([
            'document_type' => 'gis', 'document_label' => 'GIS', 'file_path' => $path,
            'original_file_name' => 'example.pdf', 'file_sha256' => hash('sha256', 'operational evidence'),
        ]);
        $this->actingAs($dnd)->postJson(route('dnd.dealer-development.store'), [
            'submit_action' => 'progress', 'dealer_name' => 'Test dealer', 'company_id' => (string) $company->id,
        ])->assertOk();
        Storage::disk('local')->put('dnd-sites/1/proposal.pdf', 'proposal');
        $permitPath = 'compliance-evidence/site-permits/test/permit.pdf';
        DB::table('site_permits')->insert([
            'site_id' => DB::table('sites')->sole()->id, 'permit_type' => 'dti_permit',
            'file_path' => $permitPath, 'original_file_name' => 'permit.pdf', 'file_sha256' => hash('sha256', 'permit'),
        ]);
        Storage::disk('local')->put($permitPath, 'permit');
        Storage::disk('public')->put('compliance-attachments/sample.txt', 'disposable attachment');
        Storage::disk('public')->put('profile-photos/sample.txt', 'retained profile photo');
        Cache::put('unrelated-cache-item', 'preserved', 60);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('data-dialog-open="verify-reset"', false)->assertSee('Reset Data')
            ->assertSeeInOrder(['Permanent data loss', 'id="reset-password"'], false);
        $this->post(route('admin.database.reset'), ['password' => 'password'])->assertSessionHasErrors('reset_password');
        $this->post(route('admin.database.verify'), ['password' => 'incorrect'])->assertSessionHasErrors('reset_password');
        $this->post(route('admin.database.verify'), ['password' => 'password'])->assertSessionHas('reset_confirmation');
        Storage::disk('public')->assertExists('compliance-attachments/sample.txt');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Confirm Reset');
        $token = session('verified_reset.token');
        $this->post(route('admin.database.reset'), ['confirmation' => $token])->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('users', ['id' => $dnd->id]);
        $this->assertDatabaseHas('areas', ['id' => $area->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $entry->id, 'action' => 'user_updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'database_reset']);
        $this->assertSame('preserved', Cache::get('unrelated-cache-item'));
        Storage::disk('local')->assertMissing([$path, $permitPath, 'dnd-sites/1/proposal.pdf']);
        $this->assertTrue(Storage::disk('local')->directoryExists($folder));
        foreach (['sites', 'dealer_applications', 'site_permits', 'corporate_documents', 'site_project_plans', 'site_leases'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $folders = app(\App\Services\PermitsLicenses\CompanyDocumentDirectory::class)->folders();
        $this->assertCount(5, $folders);
        foreach ($folders as $companyFolder) {
            $this->assertSame([], $companyFolder['files']);
            $this->assertSame(array_keys(\App\Services\PermitsLicenses\CompanyDocumentDirectory::CATEGORIES), array_column($companyFolder['categories'], 'key'));
        }
        Storage::disk('public')->assertMissing('compliance-attachments/sample.txt');
        Storage::disk('public')->assertExists('profile-photos/sample.txt');
    }

    public function test_reset_retries_pending_file_cleanup_without_replacing_audit_history(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $resetId = (string) Str::uuid();
        $path = 'compliance-records/pending.txt';
        $manifest = "database-reset/{$resetId}.json";
        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'database_reset',
            'module' => 'System',
            'description' => 'Cleanup requested.',
            'new_values' => ['reset_id' => $resetId],
        ]);
        Storage::disk('local')->put($path, 'pending evidence');
        $evidence = 'compliance-evidence/business-permits/issued.pdf';
        Storage::disk('local')->put($evidence, 'issued permit');
        Storage::disk('local')->put($manifest, json_encode(['public' => [], 'local' => [$path, $evidence]], JSON_THROW_ON_ERROR));

        $this->assertTrue(app(\App\Services\DatabaseResetService::class)->retryCleanup($resetId));

        $this->assertDatabaseCount('audit_logs', 1);
        Storage::disk('local')->assertMissing([$path, $manifest]);
        Storage::disk('local')->assertExists($evidence);
    }

    public function test_audit_display_agrees_with_the_operational_month_boundary(): void
    {
        config(['compliance.sla.timezone' => 'Asia/Manila']);
        $admin = User::factory()->admin()->create();

        DB::table('audit_logs')->insert([
            'user_id' => $admin->id,
            'action' => 'user_updated',
            'module' => 'User Management',
            'description' => 'Manila month boundary event',
            'created_at' => '2026-04-30 17:00:00',
        ]);

        $this->actingAs($admin)->get(route('admin.audit-logs.index', ['month' => '2026-05']))
            ->assertOk()
            ->assertSee('Asia/Manila')
            ->assertSee('May 01, 2026 01:00 AM')
            ->assertSee('Manila month boundary event');
        $this->get(route('admin.audit-logs.index', ['month' => '2026-04']))
            ->assertOk()
            ->assertDontSee('Manila month boundary event');
    }
}
