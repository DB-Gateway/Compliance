<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ShellAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_redirects_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_login_page_shows_compliance_branding_and_signup_link(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Compliance Management System')
            ->assertSee(route('register'));
    }

    public function test_dashboard_renders_for_active_dnd_user(): void
    {
        $user = User::factory()->dnd()->create(['name' => 'DND Officer']);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('DND Compliance Dashboard')
            ->assertSee('Compliance Hub')
            ->assertSee('Dealer Network')
            ->assertDontSee('User Management');
    }

    public function test_system_admin_redirects_to_admin_dashboard_with_admin_shell(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'System Administrator']);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('System Admin Dashboard')
            ->assertSee('Full Access — All Areas')
            ->assertSee('User Management')
            ->assertSee('Areas & Branches')
            ->assertDontSee('Dealer Network')
            ->assertSee('Reset Database');

        $this->get(route('compliance.index'))->assertOk()
            ->assertSee(route('admin.areas-branches.index'))
            ->assertDontSee('Dealer Network');

        $this->get(route('dealer-network.index'))->assertRedirect(route('admin.areas-branches.index'));
    }

    public function test_compliance_hub_dealer_network_and_notifications_render(): void
    {
        $dnd = User::factory()->dnd()->create();

        $this->actingAs($dnd)->get('/compliance')->assertOk()->assertSee('Compliance Hub');
        $this->actingAs($dnd)->get('/dealer-network')->assertOk()->assertSee('Dealer Network');
        $this->actingAs($dnd)->get('/notifications')->assertOk()->assertSee('Notifications');
        $this->actingAs($dnd)->getJson('/notifications/count')->assertOk()->assertJson(['unread' => 0]);
    }

    public function test_user_with_temporary_password_is_sent_to_change_password(): void
    {
        $user = User::factory()->dnd()->mustChangePassword()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('password.change.show'));
    }

    public function test_changing_temporary_password_unlocks_dashboard(): void
    {
        $user = User::factory()->dnd()->mustChangePassword()->create();

        $this->actingAs($user)
            ->put('/change-password', [
                'current_password' => 'password',
                'password' => 'NewSecret@2026',
                'password_confirmation' => 'NewSecret@2026',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertFalse($user->fresh()->must_change_password);
        $this->actingAs($user->fresh())->get('/dashboard')->assertOk();
    }

    public function test_inactive_and_suspended_users_cannot_log_in_or_stay_authenticated(): void
    {
        $inactive = User::factory()->dnd()->inactive()->create();
        $suspended = User::factory()->dnd()->suspended()->create();

        $this->post('/login', ['username' => $inactive->username, 'password' => 'password'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();

        $this->actingAs($suspended)
            ->get('/dashboard')
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_role_middleware_restricts_admin_routes(): void
    {
        Route::middleware(['web', 'auth', 'role:system_admin'])
            ->get('/_test/admin-only', fn () => 'ok');

        $this->actingAs(User::factory()->dnd()->create())
            ->get('/_test/admin-only')
            ->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())
            ->get('/_test/admin-only')
            ->assertOk();
    }

    public function test_master_data_and_account_seeders_run_with_system_admin_and_dnd(): void
    {
        config([
            'auth.admin_bootstrap_password' => 'AdminBootstrap@2026',
            'auth.dnd_bootstrap_password' => 'DndBootstrap@2026',
        ]);

        $this->seed();

        $this->assertDatabaseHas('users', [
            'username' => 'admin',
            'email' => 'admin@gateway.ph',
            'system_role' => User::ROLE_SYSTEM_ADMIN,
            'must_change_password' => true,
        ]);

        $this->assertDatabaseHas('users', [
            'username' => 'dnd',
            'email' => 'dnd@gateway.ph',
            'system_role' => User::ROLE_DND,
            'department' => 'Dealers Network Development',
            'account_status' => User::STATUS_ACTIVE,
        ]);

        $this->assertDatabaseHas('departments', [
            'code' => 'DND',
            'name' => 'Dealers Network Development',
        ]);

        $this->assertDatabaseCount('areas', 5);
        $this->assertGreaterThan(0, Branch::count());
        $this->assertGreaterThan(0, Department::count());
    }
}
