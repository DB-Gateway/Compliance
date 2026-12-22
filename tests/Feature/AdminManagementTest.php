<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\DndDocumentFolder;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\SitePermit;
use App\Models\User;
use App\Services\DatabaseResetService;
use App\Services\PermitsLicenses\CompanyDocumentDirectory;
use Database\Seeders\CompanyDocumentRosterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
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

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee('Users & Roles');
        $this->actingAs($admin)->get(route('admin.areas-branches.index'))->assertOk()->assertSee('Areas & Branches');
        $this->actingAs($admin)->get(route('admin.roles.index'))->assertOk()->assertSee('DND (Dealers Network Development)');
        $this->actingAs($admin)->get(route('admin.audit-logs.index'))->assertOk()->assertSee('Audit Logs');
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('System Settings');
    }

    public function test_system_admin_can_create_edit_reset_password_and_deactivate_dnd_user(): void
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
            'expected_system_role' => User::ROLE_DND,
            'expected_account_status' => User::STATUS_ACTIVE,
        ])->assertRedirect(route('admin.users.index'));

        $this->assertSame(User::STATUS_SUSPENDED, $created->fresh()->account_status);

        $this->actingAs($admin)->post(route('admin.users.reset-password', $created))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('temporary_credentials');

        $this->actingAs($admin)->patch(route('admin.users.status', $created), [
            'account_status' => User::STATUS_INACTIVE,
            'expected_system_role' => User::ROLE_DND,
            'expected_account_status' => User::STATUS_SUSPENDED,
        ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', ['id' => $created->id, 'account_status' => User::STATUS_INACTIVE]);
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

    public static function databaseResetSelections(): array
    {
        return [
            'all categories' => [['dnd', 'permits', 'lto', 'inventory', 'company_documents', 'notifications', 'legacy_files']],
            'dealer development only' => [['dnd']],
            'permits only' => [['permits']],
            'lto only' => [['lto']],
            'dealer operations' => [['dnd', 'permits', 'lto', 'inventory']],
            'inventory only' => [['inventory']],
            'company documents only' => [['company_documents']],
            'notifications only' => [['notifications']],
            'legacy files only' => [['legacy_files']],
        ];
    }

    #[DataProvider('databaseResetSelections')]
    public function test_system_admin_database_reset_applies_only_reviewed_categories(array $categories): void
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
        $this->seed(CompanyDocumentRosterSeeder::class);
        $company = Company::firstOrFail();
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
        $owner = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $inventoryUser = User::factory()->create(['system_role' => User::ROLE_INVENTORY]);
        $accreditation = LtoAccreditation::create([
            'site_id' => DealerApplication::sole()->site_id, 'expires_on' => '2026-12-31',
        ]);
        $inventoryPath = "compliance-evidence/lto-inventory/{$accreditation->id}/signed.pdf";
        Storage::disk('local')->put($inventoryPath, 'signed inventory worksheet');
        $inventoryTask = $accreditation->inventoryTask()->create([
            'requested_by' => $owner->id, 'completed_by' => $inventoryUser->id,
            'units' => [['chassis_number' => 'TESTVIN1']], 'signed_path' => $inventoryPath,
            'signed_name' => 'signed.pdf', 'completed_at' => now(),
        ]);
        $siteDocumentPath = $folder.'/site/document.pdf';
        Storage::disk('local')->put($siteDocumentPath, 'site evidence');
        $siteDocument = $company->corporateDocuments()->create([
            'site_id' => DealerApplication::sole()->site_id, 'document_type' => 'gis', 'document_label' => 'GIS',
            'file_path' => $siteDocumentPath, 'original_file_name' => 'document.pdf', 'file_sha256' => hash('sha256', 'site evidence'),
        ]);
        $linkedPath = "sales-support/lto/{$owner->id}/linked.pdf";
        $sharedLtoPath = "sales-support/lto/{$owner->id}/shared.pdf";
        $standalonePath = "sales-support/lto/{$owner->id}/standalone.pdf";
        foreach ([$linkedPath, $sharedLtoPath, $standalonePath] as $draftPath) {
            Storage::disk('local')->put($draftPath, 'LTO attachment');
        }
        $linked = LtoDraftItem::create([
            'user_id' => $owner->id, 'reference' => DealerApplication::sole()->reference_code,
            'item_key' => 'showroom', 'version' => 1, 'fields' => [],
            'files' => [['path' => $linkedPath], ['path' => $sharedLtoPath]],
        ]);
        $renewalPath = "sales-support/lto/{$owner->id}/renewal.pdf";
        $permitEvidencePath = "compliance-evidence/lto-renewals/site-{$accreditation->site_id}/{$accreditation->id}/1/ctc-test";
        Storage::disk('local')->put($renewalPath, 'Renewal attachment');
        Storage::disk('local')->put($permitEvidencePath, 'Archived permit evidence');
        $renewal = LtoDraftItem::create([
            'user_id' => $owner->id, 'reference' => LtoDraftItem::renewalReference(DealerApplication::sole()->site->reference_code),
            'item_key' => 'renewal-signed-form', 'version' => 1, 'fields' => [],
            'files' => [['path' => $renewalPath]],
            'permit_evidence' => ['ctc' => ['path' => $permitEvidencePath]],
        ]);
        $standalone = LtoDraftItem::create([
            'user_id' => $owner->id, 'reference' => LtoDraftItem::REFERENCE,
            'item_key' => 'showroom', 'version' => 1, 'fields' => [],
            'files' => [['path' => $standalonePath], ['path' => $sharedLtoPath]],
        ]);
        Storage::disk('local')->put('dnd-sites/1/proposal.pdf', 'proposal');
        $directoryUpload = 'dnd-storage/directory-upload.pdf';
        Storage::disk('local')->put($directoryUpload, 'directory upload');
        DB::table('dnd_storage_items')->insert([
            ['id' => 1, 'scope' => 'root', 'parent_id' => 0, 'kind' => 'folder', 'title' => 'Uploads', 'name_key' => 'uploads', 'path' => null],
            ['id' => 2, 'scope' => 'root', 'parent_id' => 1, 'kind' => 'upload', 'title' => 'Directory Upload', 'name_key' => 'directory upload', 'path' => $directoryUpload],
        ]);
        $directoryAlias = DndDocumentFolder::create(['company_id' => $company->id, 'name' => 'Company Archive']);
        $permitPath = 'compliance-evidence/site-permits/test/permit.pdf';
        $sharedPath = 'compliance-evidence/samples/shared.pdf';
        Storage::disk('local')->put($sharedPath, 'shared evidence');
        $company->corporateDocuments()->create([
            'document_type' => 'vat_2303', 'document_label' => 'VAT Form 2303', 'file_path' => $sharedPath,
            'original_file_name' => 'shared.pdf', 'file_sha256' => hash('sha256', 'shared evidence'),
        ]);
        $permit = SitePermit::create([
            'site_id' => DB::table('sites')->sole()->id, 'permit_type' => 'dti_permit',
            'file_path' => $sharedPath, 'original_file_name' => 'shared.pdf', 'file_sha256' => hash('sha256', 'shared evidence'),
        ]);
        SitePermit::create([
            'site_id' => $permit->site_id, 'permit_type' => 'pco_accreditation',
            'file_path' => $permitPath, 'original_file_name' => 'permit.pdf', 'file_sha256' => hash('sha256', 'permit'),
        ]);
        DB::table('permit_reminder_dispatches')->insert([
            'remindable_type' => $permit::class, 'remindable_id' => $permit->id, 'reminder_window' => '2_months',
            'expiry_date' => '2026-12-31', 'dispatched_at' => now(),
        ]);
        $dnd->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test_alert', 'data' => ['title' => 'Test alert']]);
        $notificationCount = DB::table('notifications')->count();
        Storage::disk('local')->put($permitPath, 'permit');
        Storage::disk('public')->put('compliance-attachments/sample.txt', 'disposable attachment');
        Storage::disk('public')->put('profile-photos/sample.txt', 'retained profile photo');
        Cache::put('unrelated-cache-item', 'preserved', 60);

        $clearedDnd = in_array('dnd', $categories, true);
        $clearedPermits = in_array('permits', $categories, true);
        $clearedLto = in_array('lto', $categories, true);
        $clearedInventory = in_array('inventory', $categories, true);
        $disk = Storage::disk('local');
        $disk->put('sales-support/lto/orphan.pdf', 'old upload');
        if ($categories === ['dnd'] || $categories === ['lto']) {
            $this->actingAs($admin)->post(route('admin.database.verify'), ['password' => 'password', 'categories' => $categories])
                ->assertSessionHas('reset_confirmation');
            $this->post(route('admin.database.reset'), ['confirmation' => session('verified_reset.token')])
                ->assertSessionHasErrors('categories');
            $this->assertModelExists($linked);
            $this->assertModelExists($inventoryTask);
            $disk->assertExists([$linkedPath, $inventoryPath]);
            if ($clearedDnd) {
                $linked->delete();
            } else {
                $inventoryTask->delete();
            }
        }

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('data-dialog-open="verify-reset"', false)->assertSee('Reset Data')
            ->assertSee('Select all')->assertSee('value="inventory"', false)
            ->assertSeeInOrder(['id="reset-dealer-options"', 'id="reset-dnd-label"', 'id="reset-permits-label"', 'id="reset-lto-label"', 'id="reset-inventory-label"', 'id="reset-company_documents-label"'], false)
            ->assertSeeInOrder(['Select data to reset', 'name="categories[]"', 'id="reset-password"'], false);
        $this->post(route('admin.database.reset'), ['password' => 'password'])->assertSessionHasErrors('reset_password');
        $this->post(route('admin.database.verify'), ['password' => 'password'])->assertSessionHasErrors('categories');
        $this->post(route('admin.database.verify'), ['password' => 'password', 'categories' => ['users']])->assertSessionHasErrors('categories.0');
        $this->post(route('admin.database.verify'), ['password' => 'incorrect', 'categories' => $categories])->assertSessionHasErrors('reset_password');
        $this->post(route('admin.database.verify'), ['password' => 'password', 'categories' => $categories])
            ->assertSessionHas('reset_confirmation')->assertSessionHas('verified_reset.categories', $categories);
        Storage::disk('public')->assertExists('compliance-attachments/sample.txt');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Reset selected data');
        $token = session('verified_reset.token');
        $this->post(route('admin.database.reset'), ['confirmation' => $token, 'categories' => self::databaseResetSelections()['all categories'][0]])
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('success');
        $this->post(route('admin.database.reset'), ['confirmation' => $token])->assertSessionHasErrors('reset_password');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('users', ['id' => $dnd->id]);
        $this->assertModelExists($inventoryUser);
        $this->assertDatabaseHas('areas', ['id' => $area->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $entry->id, 'action' => 'user_updated']);
        $this->assertSame($categories, AuditLog::where('action', 'database_reset')->sole()->new_values['categories']);
        $this->assertSame('preserved', Cache::get('unrelated-cache-item'));
        $clearedDocuments = in_array('company_documents', $categories, true);
        $clearedNotifications = in_array('notifications', $categories, true);
        $clearedLegacyFiles = in_array('legacy_files', $categories, true);
        $this->assertDatabaseCount('sites', $clearedDnd && $clearedDocuments ? 0 : 1);
        $this->assertSame(! $clearedLto, $accreditation->fresh() !== null);
        $this->assertSame(! $clearedInventory && ! $clearedLto, $inventoryTask->fresh() !== null);
        $this->assertSame(! $clearedInventory, $disk->exists($inventoryPath));
        $this->assertDatabaseCount('dealer_applications', $clearedDnd ? 0 : 1);
        $this->assertSame(! $clearedLto && ! $clearedDnd, $linked->fresh() !== null);
        $this->assertSame(! $clearedLto, $renewal->fresh() !== null);
        $this->assertSame(! $clearedLto, $standalone->fresh() !== null);
        foreach ([$linkedPath, $renewalPath, $permitEvidencePath, $standalonePath, $sharedLtoPath, 'sales-support/lto/orphan.pdf'] as $file) {
            $this->assertSame(! $clearedLto, $disk->exists($file), $file);
        }
        $this->assertDatabaseCount('site_permits', $clearedPermits ? 0 : 2);
        $keepsSiteDocument = ! $clearedDocuments;
        $this->assertSame($keepsSiteDocument, $siteDocument->fresh() !== null);
        $this->assertSame($keepsSiteDocument, Storage::disk('local')->exists($siteDocumentPath));
        $this->assertDatabaseCount('corporate_documents', ($clearedDocuments ? 0 : 2) + (int) $keepsSiteDocument);
        $this->assertDatabaseCount('notifications', $clearedNotifications ? 0 : $notificationCount);
        $this->assertDatabaseCount('permit_reminder_dispatches', $clearedNotifications || $clearedPermits ? 0 : 1);
        $this->assertSame(! $clearedDocuments, Storage::disk('local')->exists($path));
        $this->assertSame(! $clearedPermits, Storage::disk('local')->exists($permitPath));
        $this->assertSame(! $clearedDnd, Storage::disk('local')->exists('dnd-sites/1/proposal.pdf'));
        $this->assertDatabaseCount('dnd_storage_items', $clearedDnd ? 0 : 2);
        $this->assertSame(! $clearedDnd, $disk->exists($directoryUpload));
        $this->assertModelExists($directoryAlias);
        $this->assertSame(! ($clearedPermits && $clearedDocuments), Storage::disk('local')->exists($sharedPath));
        $this->assertSame(! $clearedLegacyFiles, Storage::disk('public')->exists('compliance-attachments/sample.txt'));
        Storage::disk('public')->assertExists('profile-photos/sample.txt');
        $this->assertTrue(Storage::disk('local')->directoryExists($folder));
        $folders = app(CompanyDocumentDirectory::class)->folders();
        $this->assertCount(5, $folders);
        foreach ($folders as $companyFolder) {
            $this->assertSame(array_keys(CompanyDocumentDirectory::CATEGORIES), array_column($companyFolder['categories'], 'key'));
        }
    }

    public function test_site_reset_rolls_back_without_leaving_a_manifest_when_auditing_fails(): void
    {
        $local = Storage::fake('local');
        Storage::fake('public');
        $admin = User::factory()->admin()->create();
        $company = Company::create(['legal_name' => 'Reset rollback dealer', 'legal_address' => 'Manila']);
        $this->actingAs(User::factory()->dnd()->create())->postJson(route('dnd.dealer-development.store'), [
            'submit_action' => 'progress', 'dealer_name' => 'Rollback Site', 'company_id' => (string) $company->id,
        ])->assertOk();
        $dealer = DealerApplication::sole();
        $owner = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $path = "sales-support/lto/{$owner->id}/retained.pdf";
        $local->put($path, 'LTO attachment');
        $draft = LtoDraftItem::create([
            'user_id' => $owner->id, 'reference' => $dealer->reference_code,
            'item_key' => 'invoice', 'version' => 1, 'fields' => [], 'files' => [['path' => $path]],
        ]);
        $local->put("dnd-sites/{$dealer->site_id}/proposal.pdf", 'site evidence');
        AuditLog::creating(function (AuditLog $log): void {
            if ($log->action === 'database_reset') {
                throw new \RuntimeException('Simulated reset audit failure.');
            }
        });

        $this->actingAs($admin)->post(route('admin.database.verify'), ['password' => 'password', 'categories' => ['dnd', 'lto']])
            ->assertSessionHas('reset_confirmation');
        $this->post(route('admin.database.reset'), ['confirmation' => session('verified_reset.token')])
            ->assertSessionHas('database_reset_error');

        $this->assertDatabaseHas('sites', ['id' => $dealer->site_id]);
        $this->assertDatabaseHas('dealer_applications', ['id' => $dealer->id]);
        $this->assertDatabaseHas('lto_draft_items', ['id' => $draft->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'database_reset']);
        $local->assertExists([$path, "dnd-sites/{$dealer->site_id}/proposal.pdf"]);
        $this->assertSame([], array_values(array_filter($local->files('database-reset'), fn (string $file) => str_ends_with($file, '.json'))));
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

        $this->assertTrue(app(DatabaseResetService::class)->retryCleanup($resetId));

        $this->assertDatabaseCount('audit_logs', 1);
        Storage::disk('local')->assertMissing([$path, $manifest]);
        Storage::disk('local')->assertExists($evidence);
    }

    public function test_site_reset_cleanup_retry_preserves_attachments_still_used_by_standalone_drafts(): void
    {
        $local = Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->create(['system_role' => User::ROLE_SALES_SUPPORT]);
        $resetId = (string) Str::uuid();
        $manifest = "database-reset/{$resetId}.json";
        $linkedPath = "sales-support/lto/{$owner->id}/linked.pdf";
        $sharedPath = "sales-support/lto/{$owner->id}/shared.pdf";

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'database_reset',
            'module' => 'System',
            'description' => 'Site cleanup pending.',
            'new_values' => ['reset_id' => $resetId, 'scope' => 'operational', 'categories' => ['sites']],
        ]);
        $draft = LtoDraftItem::create([
            'user_id' => $owner->id, 'reference' => LtoDraftItem::REFERENCE,
            'item_key' => 'invoice', 'version' => 1, 'fields' => [], 'files' => [['path' => $sharedPath]],
        ]);
        $local->put($linkedPath, 'removed draft attachment');
        $local->put($sharedPath, 'retained attachment');
        $local->put($manifest, json_encode(['public' => [], 'local' => [$linkedPath, $sharedPath]], JSON_THROW_ON_ERROR));

        $this->assertTrue(app(DatabaseResetService::class)->retryCleanup($resetId));

        $this->assertDatabaseHas('lto_draft_items', ['id' => $draft->id]);
        $local->assertMissing([$linkedPath, $manifest]);
        $local->assertExists($sharedPath);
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
