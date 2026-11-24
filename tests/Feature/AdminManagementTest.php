<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_system_admin_database_reset_preserves_users_and_logs_audit_entry(): void
    {
        $admin = User::factory()->admin()->create();
        $dnd = User::factory()->dnd()->create();

        $this->actingAs($admin)->post(route('admin.database.reset'), [
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('users', ['id' => $dnd->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'database_reset']);
    }
}
