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

    public function test_login_page_offers_password_recovery_without_public_signup(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Compliance Management System')
            ->assertSee(route('password.request'))
            ->assertDontSee('/register')
            ->assertDontSee('Sign up');
    }

    public function test_dnd_dashboard_links_to_the_dealer_workflow(): void
    {
        $user = User::factory()->dnd()->create(['name' => 'DND Officer']);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('<title>DND Compliance Dashboard</title>', false)
            ->assertSee('class="gateway-menu-link is-active" href="'.route('dashboard').'"', false)
            ->assertSeeInOrder(['<span>Dashboard</span>', '<span>Dealer Development</span>', '<span>My Profile</span>', '<span>Log Out</span>'], false)
            ->assertDontSee('<span>Areas &amp; Branches</span>', false)
            ->assertDontSee('<span>Notifications</span>', false)
            ->assertSee('id="gw-notification-trigger"', false)
            ->assertDontSee('class="ui-page-header"', false)
            ->assertSeeInOrder(['aria-label="DND workflow summary"', 'Recent Activity'], false)
            ->assertDontSee('<span>Documents</span>', false)
            ->assertDontSee([route('dnd.dealer-development.create'), 'Create New Dealer', 'Resume Draft', 'View Dealer Entries'])
            ->assertDontSee(['Compliance Hub', 'Dealer Network', 'User Management']);
    }

    public function test_shared_dealer_feedback_uses_a_toast_only_for_system_admin(): void
    {
        $url = route('dnd.dealer-development.index');
        $flash = ['dealer_development_status' => 'Dealer changes saved.'];

        $this->actingAs(User::factory()->admin()->create())->withSession($flash)->get($url)
            ->assertOk()->assertSee('data-ui-toast', false)->assertSee($flash['dealer_development_status'])
            ->assertDontSee('class="ui-alert ui-alert-success"', false);

        $this->actingAs(User::factory()->dnd()->create())->withSession($flash)->get($url)
            ->assertOk()->assertSee('class="ui-alert ui-alert-success"', false)->assertSee($flash['dealer_development_status']);
    }

    public function test_admin_uses_a_toast_for_reset_feedback(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->withSession(['database_reset_error' => 'The reset could not be completed.'])
            ->get(route('admin.dashboard'))
            ->assertOk()->assertSee('data-ui-toast', false)->assertSee('The reset could not be completed.')
            ->assertDontSee('class="ui-alert ui-alert-error"', false);
    }

    public function test_admin_dashboard_shows_live_account_status_and_recent_user_activity(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'System Administrator']);

        User::factory()->dnd()->create(['account_status' => User::STATUS_SUSPENDED]);
        \App\Models\AuditLog::create([
            'user_id' => $admin->id, 'action' => 'account_suspended', 'module' => 'User Management',
            'description' => 'Suspended the test account.',
        ]);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertRedirect(route('admin.dashboard'));

        $response = $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('<title>System Admin Dashboard</title>', false)
            ->assertSee('class="gateway-menu-link is-active" href="'.route('admin.dashboard').'"', false)
            ->assertSeeInOrder(['<span>Dashboard</span>', '<span>Notifications</span>', '<span>My Profile</span>', '<span>Log Out</span>'], false)
            ->assertSee('<span>Areas &amp; Branches</span>', false)
            ->assertDontSee(['href="'.route('permits-licenses.dashboard').'"', 'href="'.route('bir.supporting-documents.index').'"'], false)
            ->assertSee('Recent Activity')
            ->assertDontSee('Recent Audit Activity')
            ->assertDontSee('Suspended the test account.')
            ->assertSee(route('admin.users.index'))->assertSee(route('admin.roles.index'))
            ->assertSee(route('admin.areas-branches.index'))->assertSee(route('admin.audit-logs.index'))
            ->assertSee(route('admin.settings.index'));
        $this->assertEquals(1, $response->viewData('accountCounts')[User::STATUS_SUSPENDED]);
        $this->assertEquals(1, $response->viewData('todayEvents'));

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

    public function test_seed_creates_master_data_and_only_the_initial_system_administrator(): void
    {
        config([
            'auth.admin_bootstrap_password' => 'AdminBootstrap@2026',
            'auth.permits_licenses_bootstrap_password' => null,
            'auth.bir_bootstrap_password' => null,
        ]);

        $this->seed();

        $this->assertDatabaseHas('users', [
            'username' => 'admin',
            'email' => 'admin@gateway.ph',
            'system_role' => User::ROLE_SYSTEM_ADMIN,
            'must_change_password' => true,
        ]);

        $this->assertDatabaseCount('users', 1);

        $this->assertDatabaseHas('departments', [
            'code' => 'DND',
            'name' => 'Dealers Network Development',
        ]);

        $this->assertDatabaseCount('areas', 5);
        $this->assertGreaterThan(0, Branch::count());
        $this->assertGreaterThan(0, Department::count());
    }

    public function test_seed_includes_optional_permits_account_when_configured(): void
    {
        config([
            'auth.admin_bootstrap_password' => 'AdminBootstrap@2026',
            'auth.permits_licenses_bootstrap_password' => 'TestPermitsBootstrap',
            'auth.bir_bootstrap_password' => null,
        ]);

        $this->seed();
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseHas('users', ['username' => 'permits', 'system_role' => User::ROLE_PERMITS_LICENSES]);
    }

    public function test_existing_administrator_prevents_creating_another_bootstrap_account(): void
    {
        User::factory()->admin()->create(['username' => 'existing.admin', 'email' => 'existing@example.com']);

        $this->seed(\Database\Seeders\AdminUserSeeder::class);

        $this->assertDatabaseCount('users', 1);
    }
}
