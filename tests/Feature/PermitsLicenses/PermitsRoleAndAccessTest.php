<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\User;
use Database\Seeders\PermitsLicensesUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermitsRoleAndAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_permits_licenses_seeder_provisions_network_wide_account(): void
    {
        config([
            'auth.admin_bootstrap_password' => 'AdminBootstrap@2026',
            'auth.permits_licenses_bootstrap_password' => 'PermitsBootstrap@2026',
        ]);

        $this->seed();

        $this->assertDatabaseHas('users', [
            'username' => PermitsLicensesUserSeeder::USERNAME,
            'email' => PermitsLicensesUserSeeder::EMAIL,
            'system_role' => User::ROLE_PERMITS_LICENSES,
            'department' => 'Permits And Licenses',
            'area_id' => null,
            'branch_id' => null,
            'account_status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_permits_licenses_user_dashboard_and_route_boundaries(): void
    {
        $permitsUser = User::factory()->permitsLicenses()->create(['name' => 'Permits Officer']);

        $this->actingAs($permitsUser)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('aria-label="All Activity"', false)
            ->assertSee('Recent Activity')
            ->assertSee('<span>Permits</span>', false)
            ->assertSee('<span>Renewals</span>', false)
            ->assertDontSee('<span>Notifications</span>', false)
            ->assertSee('id="gw-notification-trigger"', false)
            ->assertDontSee('<span>Documents</span>', false)
            ->assertDontSee('<span>Dealer Development</span>', false)
            ->assertDontSee(route('dnd.dealer-development.index'));

        $this->actingAs($permitsUser)->get(route('permits-licenses.dealer-compliance.index'))
            ->assertRedirect(route('permits-licenses.dashboard'));
        $this->actingAs($permitsUser)->get(route('permits-licenses.company-documents.index'))->assertForbidden();

        // Denied /admin/* and /dnd/*
        foreach ([
            route('admin.dashboard'),
            route('admin.users.index'),
            route('admin.roles.index'),
            route('dnd.dealer-development.index'),
            route('dnd.dealer-development.create'),
        ] as $forbiddenUrl) {
            $this->actingAs($permitsUser)->get($forbiddenUrl)->assertForbidden();
        }
    }

    public function test_dnd_user_cannot_access_permits_licenses_management_workspace(): void
    {
        $dnd = User::factory()->dnd()->create();

        $this->actingAs($dnd)->get(route('permits-licenses.sites.index'))->assertForbidden();
        $this->actingAs($dnd)->get(route('permits-licenses.dealer-compliance.index'))->assertForbidden();
        $this->actingAs($dnd)->get(route('permits-licenses.corporate-documents.index'))->assertForbidden();
        $this->actingAs($dnd)->post(route('permits-licenses.sites.store'), [])->assertForbidden();
    }

    public function test_system_admin_can_provision_permits_licenses_user_and_access_workspace(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Liza Permits',
            'username' => 'liza.permits',
            'system_role' => User::ROLE_PERMITS_LICENSES,
            'department' => '',
        ])->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('temporary_credentials');

        $this->assertDatabaseHas('users', [
            'username' => 'liza.permits',
            'system_role' => User::ROLE_PERMITS_LICENSES,
            'department' => 'Permits And Licenses',
            'must_change_password' => true,
        ]);

        $this->actingAs($admin)->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('Permits &amp; Licenses', false);

        $this->actingAs($admin)->get(route('permits-licenses.dealer-compliance.index'))
            ->assertRedirect(route('permits-licenses.dashboard'));
        $this->actingAs($admin)->get(route('permits-licenses.corporate-documents.index'))->assertOk();
    }

    public function test_feature_gate_returns_404_when_permits_licenses_is_disabled(): void
    {
        config(['compliance.features.permits_licenses' => false]);
        $permitsUser = User::factory()->permitsLicenses()->create();

        $this->actingAs($permitsUser)->get(route('permits-licenses.sites.index'))->assertNotFound();
        $this->actingAs($permitsUser)->get(route('permits-licenses.dealer-compliance.index'))->assertNotFound();
        $this->actingAs($permitsUser)->get(route('permits-licenses.corporate-documents.index'))->assertNotFound();
    }
}
