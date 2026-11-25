<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_edit_preserves_omitted_contacts_and_allows_explicit_clearing(): void
    {
        $admin = User::factory()->admin()->create();
        $area = Area::create(['name' => 'Area', 'code' => 'A']);
        $brand = Brand::create(['name' => 'Brand', 'code' => 'B']);
        $contacts = ['branch_head_name' => 'Existing Head', 'branch_head_role' => 'GM', 'branch_head_mobile' => '09123456789', 'address' => 'Existing Address'];
        $branch = Branch::create(['area_id' => $area->id, 'code' => 'BR', 'name' => 'BRANCH'] + $contacts);
        $branch->brands()->sync([$brand->id]);
        $payload = ['area_id' => $area->id, 'code' => 'BR', 'name' => 'UPDATED BRANCH', 'brand_ids' => [$brand->id], 'is_active' => '1'];

        $this->actingAs($admin)->put(route('admin.branches.update', $branch), $payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.branches.show', $branch));
        $this->assertSame('UPDATED BRANCH', $branch->fresh()->name);
        $this->assertSame($contacts, $branch->fresh()->only(array_keys($contacts)));

        $this->put(route('admin.branches.update', $branch), $payload + ['branch_head_mobile' => '', 'address' => 'New address'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNull($branch->fresh()->branch_head_mobile);
        $this->assertSame('New address', $branch->fresh()->address);
        $this->assertSame('Existing Head', $branch->fresh()->branch_head_name);
    }

    public static function administratorChanges(): array
    {
        return [
            'demotion' => [User::ROLE_DND, User::STATUS_ACTIVE],
            'deactivation' => [User::ROLE_SYSTEM_ADMIN, User::STATUS_INACTIVE],
            'suspension' => [User::ROLE_SYSTEM_ADMIN, User::STATUS_SUSPENDED],
        ];
    }

    #[DataProvider('administratorChanges')]
    public function test_last_active_administrator_cannot_lose_access(string $role, string $status): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->inactive()->create();
        User::factory()->admin()->suspended()->create();

        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => $admin->name, 'username' => $admin->username, 'system_role' => $role, 'account_status' => $status,
        ])->assertSessionHasErrors('system_role');

        $this->assertSame(User::ROLE_SYSTEM_ADMIN, $admin->fresh()->system_role);
        $this->assertTrue($admin->fresh()->isActive());
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_last_administrator_can_edit_their_profile_but_cannot_delete_it(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => 'Updated Admin', 'username' => $admin->username,
            'system_role' => User::ROLE_SYSTEM_ADMIN, 'account_status' => User::STATUS_ACTIVE,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->delete('/profile', ['password' => 'password'])->assertSessionHasErrorsIn('userDeletion', 'password');
        $this->assertNotNull($admin->fresh());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user_deleted']);
        $this->assertAuthenticated();
    }

    public function test_administrator_can_demote_self_when_another_active_administrator_remains(): void
    {
        $admin = User::factory()->admin()->create();
        $backup = User::factory()->admin()->create();
        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => $admin->name, 'username' => $admin->username,
            'system_role' => User::ROLE_DND, 'account_status' => User::STATUS_ACTIVE,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(User::ROLE_DND, $admin->fresh()->system_role);
        $this->assertTrue($backup->fresh()->isSystemAdministrator());
        $log = AuditLog::where('action', 'user_updated')->sole();
        $this->assertSame(User::ROLE_SYSTEM_ADMIN, $log->old_values['system_role']);
        $this->assertSame(User::ROLE_DND, $log->new_values['system_role']);
    }

    public function test_self_deletion_with_backup_keeps_auditable_identity(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();
        $this->actingAs($admin)->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors()->assertRedirect('/');

        $this->assertNull($admin->fresh());
        $this->assertGuest();
        $log = AuditLog::where('action', 'user_deleted')->sole();
        $this->assertNull($log->user_id);
        $this->assertSame($admin->id, $log->subject_id);
        $this->assertSame($admin->username, $log->old_values['username']);
        $this->assertStringContainsString($admin->username, $log->description);
    }

    public function test_import_skips_excess_columns_continues_and_audits_only_created_accounts(): void
    {
        $admin = User::factory()->admin()->create();
        $file = UploadedFile::fake()->createWithContent('users.csv',
            "full_name,username,user_role,department,area_code,primary_branch_code,status\n"
            ."First User,first.user,dnd,DND,,,active\n"
            ."Invalid User,invalid.user,dnd,DND,,,active,EXTRA\n"
            ."Last User,last.user,dnd\n");
        $this->actingAs($admin)->post(route('admin.users.import'), ['import_file' => $file])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('import_result.imported', 2)
            ->assertSessionHas('import_result.skipped', 1)
            ->assertSessionHas('import_result.errors', ['Row 3: Too many columns. Please use the downloaded template.']);

        $this->assertDatabaseMissing('users', ['username' => 'invalid.user']);
        $this->assertSame(2, AuditLog::where('action', 'user_imported')->count());
        foreach (['first.user', 'last.user'] as $username) {
            $user = User::where('username', $username)->sole();
            $log = AuditLog::where('subject_id', $user->id)->sole();
            $this->assertSame($admin->id, $log->user_id);
            $this->assertSame($username, $log->new_values['username']);
        }
    }

    public function test_import_rejects_invalid_scope_codes_and_preserves_valid_scopes(): void
    {
        $admin = User::factory()->admin()->create();
        $north = Area::create(['name' => 'North', 'code' => 'NORTH']);
        $south = Area::create(['name' => 'South', 'code' => 'SOUTH']);
        $branch = Branch::create(['area_id' => $north->id, 'name' => 'North Branch', 'code' => 'NORTH-01']);

        $file = UploadedFile::fake()->createWithContent('users.csv',
            "full_name,username,user_role,department,area_code,primary_branch_code,status\n"
            ."Unknown Area,unknown.area,dnd,DND,TYPO,,active\n"
            ."Unknown Branch,unknown.branch,dnd,DND,NORTH,MISSING,active\n"
            ."Wrong Area,wrong.area,dnd,DND,SOUTH,NORTH-01,active\n"
            ."Matching Codes,matching.codes,dnd,DND, north , north-01 ,active\n"
            ."Branch Only,branch.only,dnd,DND,,NORTH-01,active\n"
            ."Area Only,area.only,dnd,DND,SOUTH,,active\n"
            ."Network Wide,network.wide,dnd,DND,,,active\n");

        $this->actingAs($admin)->post(route('admin.users.import'), ['import_file' => $file])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('import_result.imported', 4)
            ->assertSessionHas('import_result.skipped', 3)
            ->assertSessionHas('import_result.errors', [
                'Row 2: Unknown area code (TYPO).',
                'Row 3: Unknown primary branch code (MISSING).',
                'Row 4: Primary branch NORTH-01 does not belong to area SOUTH.',
            ]);

        foreach (['unknown.area', 'unknown.branch', 'wrong.area'] as $username) {
            $this->assertDatabaseMissing('users', ['username' => $username]);
        }

        foreach ([
            'matching.codes' => [$north->id, $branch->id],
            'branch.only' => [$north->id, $branch->id],
            'area.only' => [$south->id, null],
            'network.wide' => [null, null],
        ] as $username => [$areaId, $branchId]) {
            $this->assertDatabaseHas('users', ['username' => $username, 'area_id' => $areaId, 'branch_id' => $branchId]);
        }

        $this->assertSame(4, AuditLog::where('action', 'user_imported')->count());
    }

    public function test_account_lifecycle_logs_actor_changes_and_never_credentials(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Managed User', 'username' => 'managed.user', 'system_role' => User::ROLE_DND,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $user = User::where('username', 'managed.user')->sole();
        $createdPassword = session('temporary_credentials.password');

        $this->put(route('admin.users.update', $user), [
            'name' => 'Updated User', 'username' => 'managed.user',
            'system_role' => User::ROLE_SYSTEM_ADMIN, 'account_status' => User::STATUS_SUSPENDED,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $updated = AuditLog::where('action', 'user_updated')->sole();
        $this->assertSame('Managed User', $updated->old_values['name']);
        $this->assertSame('Updated User', $updated->new_values['name']);
        $this->assertSame(User::STATUS_SUSPENDED, $updated->new_values['account_status']);

        $this->post(route('admin.users.reset-password', $user))->assertSessionHasNoErrors()->assertRedirect();
        $resetPassword = session('temporary_credentials.password');
        $this->assertTrue(Hash::check($resetPassword, $user->fresh()->password));
        $this->delete(route('admin.users.destroy', $user))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNull($user->fresh());

        $logs = AuditLog::orderBy('id')->get();
        $this->assertSame(['user_created', 'user_updated', 'user_password_reset', 'user_deleted'], $logs->pluck('action')->all());
        foreach ($logs as $log) {
            $this->assertSame($admin->id, $log->user_id);
            $this->assertSame($user->id, $log->subject_id);
            $this->assertSame(User::class, $log->subject_type);
            $this->assertSame('127.0.0.1', $log->ip_address);
            foreach ([$log->old_values, $log->new_values] as $values) {
                foreach (['password', 'remember_token'] as $secret) {
                    $this->assertArrayNotHasKey($secret, $values ?? []);
                }
            }
            $this->assertStringNotContainsString($createdPassword, $log->toJson());
            $this->assertStringNotContainsString($resetPassword, $log->toJson());
            $this->assertStringNotContainsString($user->password, $log->toJson());
        }
    }

    public function test_failed_audit_write_rolls_back_account_change(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->dnd()->create();
        AuditLog::creating(function () {
            throw new \RuntimeException('Audit storage unavailable');
        });

        $this->actingAs($admin)->put(route('admin.users.update', $user), [
            'name' => 'Should roll back', 'username' => $user->username,
            'system_role' => User::ROLE_SYSTEM_ADMIN, 'account_status' => User::STATUS_ACTIVE,
        ])->assertStatus(500);

        $this->assertSame($user->name, $user->fresh()->name);
        $this->assertSame(User::ROLE_DND, $user->fresh()->system_role);
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
