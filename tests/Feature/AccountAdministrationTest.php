<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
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
            'expected_system_role' => $admin->system_role, 'expected_account_status' => $admin->account_status,
        ])->assertSessionHasErrors($role === User::ROLE_SYSTEM_ADMIN ? 'account_status' : 'system_role');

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

    public function test_administrator_cannot_demote_self_even_with_an_active_backup(): void
    {
        $admin = User::factory()->admin()->create();
        $backup = User::factory()->admin()->create();
        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => $admin->name, 'username' => $admin->username,
            'system_role' => User::ROLE_DND, 'account_status' => User::STATUS_ACTIVE,
            'expected_system_role' => $admin->system_role, 'expected_account_status' => $admin->account_status,
        ])->assertSessionHasErrors('system_role');

        $this->assertSame(User::ROLE_SYSTEM_ADMIN, $admin->fresh()->system_role);
        $this->assertTrue($backup->fresh()->isSystemAdministrator());
        $this->assertDatabaseCount('audit_logs', 0);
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
            'system_role' => User::ROLE_SYSTEM_ADMIN,
            'expected_system_role' => User::ROLE_DND, 'expected_account_status' => User::STATUS_ACTIVE,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $updated = AuditLog::where('action', 'user_role_changed')->sole();
        $this->assertSame('Managed User', $updated->old_values['name']);
        $this->assertSame('Updated User', $updated->new_values['name']);
        $this->assertSame(User::ROLE_SYSTEM_ADMIN, $updated->new_values['system_role']);

        $this->patch(route('admin.users.status', $user), [
            'account_status' => User::STATUS_SUSPENDED,
            'expected_system_role' => User::ROLE_SYSTEM_ADMIN, 'expected_account_status' => User::STATUS_ACTIVE,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $suspended = AuditLog::where('action', 'account_suspended')->sole();
        $this->assertSame(User::STATUS_ACTIVE, $suspended->old_values['account_status']);
        $this->assertSame(User::STATUS_SUSPENDED, $suspended->new_values['account_status']);

        $this->post(route('admin.users.reset-password', $user))->assertSessionHasNoErrors()->assertRedirect();
        $resetPassword = session('temporary_credentials.password');
        $this->assertTrue(Hash::check($resetPassword, $user->fresh()->password));
        $this->patch(route('admin.users.status', $user), [
            'account_status' => User::STATUS_INACTIVE,
            'expected_system_role' => User::ROLE_SYSTEM_ADMIN, 'expected_account_status' => User::STATUS_SUSPENDED,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(User::STATUS_INACTIVE, $user->fresh()->account_status);

        $logs = AuditLog::orderBy('id')->get();
        $this->assertSame(['user_created', 'user_role_changed', 'account_suspended', 'user_password_reset', 'account_deactivated'], $logs->pluck('action')->all());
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

    public function test_administrator_cannot_reset_their_own_password_from_user_management(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->from(route('admin.users.index'))
            ->post(route('admin.users.reset-password', $admin))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasErrors('self_reset')
            ->assertSessionMissing('temporary_credentials');

        $this->assertSame($admin->password, $admin->fresh()->password);
        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user_password_reset']);
    }

    public function test_user_edit_preserves_omitted_additional_branches_and_supports_explicit_clearing(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->dnd()->create();
        $area = Area::create(['name' => 'Area', 'code' => 'A']);
        $branch = Branch::create(['area_id' => $area->id, 'name' => 'Branch', 'code' => 'BR']);
        $otherBranch = Branch::create(['area_id' => $area->id, 'name' => 'Other Branch', 'code' => 'OTHER']);
        $user->assignedBranches()->attach($branch);
        $user->update(['area_id' => $area->id, 'branch_id' => $branch->id]);
        $attributes = [
            'name' => 'Updated Name', 'username' => $user->username,
            'system_role' => $user->system_role, 'account_status' => $user->account_status,
        ];

        $this->actingAs($admin)->put(route('admin.users.update', $user), $attributes)
            ->assertSessionHasNoErrors();
        $this->assertSame($area->id, $user->fresh()->area_id);
        $this->assertSame($branch->id, $user->fresh()->branch_id);
        $this->assertDatabaseHas('user_branch_assignments', ['user_id' => $user->id, 'branch_id' => $branch->id]);

        $this->put(route('admin.users.update', $user), $attributes + ['assigned_branch_ids' => [$otherBranch->id]])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('user_branch_assignments', ['user_id' => $user->id, 'branch_id' => $branch->id]);
        $this->assertDatabaseHas('user_branch_assignments', ['user_id' => $user->id, 'branch_id' => $otherBranch->id]);

        $this->put(route('admin.users.update', $user), $attributes + ['assigned_branches_present' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('user_branch_assignments', ['user_id' => $user->id]);
    }

    public function test_legacy_imported_administrator_does_not_count_as_a_usable_backup(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->mustChangePassword()->create(['imported_default_password' => true]);

        $this->actingAs($admin)->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertTrue($admin->fresh()->hasFullAccess());
    }

    public function test_import_download_contains_unique_passwords_and_expires_in_the_importing_session(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $file = UploadedFile::fake()->createWithContent('users.csv',
            "full_name,username,user_role,department,area_code,primary_branch_code,status\n"
            ."First Import,first.import,dnd,,,,active\n"
            ."Second Import,second.import,system_admin,,,,active\n");

        $this->actingAs($admin)->post(route('admin.users.import'), ['import_file' => $file])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('import_result.imported', 2)
            ->assertSessionHas('import_result.credentials_url');

        $url = session('import_result.credentials_url');
        $sessionId = session()->getId();
        $sessionName = config('session.cookie');
        $this->withCookie($sessionName, $sessionId);

        $download = $this->get($url)->assertOk()->assertDownload('Gateway_CMS_Imported_Credentials.csv');
        $rows = explode("\n", trim($download->streamedContent()));
        $passwords = [];
        foreach (array_slice($rows, 1) as $row) {
            [$username, $password] = str_getcsv($row, escape: '');
            $user = User::whereUsername($username)->sole();
            $this->assertTrue(Hash::check($password, $user->password));
            $this->assertTrue($user->must_change_password);
            $this->assertFalse($user->requiresLegacyPasswordReplacement());
            $passwords[] = $password;
        }
        $this->assertCount(2, array_unique($passwords));

        $userExport = $this->get(route('admin.users.export-credentials'))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Temporary Password', $userExport);
        foreach ($passwords as $password) {
            $this->assertStringNotContainsString($password, $userExport);
        }

        $this->actingAs($otherAdmin)->get($url)->assertNotFound();
        $this->actingAs($admin)->withCookie($sessionName, Str::random(40))->get($url)->assertNotFound();

        $this->travel(16)->minutes();
        $this->withCookie($sessionName, $sessionId)->get($url)->assertNotFound();
    }

    public function test_administrator_can_set_and_clear_recovery_email_and_invalidate_old_links(): void
    {
        $admin = User::factory()->admin()->create();
        $attributes = ['name' => 'Recovery User', 'username' => 'recovery.user', 'system_role' => User::ROLE_DND];

        $this->actingAs($admin)->post(route('admin.users.store'), $attributes + ['email' => 'Recovery.User@example.test'])
            ->assertSessionHasNoErrors();
        $user = User::whereUsername('recovery.user')->sole();
        $this->assertSame('recovery.user@example.test', $user->recoveryEmail());
        $token = Password::createToken($user);
        $this->assertTrue(Password::tokenExists($user, $token));

        $this->put(route('admin.users.update', $user), $attributes + ['account_status' => User::STATUS_ACTIVE, 'email' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($user->fresh()->recoveryEmail());
        $this->assertFalse(Password::tokenExists($user, $token));
    }

    public function test_user_search_matches_visible_role_label(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Existing Admin']);
        User::factory()->dnd()->create(['name' => 'Dealer Officer']);

        $this->actingAs($admin)->get(route('admin.users.index', ['search' => 'System Administrator']))
            ->assertOk()
            ->assertViewHas('users', fn ($users) => $users->pluck('id')->all() === [$admin->id]);
    }

    public function test_admin_deletion_endpoint_is_retired_and_keeps_the_account_and_photo(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->dnd()->create(['profile_photo_path' => 'profile-photos/fixture.png']);

        $this->actingAs($admin)->delete(route('admin.users.show', $user))->assertStatus(405);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'profile_photo_path' => 'profile-photos/fixture.png']);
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
            'expected_system_role' => User::ROLE_DND, 'expected_account_status' => User::STATUS_ACTIVE,
        ])->assertStatus(500);

        $this->assertSame($user->name, $user->fresh()->name);
        $this->assertSame(User::ROLE_DND, $user->fresh()->system_role);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_access_changes_require_confirmation_and_block_stale_updates_under_lock(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->dnd()->create();
        $area = Area::create(['name' => 'North', 'code' => 'N']);
        $branch = Branch::create(['area_id' => $area->id, 'name' => 'North Branch', 'code' => 'N1']);
        $user->update(['area_id' => $area->id, 'branch_id' => $branch->id]);
        $user->assignedBranches()->attach($branch);
        $payload = ['name' => $user->name, 'username' => $user->username, 'system_role' => User::ROLE_SYSTEM_ADMIN];
        $confirmed = ['expected_system_role' => User::ROLE_DND, 'expected_account_status' => User::STATUS_ACTIVE];

        $this->actingAs($admin)->putJson(route('admin.users.update', $user), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['expected_system_role', 'expected_account_status']);
        $this->assertSame(User::ROLE_DND, $user->fresh()->system_role);

        $this->put(route('admin.users.update', ['user' => $user, 'role' => User::ROLE_DND]), $payload + $confirmed)
            ->assertRedirect(route('admin.users.index', ['role' => User::ROLE_DND]))->assertSessionHasNoErrors();
        $promoted = $user->fresh();
        $this->assertSame(User::ROLE_SYSTEM_ADMIN, $promoted->system_role);
        $this->assertSame(User::defaultDepartmentForRole(User::ROLE_SYSTEM_ADMIN), $promoted->department);
        $this->assertNull($promoted->area_id);
        $this->assertNull($promoted->branch_id);
        $this->assertFalse($promoted->assignedBranches()->exists());

        $this->putJson(route('admin.users.update', $user), $payload + $confirmed)
            ->assertUnprocessable()->assertJsonValidationErrors('expected_system_role');
        $this->assertSame(1, AuditLog::where('action', 'user_role_changed')->count());
    }

    public function test_status_transitions_reject_stale_repeated_and_unsupported_requests(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->dnd()->mustChangePassword()->create();
        $route = route('admin.users.status', $user);
        $data = ['expected_system_role' => User::ROLE_DND, 'expected_account_status' => User::STATUS_ACTIVE];
        $suspend = $data + ['account_status' => User::STATUS_SUSPENDED];

        $this->actingAs($admin)->patch($route, $suspend)->assertSessionHasNoErrors()->assertRedirect();
        $this->patchJson($route, $suspend)->assertUnprocessable()->assertJsonValidationErrors('expected_account_status');
        $this->patchJson($route, ['expected_account_status' => User::STATUS_SUSPENDED] + $suspend)
            ->assertUnprocessable()->assertJsonValidationErrors('account_status');

        $this->patch($route, [
            'expected_account_status' => User::STATUS_SUSPENDED, 'account_status' => User::STATUS_INACTIVE,
        ] + $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->patchJson($route, ['expected_account_status' => User::STATUS_INACTIVE] + $suspend)
            ->assertUnprocessable()->assertJsonValidationErrors('account_status');
        $this->patch($route, [
            'expected_account_status' => User::STATUS_INACTIVE, 'account_status' => User::STATUS_ACTIVE,
        ] + $data)->assertSessionHasNoErrors()->assertRedirect();

        $reactivated = $user->fresh();
        $this->assertSame(User::STATUS_ACTIVE, $reactivated->account_status);
        $this->assertSame(User::ROLE_DND, $reactivated->system_role);
        $this->assertTrue($reactivated->must_change_password);
        $this->assertSame(
            ['account_suspended', 'account_deactivated', 'account_reactivated'],
            AuditLog::orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_status_endpoint_rejects_self_changes_and_rechecks_a_revoked_administrator(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $base = ['expected_system_role' => User::ROLE_SYSTEM_ADMIN, 'expected_account_status' => User::STATUS_ACTIVE];

        foreach ([User::STATUS_INACTIVE, User::STATUS_SUSPENDED] as $status) {
            $this->actingAs($admin)->patchJson(route('admin.users.status', $admin), $base + ['account_status' => $status])
                ->assertUnprocessable()->assertJsonValidationErrors('account_status');
        }

        $this->patch(route('admin.users.status', $otherAdmin), $base + ['account_status' => User::STATUS_INACTIVE])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($otherAdmin)->patchJson(route('admin.users.status', $admin), $base + ['account_status' => User::STATUS_INACTIVE])
            ->assertForbidden();
        $this->assertTrue($admin->fresh()->isActive());
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_revoked_administrator_cannot_complete_a_competing_demotion(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $demotion = [
            'system_role' => User::ROLE_DND,
            'expected_system_role' => User::ROLE_SYSTEM_ADMIN,
            'expected_account_status' => User::STATUS_ACTIVE,
        ];

        $this->actingAs($admin)->put(route('admin.users.update', $otherAdmin), $demotion + [
            'name' => $otherAdmin->name,
            'username' => $otherAdmin->username,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($otherAdmin)->putJson(route('admin.users.update', $admin), $demotion + [
            'name' => $admin->name,
            'username' => $admin->username,
        ])->assertForbidden();

        $this->assertSame(User::ROLE_SYSTEM_ADMIN, $admin->fresh()->system_role);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_suspension_blocks_sign_in_until_reactivation_without_clearing_password_setup(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->dnd()->mustChangePassword()->create();
        $route = route('admin.users.status', $user);
        $role = ['expected_system_role' => User::ROLE_DND];
        $credentials = ['username' => $user->username, 'password' => 'password'];

        $this->actingAs($admin)->patch($route, $role + [
            'expected_account_status' => User::STATUS_ACTIVE,
            'account_status' => User::STATUS_SUSPENDED,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->from(route('login'))->post(route('login.store'), $credentials)
            ->assertRedirect(route('login'))->assertSessionHasErrors('username');
        $this->assertGuest();

        $this->actingAs($admin)->patch($route, $role + [
            'expected_account_status' => User::STATUS_SUSPENDED,
            'account_status' => User::STATUS_ACTIVE,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->post(route('login.store'), $credentials)->assertRedirect(route('password.change.show'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_access_changes_revoke_target_database_sessions_and_remembered_access(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->admin()->create();
        $user = User::factory()->dnd()->create(['email' => 'resettable@example.test']);
        $previousToken = $user->getRememberToken();
        $recoveryToken = Password::createToken($user);
        $insertSession = function (string $id, User $owner): void {
            DB::table('sessions')->insert([
                'id' => $id, 'user_id' => $owner->id,
                'payload' => base64_encode(serialize([])), 'last_activity' => now()->timestamp,
            ]);
        };
        $insertSession('other-admin-session', $admin);
        $insertSession('target-role-session', $user);

        $this->actingAs($admin)->put(route('admin.users.update', $user), [
            'name' => $user->name, 'username' => $user->username, 'system_role' => User::ROLE_BIR,
            'expected_system_role' => User::ROLE_DND, 'expected_account_status' => User::STATUS_ACTIVE,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'target-role-session']);
        $roleToken = $user->fresh()->getRememberToken();
        $this->assertNotSame($previousToken, $roleToken);

        $insertSession('target-status-session', $user);
        $this->patch(route('admin.users.status', $user), [
            'account_status' => User::STATUS_SUSPENDED,
            'expected_system_role' => User::ROLE_BIR, 'expected_account_status' => User::STATUS_ACTIVE,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'target-status-session']);
        $suspendedToken = $user->fresh()->getRememberToken();
        $this->assertNotSame($roleToken, $suspendedToken);

        $insertSession('target-reactivate-session', $user);
        $this->patch(route('admin.users.status', $user), [
            'account_status' => User::STATUS_ACTIVE,
            'expected_system_role' => User::ROLE_BIR, 'expected_account_status' => User::STATUS_SUSPENDED,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'target-reactivate-session']);
        $activeToken = $user->fresh()->getRememberToken();
        $this->assertNotSame($suspendedToken, $activeToken);

        $insertSession('target-reset-session', $user);
        $this->post(route('admin.users.reset-password', $user))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'target-reset-session']);
        $this->assertNotSame($activeToken, $user->fresh()->getRememberToken());
        $this->assertFalse(Password::tokenExists($user->fresh(), $recoveryToken));
        $this->assertDatabaseHas('sessions', ['id' => 'other-admin-session']);
    }

    public function test_import_only_provisions_active_accounts(): void
    {
        $admin = User::factory()->admin()->create();
        $file = UploadedFile::fake()->createWithContent('users.csv',
            "full_name,username,user_role,department,area_code,primary_branch_code,status\n"
            ."Active User,active.user,dnd,,,,active\n"
            ."Inactive User,inactive.user,dnd,,,,inactive\n");

        $this->actingAs($admin)->post(route('admin.users.import'), ['import_file' => $file])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('import_result.imported', 1)
            ->assertSessionHas('import_result.skipped', 1);
        $this->assertDatabaseHas('users', ['username' => 'active.user', 'account_status' => User::STATUS_ACTIVE]);
        $this->assertDatabaseMissing('users', ['username' => 'inactive.user']);
    }
}
