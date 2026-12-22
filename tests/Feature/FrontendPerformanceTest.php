<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FrontendPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_account_paints_the_frame_before_loading_workspace_assets(): void
    {
        $this->withoutVite();
        $this->get(route('login'))->assertOk()->assertDontSee('data-gateway-frame');
        foreach (array_keys(User::ROLES) as $role) {
            $this->actingAs(User::factory()->create(['system_role' => $role]));
            $route = $role === User::ROLE_SYSTEM_ADMIN ? 'admin.dashboard' : 'dashboard';
            $this->get(route($route))->assertOk()->assertSeeInOrder([
                'rel="expect" href="#gateway-frame-ready" blocking="render"', 'data-gateway-frame',
                'gateway-cms-sidebar-collapsed', '</head>', 'gw-navigation-track',
                'id="gatewayShell"', 'id="gatewaySidebar"', 'id="gateway-frame-ready"',
            ], false);
        }

        $this->actingAs(User::factory()->dnd()->create());
        foreach (['dnd.dealer-development.index', 'dnd.dealer-development.leases.index'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('data-gateway-frame');
        }
    }

    public function test_directory_filters_return_only_authorized_regions(): void
    {
        $this->withoutVite();
        $headers = ['X-Gateway-Filter' => 'regions'];
        $url = route('dnd.dealer-development.index', ['search' => 'no results']);
        $this->get($url, $headers)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->inventory()->create())->get($url, $headers)->assertForbidden();
        $this->actingAs(User::factory()->dnd()->create())->get($url)->assertOk()->assertSee('gatewayShell');
        $this->get($url, $headers)->assertOk()->assertSee('data-filter-region="dealer-development-list"', false)
            ->assertDontSee('gatewayShell')->assertDontSee('gw-notification-panel');
    }

    public function test_account_filter_returns_all_three_regions_together(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.users.index', ['search' => 'no matching accounts']), ['X-Gateway-Filter' => 'regions'])
            ->assertOk()->assertDontSee('gatewayShell')
            ->assertSeeInOrder(['users-section-nav', 'users-status-summary', 'users-results']);
    }

    public function test_renewal_and_lease_lists_support_partial_gets(): void
    {
        $this->withoutVite();
        $lists = [
            [User::factory()->inventory(), 'inventory.tasks.index', 'inventory-tasks'],
            [User::factory()->dnd(), 'dnd.dealer-development.leases.index', 'leases'],
            [User::factory()->state(['system_role' => User::ROLE_SALES_SUPPORT]), 'sales-support.renewals.index', 'lto-renewals'],
            [User::factory()->permitsLicenses(), 'permits-licenses.renewals.index', 'permits-renewals-list'],
        ];
        foreach ($lists as [$account, $route, $region]) {
            $this->actingAs($account->create())->get(route($route), ['X-Gateway-Filter' => 'regions'])
                ->assertOk()->assertSee('data-filter-region="'.$region.'"', false)->assertDontSee('gatewayShell');
        }
    }
}
